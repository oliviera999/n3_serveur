<?php

declare(strict_types=1);

namespace App\Mcp\Support;

/**
 * Mesures de qualité d'une photo (calcul pur : ni fichier, ni horloge, ni base).
 *
 * La teinte se lit dans les pixels sombres, comme dans les relevés faits à la main sur les trois
 * caméras : les zones claires, souvent saturées, la masquent.
 *
 * @phpstan-type Metrics array{luma: float, white_pct: float, black_pct: float, red_green: float|null, blue_green: float|null}
 */
final class PhotoMetrics
{
    /** Côté maximal de l'image à mesurer : au-delà, on ne gagne que du temps de calcul. */
    public const ANALYSIS_EDGE = 320;

    public const WHITE_MIN = 245;
    public const BLACK_MAX = 16;
    public const DARK_MIN = 10;
    public const DARK_MAX = 80;

    /** Teinte verte : les DEUX rapports sous leur seuil. */
    public const GREEN_CAST_RED_GREEN = 0.90;
    public const GREEN_CAST_BLUE_GREEN = 0.60;

    /** En dessous de cette part de pixels sombres, le rapport ne tient qu'à quelques pixels : non rendu. */
    private const MIN_DARK_RATIO = 0.005;

    /**
     * @return Metrics
     */
    public static function measure(\GdImage $image): array
    {
        $width = imagesx($image);
        $height = imagesy($image);
        $total = $width * $height;
        $sum = $white = $black = $dark = $red = $green = $blue = 0;

        // Luminosité en millièmes, en entiers : un pixel (245, 245, 245) vaut exactement 245.
        for ($y = 0; $y < $height; $y++) {
            for ($x = 0; $x < $width; $x++) {
                $rgb = imagecolorat($image, $x, $y);
                $r = ($rgb >> 16) & 0xFF;
                $g = ($rgb >> 8) & 0xFF;
                $b = $rgb & 0xFF;
                $luma = 299 * $r + 587 * $g + 114 * $b;
                $sum += $luma;
                if ($luma >= self::WHITE_MIN * 1000) {
                    $white++;
                } elseif ($luma <= self::BLACK_MAX * 1000) {
                    $black++;
                }
                if ($luma >= self::DARK_MIN * 1000 && $luma <= self::DARK_MAX * 1000) {
                    $dark++;
                    $red += $r;
                    $green += $g;
                    $blue += $b;
                }
            }
        }
        $usable = $green > 0 && $dark >= $total * self::MIN_DARK_RATIO;

        return [
            'luma' => $sum / $total / 1000.0,
            'white_pct' => 100.0 * $white / $total,
            'black_pct' => 100.0 * $black / $total,
            'red_green' => $usable ? (float) $red / $green : null,
            'blue_green' => $usable ? (float) $blue / $green : null,
        ];
    }

    public static function greenCast(?float $redGreen, ?float $blueGreen): ?bool
    {
        return $redGreen === null || $blueGreen === null
            ? null
            : $redGreen < self::GREEN_CAST_RED_GREEN && $blueGreen < self::GREEN_CAST_BLUE_GREEN;
    }

    /**
     * Moyenne de chaque mesure, sur les photos où elle existe.
     *
     * @param non-empty-list<Metrics> $rows
     * @return Metrics
     */
    public static function average(array $rows): array
    {
        $mean = static function (string $key) use ($rows): ?float {
            $values = array_filter(array_column($rows, $key), static fn (?float $v): bool => $v !== null);

            return $values === [] ? null : array_sum($values) / count($values);
        };

        return [
            'luma' => (float) $mean('luma'),
            'white_pct' => (float) $mean('white_pct'),
            'black_pct' => (float) $mean('black_pct'),
            'red_green' => $mean('red_green'),
            'blue_green' => $mean('blue_green'),
        ];
    }

    /**
     * Écart mesure par mesure ($a − $b), null dès qu'un des deux côtés manque.
     *
     * @param Metrics $a
     * @param Metrics $b
     * @return Metrics
     */
    public static function delta(array $a, array $b): array
    {
        $ratio = static fn (?float $x, ?float $y): ?float => $x === null || $y === null ? null : $x - $y;

        return [
            'luma' => $a['luma'] - $b['luma'],
            'white_pct' => $a['white_pct'] - $b['white_pct'],
            'black_pct' => $a['black_pct'] - $b['black_pct'],
            'red_green' => $ratio($a['red_green'], $b['red_green']),
            'blue_green' => $ratio($a['blue_green'], $b['blue_green']),
        ];
    }

    /**
     * Arrondis d'affichage (les seuils, eux, s'appliquent toujours aux valeurs exactes).
     *
     * @param Metrics $m
     * @return Metrics
     */
    public static function rounded(array $m): array
    {
        return [
            'luma' => round($m['luma'], 1),
            'white_pct' => round($m['white_pct'], 1),
            'black_pct' => round($m['black_pct'], 1),
            'red_green' => $m['red_green'] === null ? null : round($m['red_green'], 3),
            'blue_green' => $m['blue_green'] === null ? null : round($m['blue_green'], 3),
        ];
    }
}
