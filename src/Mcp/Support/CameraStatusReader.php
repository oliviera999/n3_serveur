<?php

declare(strict_types=1);

namespace App\Mcp\Support;

use App\Config\GalleryConfig;
use App\Config\Paths;
use App\Repository\GalleryControlRepository;
use App\Repository\GallerySyncRepository;
use App\Service\GalleryCameraDiag;
use App\Service\GalleryCameraSettings;
use App\Service\GalleryCameraStatus;

/**
 * État des caméras de galerie (ESP32-CAM) pour le connecteur MCP : détail (`iot_camera_status`) et
 * résumé d'une ligne (`iot_overview`). Lecture seule.
 *
 * Chaque source (base, dossier de photos, synchro SD, manifeste OTA) est lue à part : une source en
 * échec donne un champ vide et une note, jamais une réponse perdue. L'adresse e-mail et l'option de
 * notification des caméras (GPIO 102 et 103) ne sont pas lues ({@see GalleryControlRepository::getCameraSnapshot()}).
 */
final class CameraStatusReader
{
    /** Première version du firmware qui applique les réglages d'image et les heures (GPIO 109-114). */
    public const MIN_IMAGE_SETTINGS_FIRMWARE = '2.83';

    /** Heure écrite par la caméra : heure marocaine fixe (uploadphotosserver, NTP_TZ_STRING « <+01>-1 »). */
    private const CAMERA_TZ = '+01:00';

    /** Position utilisée par le firmware pour le lever et le coucher du soleil (CAM_SITE_*). */
    private const LATITUDE = 33.57;
    private const LONGITUDE = -7.59;

    private const DAY = 86400;

    public function __construct(
        private GalleryControlRepository $control,
        private GallerySyncRepository $sync,
        private GalleryReader $gallery,
        private ?string $projectRoot = null,
    ) {
    }

    public static function supportsImageSettings(?string $firmware): bool
    {
        return $firmware !== null && preg_match('/^\d+(\.\d+)+/', $firmware, $m) === 1
            && version_compare($m[0], self::MIN_IMAGE_SETTINGS_FIRMWARE, '>=');
    }

    /**
     * Une ligne par caméra.
     *
     * @return list<array{slug: string, label: string, state: string, summary: string}>
     */
    public function summaries(?int $now = null): array
    {
        $now ??= time();
        $out = [];
        foreach (GalleryConfig::getAllowedSlugs() as $slug) {
            $facts = $this->facts($slug, $now);
            $parts = [$facts['status']['label'] . ' (' . $facts['status']['detail'] . ')'];
            if ($facts['photos'] !== null) {
                $parts[] = count($facts['photos']['since']) . ' photo(s) sur 24 h'
                    . ($facts['photos']['trashed'] > 0 ? ' (dont ' . $facts['photos']['trashed'] . ' en corbeille)' : '');
            }
            if ($facts['snapshot'] !== null) {
                $parts[] = 'firmware ' . ($facts['snapshot']['version'] ?? 'inconnu');
                foreach (GalleryCameraDiag::describe($facts['snapshot']['diag']) as $row) {
                    if ($row['warn']) {
                        $parts[] = $row['label'] . ' : ' . $row['value'];
                    }
                }
            }
            $out[] = [
                'slug' => $slug,
                'label' => GalleryConfig::getLabel($slug),
                'state' => $facts['status']['state'],
                'summary' => implode(', ', $parts),
            ];
        }

        return $out;
    }

    /**
     * État complet d'une caméra.
     *
     * @return array<string, mixed>
     */
    public function status(string $slug, ?int $now = null): array
    {
        $now ??= time();
        $facts = $this->facts($slug, $now);
        $notes = $facts['notes'];
        $snapshot = $facts['snapshot'];
        $photos = $facts['photos'];

        $out = [
            'slug' => $slug,
            'label' => GalleryConfig::getLabel($slug),
            'state' => $facts['status']['state'],
            'state_label' => $facts['status']['label'],
            'state_detail' => $facts['status']['detail'],
            'last_contact' => self::moment($facts['contact'], $now),
            'last_photo' => self::moment($photos['last'] ?? null, $now),
            'firmware' => $this->firmware($slug, $snapshot['version'] ?? null),
        ];
        if ($snapshot !== null) {
            $out['diagnostic'] = self::diagnostic($snapshot['diag'], $snapshot['diag_at']);
            $out += self::settings($snapshot, $facts['contact']);
            if ($facts['contact'] === null) {
                $notes[] = 'Aucun contact connu de cette caméra : impossible de dire si elle a lu les réglages demandés.';
            }
            if (!self::supportsImageSettings($snapshot['version'])) {
                $notes[] = sprintf(
                    'Firmware %s : les réglages d\'image et les heures de prise de vue demandent la version %s ou plus récente ; seul sleepTime est pris en compte avant.',
                    $snapshot['version'] ?? 'inconnu',
                    self::MIN_IMAGE_SETTINGS_FIRMWARE
                );
            }
        }
        if ($photos !== null) {
            $out['photos_24h'] = count($photos['since']);
            $out['trashed_24h'] = $photos['trashed'];
            $out['longest_daytime_gap_24h'] = self::longestDaytimeGap($photos['since'], $this->photoWindow($slug, $snapshot), $now);
        }
        [$out['last_sd_sync'], $syncNote] = $this->lastSync($slug);
        if ($syncNote !== null) {
            $notes[] = $syncNote;
        }

        return $out + ['notes' => $notes];
    }

