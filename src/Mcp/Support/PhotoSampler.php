<?php

declare(strict_types=1);

namespace App\Mcp\Support;

/**
 * Choix des photos à examiner sur une période (calcul pur).
 *
 * Répartition par HEURE de la journée d'abord, puis entre les photos de chaque heure : une rafale
 * (caméra en essai, rattrapage de carte SD) ne prend pas toute la place, et deux périodes échantillonnées
 * sur les mêmes heures se comparent à lumière équivalente.
 *
 * @phpstan-type Entry array{name: string, ts: int}
 */
final class PhotoSampler
{
    /**
     * Photos de la période, de la plus ancienne à la plus récente.
     *
     * @param list<Entry> $entries
     * @return list<Entry>
     */
    public static function within(array $entries, int $fromTs, int $toTs): array
    {
        $kept = array_values(array_filter($entries, static fn (array $e): bool => $e['ts'] >= $fromTs && $e['ts'] <= $toTs));
        usort($kept, static fn (array $a, array $b): int => [$a['ts'], $a['name']] <=> [$b['ts'], $b['name']]);

        return $kept;
    }

    /**
     * Heures de la journée (0–23, heure du serveur) où il existe au moins une photo.
     *
     * @param list<Entry> $entries
     * @return list<int>
     */
    public static function hours(array $entries): array
    {
        $hours = array_values(array_unique(array_map(static fn (array $e): int => self::hour($e['ts']), $entries)));
        sort($hours);

        return $hours;
    }

    public static function hour(int $ts): int
    {
        return (int) date('G', $ts);
    }

    /**
     * Au plus $count photos, réparties entre les heures demandées (défaut : toutes) puis dans chaque heure.
     *
     * @param list<Entry> $entries triées ({@see within()})
     * @param list<int>|null $hours
     * @return list<Entry> de la plus ancienne à la plus récente
     */
    public static function spread(array $entries, int $count, ?array $hours = null): array
    {
        $hours ??= self::hours($entries);
        $byHour = [];
        foreach ($entries as $entry) {
            $byHour[self::hour($entry['ts'])][] = $entry;
        }
        $hours = array_values(array_filter($hours, static fn (int $h): bool => isset($byHour[$h])));
        if ($hours === [] || $count < 1) {
            return [];
        }
        if (count($hours) > $count) {
            $step = count($hours) / $count;
            $hours = array_map(static fn (int $i): int => $hours[(int) floor(($i + 0.5) * $step)], range(0, $count - 1));
        }

        // Une photo par heure à chaque tour, jusqu'à épuisement de l'échantillon ou des photos.
        $order = self::coarseToFine($hours);
        $quota = array_fill_keys($order, 0);
        $left = min($count, array_sum(array_map(static fn (int $h): int => count($byHour[$h]), $order)));
        while ($left > 0) {
            foreach ($order as $hour) {
                if ($left > 0 && $quota[$hour] < count($byHour[$hour])) {
                    $quota[$hour]++;
                    $left--;
                }
            }
        }

        // Décalage propre à chaque heure : avec une photo par heure sur plusieurs jours, les jours changent aussi.
        $picked = [];
        foreach ($order as $rank => $hour) {
            $offset = self::fraction($rank + 1);
            for ($k = 0; $k < $quota[$hour]; $k++) {
                $picked[] = $byHour[$hour][(int) floor(($k + $offset) * count($byHour[$hour]) / $quota[$hour])];
            }
        }
        usort($picked, static fn (array $a, array $b): int => [$a['ts'], $a['name']] <=> [$b['ts'], $b['name']]);

        return $picked;
    }

    /**
     * Même liste, dans un ordre qui couvre d'abord toute l'étendue puis affine (0, ½, ¼, ¾…) : interrompu
     * en cours de route, un traitement a quand même vu toute la période.
     *
     * @template T
     * @param list<T> $items
     * @return list<T>
     */
    public static function coarseToFine(array $items): array
    {
        $rank = array_map([self::class, 'fraction'], array_keys($items));
        $size = max(1, count($items));
        $slots = array_keys($items);
        // Position visée par le i-ème passage = fraction(i) × taille ; on prend la case libre la plus proche.
        $ordered = [];
        foreach ($rank as $fraction) {
            $target = $fraction * $size;
            $best = null;
            foreach ($slots as $slot) {
                if ($best === null || abs($slot - $target) < abs($best - $target)) {
                    $best = $slot;
                }
            }
            if ($best !== null) {
                $ordered[] = $items[$best];
                unset($slots[$best]);
            }
        }

        return $ordered;
    }

    /**
     * Suite de van der Corput en base 2 : 0, ½, ¼, ¾, ⅛, ⅝…
     * (https://fr.wikipedia.org/wiki/Suite_de_van_der_Corput).
     */
    private static function fraction(int $index): float
    {
        $value = 0.0;
        for ($weight = 0.5; $index > 0; $index >>= 1, $weight /= 2) {
            $value += ($index & 1) * $weight;
        }

        return $value;
    }
}
