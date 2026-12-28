<?php

declare(strict_types=1);

namespace App\Service;

/**
 * Diagnostic compact d'une caméra ESP32-CAM, joint par le firmware `uploadphotosserver` (>= 2.83)
 * à son POST de version et conservé dans la table de contrôle (GPIO 115, `state` = 64 caractères).
 *
 * Forme stockée : `sd=0;lost=3;fail=0;rssi=-67;rst=deepsleep;ae=-1;wb=0`.
 */
final class GalleryCameraDiag
{
    /** Taille de la colonne `UploadPhotoNOutputs.state` en production. */
    public const MAX_LENGTH = 64;

    /** @var array<string, array{0: string, 1: int, 2: int}> champ POST => [clé stockée, min, max] */
    private const INT_FIELDS = [
        'sd' => ['sd', -1, 2],
        'lost' => ['lost', 0, 99999],
        'camfail' => ['fail', 0, 65535],
        'rssi' => ['rssi', -127, 0],
        'ae' => ['ae', -2, 2],
        'wb' => ['wb', 0, 4],
    ];

    /**
     * @param array<string, mixed> $post
     *
     * @return string|null null si le firmware n'envoie aucun diagnostic (version < 2.83)
     */
    public static function encodeFromPost(array $post): ?string
    {
        $parts = [];
        foreach (self::INT_FIELDS as $field => [$key, $min, $max]) {
            $value = self::intOrNull($post[$field] ?? null);
            if ($value !== null) {
                $parts[] = $key . '=' . max($min, min($max, $value));
            }
        }
        $reset = $post['reset'] ?? null;
        if (is_string($reset) && preg_match('/^[a-z_]{1,9}$/', $reset) === 1) {
            $parts[] = 'rst=' . $reset;
        }

        return $parts === [] ? null : substr(implode(';', $parts), 0, self::MAX_LENGTH);
    }

    /**
     * Valeurs brutes du diagnostic stocké (`sd`, `lost`, `fail`, `rssi`, `ae`, `wb`, `rst`).
     *
     * @return array<string, string>
     */
    public static function parse(string $encoded): array
    {
        $raw = [];
        foreach (explode(';', $encoded) as $part) {
            [$key, $value] = array_pad(explode('=', $part, 2), 2, '');
            if ($key !== '') {
                $raw[$key] = $value;
            }
        }

        return $raw;
    }

    /**
     * Libellés pour la page de contrôle et le connecteur MCP.
     *
     * @return list<array{key: string, label: string, value: string, warn: bool}>
     */
    public static function describe(string $encoded): array
    {
        $raw = self::parse($encoded);
        $rows = [];
        if (isset($raw['sd'])) {
            $rows[] = [
                'key' => 'sd',
                'label' => 'Carte SD',
                'value' => [
                    '2' => "présente mais n'enregistre pas (pleine, protégée ou défectueuse)",
                    '1' => 'présente',
                    '0' => 'absente ou illisible',
                ][$raw['sd']] ?? 'pas encore testée',
                'warn' => in_array($raw['sd'], ['0', '2'], true),
            ];
        }
        if (isset($raw['lost'])) {
            $rows[] = [
                'key' => 'lost',
                'label' => 'Photos non livrées depuis la mise sous tension',
                'value' => $raw['lost'],
                'warn' => (int) $raw['lost'] > 0,
            ];
        }
        if (isset($raw['fail'])) {
            $rows[] = ['key' => 'fail', 'label' => 'Échecs caméra consécutifs', 'value' => $raw['fail'], 'warn' => (int) $raw['fail'] > 0];
        }
        if (isset($raw['rssi'])) {
            $rows[] = ['key' => 'rssi', 'label' => 'Signal WiFi', 'value' => $raw['rssi'] . ' dBm', 'warn' => (int) $raw['rssi'] < -80];
        }
        if (isset($raw['ae'])) {
            $rows[] = ['key' => 'ae', 'label' => 'Exposition appliquée', 'value' => $raw['ae'], 'warn' => false];
        }
        if (isset($raw['wb'])) {
            $rows[] = [
                'key' => 'wb',
                'label' => 'Balance des blancs appliquée',
                'value' => GalleryCameraSettings::WB_LABELS[(int) $raw['wb']] ?? $raw['wb'],
                'warn' => false,
            ];
        }
        if (isset($raw['rst'])) {
            $rows[] = [
                'key' => 'rst',
                'label' => 'Dernier démarrage',
                'value' => $raw['rst'] === 'deepsleep' ? 'réveil normal' : $raw['rst'],
                'warn' => in_array($raw['rst'], ['panic', 'brownout', 'int_wdt', 'task_wdt', 'wdt'], true),
            ];
        }

        return $rows;
    }

    private static function intOrNull(mixed $value): ?int
    {
        if (!is_scalar($value)) {
            return null;
        }
        $parsed = filter_var(trim((string) $value), FILTER_VALIDATE_INT);

        return $parsed === false ? null : $parsed;
    }
}
