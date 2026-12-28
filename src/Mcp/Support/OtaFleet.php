<?php

declare(strict_types=1);

namespace App\Mcp\Support;

use App\Mcp\McpConfig;
use App\Repository\DeviceEventRepository;
use App\Repository\GalleryControlRepository;
use App\Repository\McpReadRepository;
use App\Repository\OtaEventRepository;
use App\Repository\OtaReleaseRepository;
use App\Service\OtaChannelPolicy;
use App\Service\OtaReleaseSyncService;
use App\Util\FirmwareVersion;

/**
 * Mises à jour OTA vues du connecteur, pour `iot_ota_status` et `iot_ota_channel` : canaux réels,
 * version publiée / installée de chaque carte, et efficacité réelle de la pause.
 *
 * Les canaux viennent des manifestes présents dans `ota/` : `root` (manifeste commun des cartes
 * ffp5cs), un canal par dossier à manifeste, et les dossiers de binaires cités par le manifeste racine
 * (`esp32-wroom`…). Aucune écriture.
 */
final class OtaFleet
{
    /** Sans contact depuis plus longtemps, un module ancien n'est pas « en retard » : il est éteint. */
    public const ACTIVE_DAYS = 7;

    /** Fenêtre de preuve de {@see policyEffect()}. */
    public const EVIDENCE_DAYS = 30;

    public const STATUS_UP_TO_DATE = 'a_jour';
    public const STATUS_LATE = 'en_retard';
    public const STATUS_SILENT_OLD = 'inactif_version_ancienne';
    public const STATUS_AHEAD = 'plus_recente_que_publiee';
    public const STATUS_UNKNOWN = 'inconnu';

    /**
     * Cartes connues : publication (cible, canal, carte de {@see OtaReleaseSyncService}) et source de la
     * version installée (famille + environnement, ou caméra).
     *
     * @var list<array{id: string, label: string, release: array{string, string, string}, family?: string, env?: string, camera?: string}>
     */
    private const MODULES = [
        ['id' => 'ffp3-wroom', 'label' => 'Aquaponie (ffp5cs), carte WROOM', 'release' => ['ffp5', 'prod', 'esp32-wroom'], 'family' => 'ffp3', 'env' => 'prod'],
        ['id' => 'ffp3-s3', 'label' => 'Aquamobile (ffp5cs), carte S3', 'release' => ['ffp5', 'prod', 'esp32-s3'], 'family' => 'ffp3', 'env' => 's3'],
        ['id' => 'ffp3-wroom-test', 'label' => 'Aquaponie (ffp5cs), carte WROOM de test', 'release' => ['ffp5', 'test', 'esp32-wroom'], 'family' => 'ffp3', 'env' => 'test'],
        ['id' => 'ffp3-s3-test', 'label' => 'Aquaponie (ffp5cs), carte S3 de test', 'release' => ['ffp5', 'test', 'esp32-s3'], 'family' => 'ffp3', 'env' => 's3test'],
        ['id' => 'n3pp', 'label' => 'Serre / élevage (n3pp)', 'release' => ['n3pp', 'n3pp', '-'], 'family' => 'n3pp', 'env' => 'prod'],
        ['id' => 'n3pp-test', 'label' => 'Serre / élevage (n3pp), carte de test', 'release' => ['n3pp-test', 'n3pp-test', '-'], 'family' => 'n3pp', 'env' => 'n3pp_test'],
        ['id' => 'msp1', 'label' => 'Station météo (msp1)', 'release' => ['msp', 'msp', '-'], 'family' => 'msp1', 'env' => 'prod'],
        ['id' => 'msp1-test', 'label' => 'Station météo (msp1), carte de test', 'release' => ['msp-test', 'msp-test', '-'], 'family' => 'msp1', 'env' => 'msp_test'],
        ['id' => 'cam-ffp3', 'label' => 'Caméra de l\'aquaponie (ffp3)', 'release' => ['cam', 'cam', 'ffp3'], 'camera' => 'ffp3'],
        ['id' => 'cam-n3pp', 'label' => 'Caméra de la serre (n3pp)', 'release' => ['cam', 'cam', 'n3pp'], 'camera' => 'n3pp'],
        ['id' => 'cam-msp1', 'label' => 'Caméra de la station météo (msp1)', 'release' => ['cam', 'cam', 'msp1'], 'camera' => 'msp1'],
    ];

