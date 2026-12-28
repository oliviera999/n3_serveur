<?php

declare(strict_types=1);

namespace App\Util;

/**
 * Comparaison de versions de firmware, comme le font les cartes elles-mêmes
 * (`n3_ota.cpp::compareVersions`, `OTAManager::compareVersions`) : `MAJEUR.MINEUR[.CORRECTIF]`,
 * composante par composante, en ENTIERS (15.9 < 15.36 ; 2.9 < 2.85), correctif absent = 0.
 *
 * `version_compare()` classe 4.67 avant 4.67.0, que les cartes tiennent pour identiques.
 */
final class FirmwareVersion
{
    /** Négatif, 0 ou positif comme `<=>` ; null si l'une des deux versions est illisible. */
    public static function compare(?string $a, ?string $b): ?int
    {
        $left = self::parse($a);
        $right = self::parse($b);

        return $left === null || $right === null ? null : $left <=> $right;
    }

    /** @return array{int, int, int}|null */
    private static function parse(?string $version): ?array
    {
        if ($version === null || preg_match('/^\s*(\d{1,9})\.(\d{1,9})(?:\.(\d{1,9}))?/', $version, $m) !== 1) {
            return null;
        }

        return [(int) $m[1], (int) $m[2], (int) ($m[3] ?? 0)];
    }
}