    /**
     * Lectures communes au détail et au résumé.
     *
     * @return array{
     *     snapshot: array{version: string|null, version_at: string|null, diag: string, diag_at: string|null, settings: array<string, array{value: string, changed_at: string|null}>}|null,
     *     photos: array{last: int|null, since: list<int>, trashed: int}|null,
     *     contact: int|null,
     *     status: array{state: string, label: string, detail: string, last_photo: string, last_contact: string},
     *     notes: list<string>
     * }
     */
    private function facts(string $slug, int $now): array
    {
        $notes = [];
        $snapshot = $photos = $boardRequest = null;
        try {
            $snapshot = $this->control->getCameraSnapshot($slug);
        } catch (\Throwable) {
            $notes[] = 'Réglages et diagnostic illisibles (table de la caméra absente ou base indisponible).';
        }
        try {
            $boardRequest = $this->control->getLastBoardRequest($slug);
        } catch (\Throwable) {
            $notes[] = 'Dernier contact illisible.';
        }
        try {
            $photos = $this->gallery->captureTimes($slug, $now - self::DAY);
        } catch (\Throwable) {
            $notes[] = 'Dossier des photos illisible.';
        }

        $contact = GalleryCameraStatus::contact($snapshot['version_at'] ?? null, $boardRequest);
        $sleep = (int) ($snapshot['settings']['sleepTime']['value'] ?? 0);

        return [
            'snapshot' => $snapshot,
            'photos' => $photos,
            'contact' => $contact,
            'status' => GalleryCameraStatus::evaluate($photos['last'] ?? null, $contact !== null ? date('Y-m-d H:i:s', $contact) : null, $now, $sleep),
            'notes' => $notes,
        ];
    }

    /**
     * @return array{installed: string|null, published: string|null, up_to_date: bool|null}
     */
    private function firmware(string $slug, ?string $installed): array
    {
        $manifest = json_decode((string) @file_get_contents(($this->projectRoot ?? Paths::getProjectRoot()) . '/ota/cam/metadata.json'), true);
        $published = is_array($manifest) ? ($manifest[$slug]['version'] ?? null) : null;
        $published = is_scalar($published) && (string) $published !== '' ? (string) $published : null;

        return [
            'installed' => $installed,
            'published' => $published,
            'up_to_date' => $installed !== null && $published !== null ? version_compare($installed, $published, '>=') : null,
        ];
    }

    /**
     * @return array<string, mixed>|null null si la caméra n'a jamais envoyé de diagnostic
     */
    private static function diagnostic(string $encoded, ?string $receivedAt): ?array
    {
        $rows = GalleryCameraDiag::describe($encoded);
        if ($rows === []) {
            return null;
        }
        $out = ['received_at' => $receivedAt, 'items' => array_map(
            static fn (array $row): array => ['label' => $row['label'], 'value' => $row['value'], 'warning' => $row['warn']],
            $rows
        )];
        $sdNote = [
            '1' => 'Carte SD détectée au démarrage : cela ne prouve pas que l\'enregistrement des photos fonctionne.',
            '2' => 'Carte SD montée, mais la dernière photo n\'a pas pu y être enregistrée : carte pleine, protégée ou défectueuse, à vérifier sur place.',
        ][GalleryCameraDiag::parse($encoded)['sd'] ?? ''] ?? null;

        return $sdNote === null ? $out : $out + ['sd_note' => $sdNote];
    }

    /**
     * Réglages demandés, réglages appliqués (exposition et balance des blancs, seuls renvoyés par la
     * caméra) et réglages en attente : valeur appliquée différente, ou changement plus récent que le
     * dernier contact, ou réglage d'image que le firmware installé ne connaît pas. « auto » = défaut de la caméra, donc sans valeur attendue à comparer.
     *
     * @param array{version: string|null, diag: string, settings: array<string, array{value: string, changed_at: string|null}>, ...} $snapshot
     * @return array<string, mixed>
     */
    private static function settings(array $snapshot, ?int $contact): array
    {
        $diag = GalleryCameraDiag::parse($snapshot['diag']);
        $applied = [
            'aeLevel' => isset($diag['ae']) ? (int) $diag['ae'] : null,
            'wbMode' => isset($diag['wb']) ? (int) $diag['wb'] : null,
        ];
        $requested = $pending = [];
        foreach ($snapshot['settings'] as $name => $row) {
            $value = $requested[$name] = GalleryCameraSettings::present($name, $row['value']);
            $changedAt = GalleryCameraStatus::parseContact($row['changed_at']);
            $differs = is_int($value) && isset($applied[$name]) && $applied[$name] !== $value;
            $unread = $changedAt !== null && $contact !== null && $changedAt > $contact;
            $unsupported = is_int($value) && $name !== 'sleepTime' && !self::supportsImageSettings($snapshot['version']);
            if ($differs || $unread || $unsupported) {
                $pending[] = $name;
            }
        }

        return [
            'requested_settings' => $requested,
            'applied_settings' => $applied,
            'pending' => $pending !== [],
            'pending_settings' => $pending,
        ];
    }