    public function __construct(
        private McpConfig $config,
        private OtaReleaseSyncService $manifests,
        private OtaChannelPolicy $policy,
        private OtaEventRepository $events,
        private OtaReleaseRepository $releases,
        private DeviceEventRepository $deviceEvents,
        private McpReadRepository $reads,
        private GalleryControlRepository $cameras,
    ) {
    }

    /**
     * Canaux connus, avec les cartes que chacun concerne.
     *
     * @return array<string, array{covers: string, pause_blocks: string}>
     */
    public function channels(): array
    {
        $labels = [];
        foreach ($this->manifests->manifestChannels() as $channel) {
            $labels[$channel] = [];
        }
        $known = array_column(self::MODULES, null, 'id');
        $binaries = [];
        foreach ($this->published() as $id => $release) {
            $label = $known[$id]['label'] ?? 'Carte ' . $id;
            foreach ($release['channels'] as $channel) {
                $labels[$channel][] = $label;
            }
            if (count($release['channels']) > 1) {
                $binaries[] = $release['channels'][1];
            }
        }
        $out = [];
        foreach ($labels as $channel => $cards) {
            $list = $cards === [] ? 'cartes du dossier « ' . $channel . ' »' : implode(' ; ', $cards);
            $out[$channel] = [
                'covers' => match ($channel) {
                    OtaChannelPolicy::ROOT_CHANNEL => 'TOUTES les cartes ffp5cs de l\'aquaponie : ' . $list,
                    'cam' => 'Les TROIS caméras ensemble : ' . $list,
                    default => $list,
                },
                'pause_blocks' => match (true) {
                    $channel === OtaChannelPolicy::ROOT_CHANNEL => 'annonce des nouvelles versions',
                    in_array($channel, $binaries, true) => 'téléchargement seul (la carte voit la nouvelle version sans pouvoir la prendre)',
                    default => 'annonce et téléchargement',
                },
            ];
        }

        return $out;
    }

    /**
     * État de chaque carte : version publiée, installée, dernier contact, verdict.
     *
     * @return list<array<string, mixed>>
     */
    public function modules(?int $now = null): array
    {
        $now ??= time();
        $published = $this->published();
        $policy = $this->policyState();
        $out = [];
        foreach (self::MODULES as $module) {
            $release = $published[$module['id']] ?? null;
            unset($published[$module['id']]);
            $out[] = $this->describe($module, $release, $policy, $now);
        }
        foreach ($published as $id => $release) {
            $out[] = $this->describe(['id' => $id, 'label' => 'Carte ' . $id], $release, $policy, $now);
        }

        return $out;
    }

    /**
     * La pause a-t-elle un effet ? Preuve exigée : un fichier réellement servi par le site (200 / 206).
     * Tant qu'Apache sert `ota/` lui-même, seules les demandes de fichiers absents (404) sont journalisées.
     *
     * @return array{policy_effective: bool, explanation: string, last_success_at: ?string}
     */
    public function policyEffect(?int $now = null): array
    {
        $summary = $this->events->statusSummary(date('Y-m-d H:i:s', ($now ?? time()) - self::EVIDENCE_DAYS * 86400));
        $success = array_filter([$summary[200]['last_at'] ?? null, $summary[206]['last_at'] ?? null]);
        if ($success !== []) {
            $last = max($success);

            return [
                'policy_effective' => true,
                'explanation' => 'Les cartes téléchargent bien par le site (dernier envoi réussi : ' . $last . ') : une pause est appliquée.',
                'last_success_at' => $last,
            ];
        }
        $total = array_sum(array_column($summary, 'count'));
        $held = $summary[503]['count'] ?? 0;
        $seen = 'Aucun téléchargement réussi n\'est enregistré par le site depuis ' . self::EVIDENCE_DAYS . ' jours';

        return [
            'policy_effective' => false,
            'explanation' => match (true) {
                $held > 0 => $seen . ', mais ' . $held . ' demande(s) ont reçu « réessayez plus tard » : le site voit bien passer les '
                    . 'cartes, et tous les canaux qu\'elles utilisent sont sans doute retenus.',
                $total > 0 => $seen . ' : ' . $total . ' demande(s) enregistrée(s), aucune n\'a abouti. Les fichiers sont probablement envoyés '
                    . 'directement par le serveur web, sans passer par le site : une pause n\'arrêterait aucune carte.',
                default => $seen . ', et aucune demande non plus : rien ne prouve qu\'une pause arrêterait les cartes.',
            },
            'last_success_at' => null,
        ];
    }

