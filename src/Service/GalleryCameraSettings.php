<?php

declare(strict_types=1);

namespace App\Service;

use App\Repository\GalleryControlRepository;

/**
 * Règles des réglages d'une caméra de galerie (GPIO 105 et 109-114), communes à la page
 * `/gallery/<slug>/control` et au connecteur MCP (`iot_camera_settings`) : un seul jeu de bornes.
 *
 * Différence voulue entre les deux entrées, sur `sleepTime` seulement : la page ramène une valeur
 * hors bornes à la borne ({@see normalizeForPage()}), le connecteur la refuse ({@see validate()}).
 */
final class GalleryCameraSettings
{
    /** Réglages modifiables. `mail`, `mailNotif`, `forceWakeUp` et `resetMode` n'en font pas partie. */
    public const NAMES = ['aeLevel', 'brightness', 'contrast', 'wbMode', 'photoStartHour', 'photoEndHour', 'sleepTime'];

    /** Bornes de la veille, en secondes (identiques au firmware : REMOTE_SLEEP_MIN/MAX_SECONDS). */
    public const SLEEP_MIN = 10;
    public const SLEEP_MAX = 86400;

    /** Balance des blancs du firmware, dans l'ordre des valeurs 0 à 4. */
    public const WB_LABELS = ['automatique', 'soleil', 'nuageux', 'bureau', 'intérieur'];

    public static function isSetting(string $name): bool
    {
        return in_array($name, self::NAMES, true);
    }

    /**
     * Saisie de la page de contrôle, un réglage à la fois.
     *
     * @return string|null null si la valeur est refusée
     */
    public static function normalizeForPage(string $name, string $value): ?string
    {
        if ($name === 'sleepTime') {
            return (string) max(self::SLEEP_MIN, min(self::SLEEP_MAX, (int) $value));
        }

        return GalleryControlRepository::normalizeBoundedParam($name, $value);
    }

    /**
     * Valide TOUS les réglages demandés pour une caméra (rien n'est ramené aux bornes en silence).
     *
     * Les deux heures forment une paire, comme dans le firmware : deux nombres avec début < fin, ou
     * deux « auto ». L'heure non demandée est celle déjà enregistrée.
     *
     * @param array<string, mixed>  $requested nom => valeur demandée (entier, ou « auto »)
     * @param array<string, string> $stored    valeurs enregistrées, telles qu'en base
     * @return array<string, string> valeurs prêtes à écrire
     *
     * @throws \InvalidArgumentException message en français
     */
    public static function validate(array $requested, array $stored): array
    {
        if ($requested === []) {
            throw new \InvalidArgumentException('indiquez au moins un réglage (' . implode(', ', self::NAMES) . ').');
        }
        $clean = [];
        foreach ($requested as $name => $value) {
            $clean[$name] = self::strict((string) $name, $value);
        }

        if (isset($clean['photoStartHour']) || isset($clean['photoEndHour'])) {
            $start = $clean['photoStartHour'] ?? self::storedHour('photoStartHour', $stored);
            $end = $clean['photoEndHour'] ?? self::storedHour('photoEndHour', $stored);
            $auto = GalleryControlRepository::AUTO;
            if (($start === $auto) !== ($end === $auto)) {
                throw new \InvalidArgumentException(sprintf(
                    'les deux heures vont ensemble (ici : début %s, fin %s). Donnez photoStartHour et photoEndHour, ou « auto » pour les deux.',
                    $start,
                    $end
                ));
            }
            if ($start !== $auto && (int) $start >= (int) $end) {
                throw new \InvalidArgumentException(sprintf('l\'heure de début (%s h) doit être avant l\'heure de fin (%s h).', $start, $end));
            }
        }

        return $clean;
    }

    /**
     * Valeur enregistrée, présentée : entier, ou « auto » (défaut de la caméra).
     */
    public static function present(string $name, string $stored): int|string
    {
        if ($name === 'sleepTime') {
            return (int) $stored;
        }
        $value = GalleryControlRepository::normalizeBoundedParam($name, trim($stored));

        // Illisible en base : le firmware retombe aussi sur son défaut.
        return $value === null || $value === GalleryControlRepository::AUTO ? GalleryControlRepository::AUTO : (int) $value;
    }

    private static function strict(string $name, mixed $value): string
    {
        if (!self::isSetting($name)) {
            throw new \InvalidArgumentException(sprintf('le réglage « %s » n\'est pas modifiable ici.', $name));
        }
        if (is_float($value) && floor($value) === $value) {
            $value = (int) $value;
        }
        $text = is_int($value) || is_string($value) ? trim((string) $value) : '';
        if ($name === 'sleepTime') {
            $parsed = filter_var($text, FILTER_VALIDATE_INT, ['options' => ['min_range' => self::SLEEP_MIN, 'max_range' => self::SLEEP_MAX]]);
            if ($parsed === false) {
                throw new \InvalidArgumentException(sprintf(
                    'sleepTime doit être un nombre entier de secondes entre %d et %d.',
                    self::SLEEP_MIN,
                    self::SLEEP_MAX
                ));
            }

            return (string) $parsed;
        }
        $normalized = $text === '' ? null : GalleryControlRepository::normalizeBoundedParam($name, $text);
        if ($normalized === null) {
            [$min, $max] = GalleryControlRepository::boundedRange($name);
            throw new \InvalidArgumentException(sprintf('%s doit être « auto » ou un entier de %d à %d.', $name, $min, $max));
        }

        return $normalized;
    }

    /**
     * @param array<string, string> $stored
     */
    private static function storedHour(string $name, array $stored): string
    {
        return (string) self::present($name, $stored[$name] ?? GalleryControlRepository::AUTO);
    }
}