    /**
     * Heures de prise de vue réellement suivies par la caméra : celles demandées si les deux sont
     * fixées et valides, sinon son défaut (ffp3 : 6 h-22 h ; msp1 et n3pp : lever au coucher du soleil).
     *
     * @param array{version: string|null, settings: array<string, array{value: string, changed_at: string|null}>, ...}|null $snapshot
     * @return array{0: int, 1: int}|null heures de début et de fin, null = lumière du jour
     */
    private function photoWindow(string $slug, ?array $snapshot): ?array
    {
        if ($snapshot !== null && self::supportsImageSettings($snapshot['version'])) {
            $start = GalleryCameraSettings::present('photoStartHour', $snapshot['settings']['photoStartHour']['value']);
            $end = GalleryCameraSettings::present('photoEndHour', $snapshot['settings']['photoEndHour']['value']);
            if (is_int($start) && is_int($end) && $start < $end) {
                return [$start, $end];
            }
        }

        return $slug === 'ffp3' ? [6, 22] : null;
    }

    /**
     * Plus long intervalle sans photo, en journée, sur les dernières 24 h (bords de la journée compris).
     *
     * @param list<int>                 $times  dates croissantes
     * @param array{0: int, 1: int}|null $window
     * @return array{minutes: int, from: string, to: string, ongoing: bool, daytime: string}|null
     */
    private static function longestDaytimeGap(array $times, ?array $window, int $now): ?array
    {
        $best = null;
        $today = (new \DateTimeImmutable('@' . $now))->setTimezone(new \DateTimeZone(self::CAMERA_TZ))->setTime(0, 0);
        foreach ([$today->modify('-1 day'), $today] as $day) {
            if ($window !== null) {
                [$start, $end] = [$day->getTimestamp() + $window[0] * 3600, $day->getTimestamp() + $window[1] * 3600];
            } else {
                $sun = date_sun_info($day->getTimestamp() + 12 * 3600, self::LATITUDE, self::LONGITUDE);
                [$start, $end] = [(int) $sun['sunrise'], (int) $sun['sunset']];
            }
            $start = max($start, $now - self::DAY);
            $end = min($end, $now);
            if ($start >= $end) {
                continue;
            }
            $previous = $start;
            foreach ([...array_filter($times, static fn (int $t): bool => $t > $start && $t < $end), $end] as $t) {
                if ($best === null || $t - $previous > $best[1] - $best[0]) {
                    $best = [$previous, $t];
                }
                $previous = $t;
            }
        }
        if ($best === null) {
            return null;
        }

        return [
            'minutes' => intdiv($best[1] - $best[0], 60),
            'from' => date('Y-m-d H:i:s', $best[0]),
            'to' => date('Y-m-d H:i:s', $best[1]),
            'ongoing' => $best[1] === $now,
            'daytime' => $window !== null ? sprintf('%d h à %d h, heure marocaine', $window[0], $window[1]) : 'du lever au coucher du soleil',
        ];
    }

    /**
     * @return array{0: array<string, mixed>|null, 1: string|null} session, note
     */
    private function lastSync(string $slug): array
    {
        try {
            $row = $this->sync->findLatest($slug);
        } catch (\Throwable) {
            return [null, 'Synchronisation de la carte SD : historique indisponible (table gallerySyncSessions absente ou illisible).'];
        }
        if ($row === null) {
            return [null, 'Aucune synchronisation de la carte SD enregistrée.'];
        }

        return [[
            'status' => (string) ($row['status'] ?? ''),
            'announced' => (int) ($row['total'] ?? 0),
            'received' => (int) ($row['received'] ?? 0),
            'failed' => (int) ($row['failed'] ?? 0),
            'started_at' => $row['started_at'] ?? null,
            'updated_at' => $row['updated_at'] ?? null,
            'finished_at' => $row['finished_at'] ?? null,
        ], null];
    }

    /**
     * @return array{at: string, age_seconds: int}|null
     */
    private static function moment(?int $ts, int $now): ?array
    {
        return $ts === null ? null : ['at' => date('Y-m-d H:i:s', $ts), 'age_seconds' => max(0, $now - $ts)];
    }
}