    /**
     * Pauses et essais limités (canari) en vigueur.
     *
     * @return array{paused_channels: list<string>, canary_channels: list<string>, canary_boards: list<string>}
     */
    public function policyState(): array
    {
        try {
            return $this->policy->describe();
        } catch (\PDOException) {
            // Premier accès aux réglages sous transaction READ ONLY : le CREATE TABLE IF NOT EXISTS de
            // ServerSettingsRepository est refusé, une seule fois par instance ; la relecture passe.
            return $this->policy->describe();
        }
    }

    /**
     * Derniers binaires servis par le site sur la fenêtre de preuve.
     *
     * @return list<array{path: string, last_at: string, last_complete_at: ?string, requests: int}>
     */
    public function downloads(?int $now = null): array
    {
        return $this->events->servedBinaries(date('Y-m-d H:i:s', ($now ?? time()) - self::EVIDENCE_DAYS * 86400));
    }

    /**
     * Publications lues dans `ota/`, par identifiant de carte. `channels` : canal de l'annonce, puis
     * celui du fichier s'il est différent.
     *
     * @return array<string, array{version: string, manifest: array{target: string, channel: string, board: string, version: string, published_at: string, ...}, channels: non-empty-list<string>}>
     */
    private function published(): array
    {
        $ids = [];
        foreach (self::MODULES as $module) {
            $ids[implode('/', $module['release'])] = $module['id'];
        }
        $out = [];
        foreach ($this->manifests->discover(false) as $r) {
            $key = $r['target'] . '/' . $r['channel'] . '/' . $r['board'];
            $announce = $r['target'] === 'ffp5' ? OtaChannelPolicy::ROOT_CHANNEL : $r['target'];
            $file = preg_match('#/ota/([^?\#]+)#', (string) $r['bin_url'], $m) === 1 ? OtaChannelPolicy::channelOf($m[1]) : $announce;
            $out[$ids[$key] ?? $key] = [
                'version' => $r['version'],
                'manifest' => $r,
                'channels' => array_values(array_unique([$announce, $file])),
            ];
        }

        return $out;
    }

    /**
     * Date de publication de CETTE version : le journal `ota_releases` la connaît par carte, alors que la
     * date du manifeste change dès qu'une autre carte du même manifeste est mise à jour.
     *
     * @param array{target: string, channel: string, board: string, version: string, published_at: string, ...} $release
     */
    private function publishedAt(array $release): string
    {
        $known = $this->releases->latest($release['target'], $release['channel'], $release['board']);

        return $known !== null && (string) $known['version'] === $release['version']
            ? (string) $known['published_at']
            : $release['published_at'];
    }

