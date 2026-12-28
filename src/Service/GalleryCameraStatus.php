<?php

declare(strict_types=1);

namespace App\Service;

use App\Util\DisplayTime;
use DateTimeImmutable;

/**
 * Statut réel d'une caméra de galerie (ESP32-CAM uploadphotosserver), affiché par le timelapse
 * à la place du « EN LIGNE » fixe d'avant 6.65.0.
 *
 * Deux signaux, tous deux déjà enregistrés par le serveur :
 *  - la dernière photo reçue (horodatage du fichier de la galerie) ;
 *  - le dernier contact de la carte (`Boards.last_request`, mis à jour à chaque lecture de
 *    l'état des sorties par le firmware, même sans photo).
 *
 * Ces délais s'allongent avec la veille réglée ({@see freshFor()}) : une caméra qui dort trois heures
 * n'est pas hors ligne entre deux réveils.
 *
 * - `online`    : photo reçue depuis moins de PHOTO_FRESH_SECONDS ;
 * - `no_photo`  : la carte contacte le serveur (< CONTACT_FRESH_SECONDS) mais n'envoie plus de
 *                 photo (normal la nuit si la caméra ne photographie pas, sinon à vérifier) ;
 * - `offline`   : ni photo ni contact récents ;
 * - `unknown`   : aucune photo ni contact connus.
 */
final class GalleryCameraStatus
{
    public const PHOTO_FRESH_SECONDS = 2 * 3600;

    public const CONTACT_FRESH_SECONDS = 30 * 60;

    /**
     * @param int|null    $lastPhotoTs  horodatage Unix de la dernière photo
     * @param string|null $lastContact  `Boards.last_request` tel que rendu par
     *                                  `GalleryControlRepository::getLastBoardRequest()` : déjà converti
     *                                  en heure de Casablanca, format 'd/m/Y H:i:s' (BoardRepository).
     *                                  Le format brut de la base ('Y-m-d H:i:s', heure serveur) est accepté aussi.
     * @param int         $sleepSeconds veille réglée sur la caméra (0 = inconnue)
     *
     * @return array{state: string, label: string, detail: string, last_photo: string, last_contact: string}
     */
    public static function evaluate(?int $lastPhotoTs, ?string $lastContact, int $now, int $sleepSeconds = 0): array
    {
        $contactTs = self::parseContact($lastContact);

        $photoStr = $lastPhotoTs !== null ? self::fmt($lastPhotoTs) : '';
        $contactStr = $contactTs !== null ? self::fmt($contactTs) : '';

        if ($lastPhotoTs !== null && $now - $lastPhotoTs <= self::freshFor(self::PHOTO_FRESH_SECONDS, $sleepSeconds)) {
            return [
                'state' => 'online',
                'label' => 'EN LIGNE',
                'detail' => 'dernière photo ' . self::ago($now - $lastPhotoTs),
                'last_photo' => $photoStr,
                'last_contact' => $contactStr,
            ];
        }

        if ($contactTs !== null && $now - $contactTs <= self::freshFor(self::CONTACT_FRESH_SECONDS, $sleepSeconds)) {
            return [
                'state' => 'no_photo',
                'label' => 'CONNECTÉE, SANS PHOTO',
                'detail' => $photoStr !== '' ? 'aucune photo depuis le ' . $photoStr : 'aucune photo reçue',
                'last_photo' => $photoStr,
                'last_contact' => $contactStr,
            ];
        }

        if ($lastPhotoTs === null && $contactTs === null) {
            return ['state' => 'unknown', 'label' => 'STATUT INCONNU', 'detail' => 'aucune photo ni contact enregistré', 'last_photo' => '', 'last_contact' => ''];
        }

        $last = max((int) $lastPhotoTs, (int) $contactTs);

        return [
            'state' => 'offline',
            'label' => 'HORS LIGNE',
            'detail' => 'dernier contact le ' . self::fmt($last),
            'last_photo' => $photoStr,
            'last_contact' => $contactStr,
        ];
    }

    /**
     * 6.65.1 : en 6.65.0 seul le format brut était lu ; le repository renvoie 'd/m/Y H:i:s'
     * (Casablanca), donc le contact était ignoré et une caméra qui interroge le serveur sans
     * envoyer de photo passait « HORS LIGNE » au lieu de « CONNECTÉE, SANS PHOTO ».
     */
    public static function parseContact(?string $lastContact): ?int
    {
        $value = trim((string) $lastContact);
        if ($value === '') {
            return null;
        }
        $display = DateTimeImmutable::createFromFormat('!d/m/Y H:i:s', $value, new \DateTimeZone(DisplayTime::DISPLAY_TZ));
        if ($display !== false) {
            return $display->getTimestamp();
        }
        $server = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $value, new \DateTimeZone($_ENV['APP_TIMEZONE'] ?? 'Europe/Paris'));

        return $server !== false ? $server->getTimestamp() : null;
    }

    /**
     * Dernier contact de la caméra : le plus ancien des deux signaux d'un même réveil. `Boards` seul ne
     * suffit pas, ses numéros 5 et 6 servent aussi aux cartes S3 de l'aquaponie
     * (`TableConfig::getPostDataBoardId()`), qui feraient passer une caméra éteinte pour connectée.
     */
    public static function contact(?string $versionAt, ?string $boardRequest): ?int
    {
        $times = array_filter(
            [self::parseContact($versionAt), self::parseContact($boardRequest)],
            static fn (?int $ts): bool => $ts !== null
        );

        return $times === [] ? null : min($times);
    }

    /** Délai toléré : au moins deux veilles et dix minutes, soit un réveil manqué. */
    private static function freshFor(int $default, int $sleepSeconds): int
    {
        return max($default, 2 * max(0, $sleepSeconds) + 600);
    }

    /** Durée lisible : « il y a 5 min », « il y a 1 h 20 ». */
    private static function ago(int $seconds): string
    {
        $seconds = max(0, $seconds);
        if ($seconds < 60) {
            return "à l'instant";
        }
        $min = intdiv($seconds, 60);
        if ($min < 60) {
            return 'il y a ' . $min . ' min';
        }
        $h = intdiv($min, 60);
        $m = $min % 60;

        return 'il y a ' . $h . ' h' . ($m > 0 ? ' ' . str_pad((string) $m, 2, '0', STR_PAD_LEFT) : '');
    }

    /** Date en heure de Casablanca (heure locale du projet). */
    private static function fmt(int $ts): string
    {
        return DisplayTime::toDisplay((new DateTimeImmutable())->setTimestamp($ts), 'd/m/Y à H:i');
    }
}
