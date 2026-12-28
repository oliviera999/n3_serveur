<?php

declare(strict_types=1);

namespace Tests\Mcp\Gallery;

use App\Mcp\Support\PhotoSampler;
use App\Mcp\Support\TimeBudget;
use PHPUnit\Framework\TestCase;

final class PhotoSamplerTest extends TestCase
{
    /**
     * @return list<array{name: string, ts: int}>
     */
    private static function entries(string $day, int $fromHour, int $toHour, int $stepSeconds): array
    {
        $entries = [];
        $end = strtotime($day . sprintf(' %02d:59:59', $toHour));
        for ($ts = strtotime($day . sprintf(' %02d:00:00', $fromHour)); $ts <= $end; $ts += $stepSeconds) {
            $entries[] = ['name' => date('Y-m-d_H-i-s', (int) $ts) . '_a.jpg', 'ts' => (int) $ts];
        }

        return $entries;
    }

    public function testBurstDoesNotTakeOverTheSample(): void
    {
        // Une photo toutes les 10 min de 8 h à 17 h, plus une rafale de 360 photos à 12 h.
        $entries = PhotoSampler::within(
            [...self::entries('2026-12-26', 8, 17, 600), ...self::entries('2026-12-26', 12, 12, 10)],
            (int) strtotime('2026-12-26 00:00:00'),
            (int) strtotime('2026-12-27 00:00:00')
        );
        $sample = PhotoSampler::spread($entries, 20);

        self::assertCount(20, $sample);
        self::assertSame(range(8, 17), PhotoSampler::hours($sample));
        $perHour = array_count_values(array_map(static fn (array $e): int => PhotoSampler::hour($e['ts']), $sample));
        self::assertSame([2], array_values(array_unique($perHour)));
        self::assertCount(20, array_unique(array_column($sample, 'ts')));
    }

    public function testSeveralDaysAndHoursAreCovered(): void
    {
        $entries = [];
        foreach (range(1, 24) as $day) {
            $entries = [...$entries, ...self::entries(sprintf('2026-12-%02d', $day), 0, 23, 3600)];
        }
        $sample = PhotoSampler::spread($entries, 24);

        self::assertCount(24, PhotoSampler::hours($sample), 'une photo par heure, pas 24 fois la même heure');
        $days = array_unique(array_map(static fn (array $e): string => date('d', $e['ts']), $sample));
        self::assertGreaterThan(12, count($days), 'et des jours variés');
    }

    public function testSmallSampleStillSpansTheDayAndNeverExceedsWhatExists(): void
    {
        $entries = self::entries('2026-12-26', 8, 17, 1800);
        self::assertSame([9, 13, 16], PhotoSampler::hours(PhotoSampler::spread($entries, 3)));
        self::assertCount(20, PhotoSampler::spread($entries, 40));
        self::assertSame([], PhotoSampler::spread([], 10));
        self::assertSame([12], PhotoSampler::hours(PhotoSampler::spread($entries, 2, [12, 22])));
    }

    public function testCoarseToFineIsAPermutationCoveringTheRangeFirst(): void
    {
        foreach ([0, 1, 2, 7, 24, 40] as $size) {
            $items = $size === 0 ? [] : range(0, $size - 1);
            $ordered = PhotoSampler::coarseToFine($items);
            sort($ordered);
            self::assertSame($items, $ordered);
        }
        $first = array_slice(PhotoSampler::coarseToFine(range(0, 39)), 0, 4);
        self::assertSame([0, 20, 10, 30], $first);
    }

    public function testTimeBudgetFollowsTheInjectedClock(): void
    {
        $now = 100.0;
        $budget = new TimeBudget(20.0, static function () use (&$now): float {
            return $now;
        });
        $now = 150.0;
        self::assertTrue($budget->isSpent());
        $running = $budget->start();
        $now = 169.9;
        self::assertFalse($running->isSpent());
        $now = 170.0;
        self::assertTrue($running->isSpent());
    }
}