    /**
     * @param array{id: string, label: string, family?: string, env?: string, camera?: string} $module
     * @param array{version: string, manifest: array{target: string, channel: string, board: string, version: string, published_at: string, ...}, channels: non-empty-list<string>}|null $release
     * @param array{paused_channels: list<string>, canary_channels: list<string>, canary_boards: list<string>} $policy
     * @return array<string, mixed>
     */
    private function describe(array $module, ?array $release, array $policy, int $now): array
    {
        [$installed, $lastContact, $note] = $this->installed($module);
        $contactTs = $lastContact !== null ? strtotime($lastContact) : false;
        $silentDays = $contactTs === false ? null : max(0, intdiv($now - $contactTs, 86400));
        $active = $silentDays === null ? null : $now - $contactTs <= self::ACTIVE_DAYS * 86400;
        $order = FirmwareVersion::compare($installed, $release['version'] ?? null);
        $status = match (true) {
            $order === null => self::STATUS_UNKNOWN,
            $order === 0 => self::STATUS_UP_TO_DATE,
            $order > 0 => self::STATUS_AHEAD,
            $active === false => self::STATUS_SILENT_OLD,
            default => self::STATUS_LATE,
        };
        $channels = $release['channels'] ?? [];
        $paused = array_values(array_intersect($channels, $policy['paused_channels']));
        $canary = array_values(array_intersect($channels, $policy['canary_channels']));
        $note ??= match (true) {
            $release === null => 'Aucune version publiée pour cette carte sur le site.',
            $installed === null => 'La carte n\'a jamais envoyé sa version.',
            $status === self::STATUS_UNKNOWN => 'Version illisible : comparaison impossible.',
            $status === self::STATUS_SILENT_OLD => 'Carte sans contact depuis ' . $silentDays . ' jours : elle ne peut pas se mettre à jour '
                . 'tant qu\'elle est éteinte. Ce n\'est pas un retard de mise à jour.',
            $status === self::STATUS_LATE && $paused !== [] => 'Mise à jour retenue par la pause (' . implode(', ', $paused) . ').',
            $status === self::STATUS_LATE => 'Carte active qui n\'a pas encore pris la version publiée (vérification environ toutes les 2 h).',
            default => null,
        };

        $out = [
            'id' => $module['id'],
            'label' => $module['label'],
            'status' => $status,
            'installed_version' => $installed,
            'published_version' => $release['version'] ?? null,
            'published_at' => $release !== null ? $this->publishedAt($release['manifest']) : null,
            'active' => $active,
            'last_contact' => $lastContact,
            'silent_days' => $silentDays,
            'channels' => $channels,
            'paused_by' => $paused,
        ];
        if ($canary !== []) {
            $out['canary_channels'] = $canary;
        }
        if ($note !== null) {
            $out['note'] = $note;
        }
        if (isset($module['family'], $module['env']) && $this->isReadable($module['env'])) {
            $report = $this->deviceEvents->lastOtaReport($module['family'], $module['env']);
            if ($report !== null) {
                $report['detail'] = $report['detail'] !== null ? SecretScanner::mask($report['detail']) : null;
                $out['last_update_report'] = $report;
            }
        }

        return $out;
    }

    /**
     * Dernière version envoyée et dernier contact d'une carte.
     *
     * @param array{id: string, label: string, family?: string, env?: string, camera?: string} $module
     * @return array{?string, ?string, ?string} version, dernier contact, note si la lecture est impossible
     */
    private function installed(array $module): array
    {
        try {
            if (isset($module['camera'])) {
                $board = (string) $this->cameras->getModule($module['camera'])['board'];

                return [$this->cameras->getFirmwareVersion($module['camera']), $this->reads->boardLastRequest($board), null];
            }
            if (!isset($module['family'], $module['env'])) {
                return [null, null, 'Le site ne sait pas relier cette carte à ses mesures.'];
            }
            if (!$this->isReadable($module['env'])) {
                return [null, null, 'Carte de test : son environnement (' . $module['env'] . ') n\'est pas ouvert au connecteur.'];
            }
            $family = $module['family'];

            return EnvironmentScope::run($module['env'], function () use ($family): array {
                $version = null;
                $last = null;
                foreach ([$this->reads->latest($family), $this->reads->lastHeartbeat($family)] as $row) {
                    $at = (string) ($row['reading_time'] ?? '');
                    if ($at === '') {
                        continue;
                    }
                    $newer = $last === null || $at > $last;
                    $sent = trim((string) ($row['version'] ?? ''));
                    if ($sent !== '' && ($version === null || $newer)) {
                        $version = $sent;
                    }
                    $last = $newer ? $at : $last;
                }

                return [$version, $last, null];
            });
        } catch (\PDOException) {
            return [null, null, 'Données de cette carte illisibles (table absente ou migration en attente).'];
        }
    }

    private function isReadable(string $env): bool
    {
        return in_array($env, $this->config->allowedEnvs(), true);
    }
}
