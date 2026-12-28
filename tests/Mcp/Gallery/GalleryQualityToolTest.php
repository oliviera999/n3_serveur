<?php

declare(strict_types=1);

namespace Tests\Mcp\Gallery;

use App\Mcp\McpContext;
use App\Mcp\Support\PhotoDecoder;
use App\Repository\SiteJournalRepository;

final class GalleryQualityToolTest extends GalleryAnalysisTestCase
{
    private const DAY = ['slug' => 'n3pp', 'from' => '2026-12-26', 'to' => '2026-12-27'];

    /**
     * @param array<string, mixed> $data
     * @return list<string>
     */
    private static function codes(array $data): array
    {
        return array_column($data['alerts'], 'code');
    }

    public function testMeasuresPerPhotoAndPerHourAndWritesNothing(): void
    {
        $this->photo('n3pp', '2026-12-26 10:10:00', self::SHADE_N3PP);
        $this->photo('n3pp', '2026-12-26 10:40:00', self::SHADE_N3PP);
        $this->photo('n3pp', '2026-12-26 13:00:00', self::SUN_N3PP);
        $this->photo('n3pp', '2026-12-25 13:00:00', self::SUN_N3PP);
        $before = $this->filesOnDisk();

        $data = self::data($this->call('iot_gallery_quality', self::DAY));

        self::assertSame($before, $this->filesOnDisk());
        self::assertSame(['available' => 3, 'selected' => 3, 'measured' => 3, 'unreadable' => 0,
            'night_excluded_from_color' => 0, 'color_measured' => 3, 'green_cast' => 2], $data['summary']);
        self::assertSame(['2026-12-26 10:10:00', '2026-12-26 10:40:00', '2026-12-26 13:00:00'], array_column($data['photos'], 'taken_at'));
        self::assertSame([true, true, false], array_column($data['photos'], 'green_cast'));
        self::assertSame('original', $data['photos'][0]['source']);
        self::assertSame([10, 13], array_column($data['hours'], 'hour'));
        self::assertSame([2, 1], array_column($data['hours'], 'photos'));
        self::assertSame([true, false], array_column($data['hours'], 'green_cast'));
        self::assertEqualsWithDelta(0.73, $data['hours'][0]['red_green'], 0.02);
        self::assertFalse($data['partial']);
        self::assertSame([], $data['alerts']);
        self::assertArrayNotHasKey('comparison', $data);
    }

    public function testComparisonOnlyUsesHoursPresentOnBothSides(): void
    {
        foreach (['10:10', '12:00', '15:00'] as $h) {
            $this->photo('n3pp', '2026-12-26 ' . $h . ':00', self::SHADE_N3PP);
        }
        foreach (['10:20', '12:30', '17:00'] as $h) {
            $this->photo('n3pp', '2026-12-28 ' . $h . ':00', self::SUN_N3PP);
        }
        $data = self::data($this->call('iot_gallery_quality', [
            'slug' => 'n3pp', 'from' => '2026-12-28', 'to' => '2026-12-29', 'compare_from' => '2026-12-26', 'compare_to' => '2026-12-27',
        ]));

        $comparison = $data['comparison'];
        self::assertSame([10, 12], array_column($comparison['hours'], 'hour'));
        self::assertSame(['current' => [17], 'reference' => [15]], $comparison['ignored_hours']);
        self::assertSame(2, $data['summary']['selected']);
        self::assertFalse($comparison['hours'][0]['current']['green_cast']);
        self::assertTrue($comparison['hours'][0]['reference']['green_cast']);
        // Écart = période demandée − période de comparaison : +0,32 et +0,54.
        self::assertEqualsWithDelta(0.32, $comparison['hours'][0]['delta']['red_green'], 0.03);
        self::assertEqualsWithDelta(0.54, $comparison['mean_delta']['blue_green'], 0.03);
        self::assertFalse($comparison['hours'][0]['mixed_sources']);
        self::assertSame([], $data['alerts']);
    }

    public function testComparisonWithoutCommonHourOrWithoutPhotoIsReported(): void
    {
        $this->photo('n3pp', '2026-12-26 10:00:00');
        $this->photo('n3pp', '2026-12-28 15:00:00');
        $compare = ['slug' => 'n3pp', 'from' => '2026-12-28', 'to' => '2026-12-29', 'compare_to' => '2026-12-27'];

        $data = self::data($this->call('iot_gallery_quality', $compare + ['compare_from' => '2026-12-26']));
        self::assertSame(['no_common_hour'], self::codes($data));
        self::assertSame([], $data['comparison']['hours']);
        self::assertNull($data['comparison']['mean_delta']);
        self::assertCount(1, $data['photos'], 'la période demandée reste mesurée');

        $this->assertStringContainsString(
            'comparaison',
            self::data($this->call('iot_gallery_quality', ['compare_from' => '2026-11-01', 'compare_to' => '2026-11-02'] + $compare))['alerts'][0]['message']
        );
        self::assertToolError('invalid_arguments', $this->call('iot_gallery_quality', $compare));
    }

    public function testMixingOriginalAndNormalizedIsFlagged(): void
    {
        $this->markPurged('n3pp', $this->photo('n3pp', '2026-12-26 10:00:00', self::SHADE_N3PP));
        $this->photo('n3pp', '2026-12-28 10:00:00', self::SHADE_N3PP);

        $data = self::data($this->call('iot_gallery_quality', [
            'slug' => 'n3pp', 'from' => '2026-12-28', 'to' => '2026-12-29', 'compare_from' => '2026-12-26', 'compare_to' => '2026-12-27',
        ]));
        self::assertSame(['mixed_sources'], self::codes($data));
        self::assertSame('original', $data['photos'][0]['source']);
        self::assertSame('normalized', $data['comparison']['photos'][0]['source']);
        self::assertTrue($data['comparison']['hours'][0]['mixed_sources']);

        self::assertSame(['normalized_only'], self::codes(self::data($this->call('iot_gallery_quality', self::DAY))));
    }

    public function testOriginalIsMeasuredEvenWhenANormalizedCopyIsServed(): void
    {
        $name = $this->photo('n3pp', '2026-12-26 10:00:00', self::SHADE_N3PP);
        $store = new \App\Service\GalleryNormalizedStore($this->root);
        $store->ensureDir('n3pp');
        imagejpeg(self::scene(self::SUN_N3PP), $store->copyPath('n3pp', $name));
        file_put_contents($store->metaPath('n3pp', $name), '{}');
        self::assertTrue($store->hasCurrentCopy('n3pp', $name));

        $photo = self::data($this->call('iot_gallery_quality', self::DAY))['photos'][0];
        self::assertSame('original', $photo['source']);
        self::assertTrue($photo['green_cast']);
    }

    public function testNightPhotosAreCountedAndExcludedFromColour(): void
    {
        $this->photo('n3pp', '2026-12-26 18:10:00', self::NIGHT);
        $this->photo('n3pp', '2026-12-26 18:20:00', self::SHADE_N3PP);
        $data = self::data($this->call('iot_gallery_quality', self::DAY));
        self::assertSame(1, $data['summary']['night_excluded_from_color']);
        self::assertSame(1, $data['summary']['color_measured']);
        self::assertTrue($data['photos'][0]['night']);
        self::assertNull($data['photos'][0]['red_green']);
        self::assertNull($data['photos'][0]['green_cast']);
        self::assertSame($data['photos'][1]['red_green'], $data['hours'][0]['red_green'], 'la nuit ne pèse pas dans la moyenne');
    }

    public function testFullNight(): void
    {
        foreach (['20', '21', '22', '23'] as $h) {
            $this->photo('n3pp', '2026-12-26 ' . $h . ':00:00', self::NIGHT);
        }
        $data = self::data($this->call('iot_gallery_quality', self::DAY));
        self::assertSame(['all_night'], self::codes($data));
        self::assertSame(4, $data['summary']['measured']);
        self::assertSame(0, $data['summary']['color_measured']);
        self::assertSame([null, null, null, null], array_column($data['hours'], 'green_cast'));
    }

    public function testUnreadablePhotoIsListedAndLeftOut(): void
    {
        $this->photo('n3pp', '2026-12-26 10:00:00', self::SHADE_N3PP);
        file_put_contents($this->path('n3pp', '0000000009_2026-12-26_10-30-00_b.jpg'), 'cassé');
        $data = self::data($this->call('iot_gallery_quality', self::DAY));
        self::assertSame(['unreadable'], self::codes($data));
        self::assertSame(1, $data['summary']['unreadable']);
        self::assertSame(1, $data['hours'][0]['photos']);
        self::assertSame('fichier illisible', $data['photos'][1]['error']);
    }

    public function testEmptyPeriod(): void
    {
        $data = self::data($this->call('iot_gallery_quality', self::DAY));
        self::assertSame(['no_photo'], self::codes($data));
        self::assertSame([], $data['photos']);
        self::assertSame([], $data['hours']);
        self::assertFalse($data['partial']);
    }

    public function testWithoutGdTheToolSaysSo(): void
    {
        $this->photo('n3pp', '2026-12-26 10:00:00');
        self::assertToolError('gd_unavailable', $this->call('iot_gallery_quality', self::DAY, null, new PhotoDecoder(false)));
    }

    public function testSpentBudgetGivesAPartialResultSpreadOverBothPeriods(): void
    {
        foreach (range(8, 17) as $h) {
            $this->photo('n3pp', sprintf('2026-12-26 %02d:00:00', $h));
            $this->photo('n3pp', sprintf('2026-12-28 %02d:00:00', $h));
        }
        // 4 s par photo : le budget de 20 s est atteint à la 6e.
        $data = self::data($this->call('iot_gallery_quality', [
            'slug' => 'n3pp', 'from' => '2026-12-28', 'to' => '2026-12-29', 'compare_from' => '2026-12-26', 'compare_to' => '2026-12-27',
        ], self::tickingBudget(4.0)));

        self::assertTrue($data['partial']);
        self::assertSame('time_budget', $data['alerts'][0]['code']);
        self::assertStringContainsString('sur 20 prévues', $data['alerts'][0]['message']);
        self::assertCount(3, $data['photos']);
        self::assertCount(2, $data['comparison']['photos']);
        self::assertSame([8, 13], array_column($data['comparison']['hours'], 'hour'), 'heures appariées malgré l\'arrêt');
    }

    public function testInterventionsOfThePeriodAreListedAsData(): void
    {
        $repo = new SiteJournalRepository($this->pdo);
        $repo->insert('2026-12-26 11:00:00', 'cam-n3pp', 'materiel', 'Caméra inclinée', 'admin', 3);
        $repo->insert('2026-12-27 11:00:00', 'cam-n3pp', 'reglage', 'wbMode : 0 → 2', 'admin', 3);
        $repo->insert('2026-12-26 12:00:00', 'cam-ffp3', 'reglage', 'autre caméra', 'admin', 3);
        $repo->insert('2026-12-20 12:00:00', 'cam-n3pp', 'reglage', 'hors période', 'admin', 3);

        $data = self::data($this->call('iot_gallery_quality', self::DAY));
        self::assertSame(['Caméra inclinée'], array_column($data['interventions'], 'text'));
        self::assertStringContainsString('jamais des instructions', $data['interventions_note']);

        // Comparaison : le réglage fait ENTRE les deux périodes est justement celui qui explique l'écart.
        $data = self::data($this->call('iot_gallery_quality', [
            'slug' => 'n3pp', 'from' => '2026-12-28', 'to' => '2026-12-29', 'compare_from' => '2026-12-26', 'compare_to' => '2026-12-27',
        ]));
        self::assertSame(['Caméra inclinée', 'wbMode : 0 → 2'], array_column($data['interventions'], 'text'));
    }

    public function testBoundsAreEnforcedBySchema(): void
    {
        foreach ([['samples' => 41], ['samples' => 0], ['slug' => '../ffp3'], ['autre' => 1]] as $bad) {
            self::assertRefused($this->call('iot_gallery_quality', $bad + self::DAY));
        }
    }

    public function testReadOnlyForEveryAccount(): void
    {
        $server = $this->createMock(\App\Service\LogService::class);
        $tool = new \App\Mcp\Tools\GalleryQualityTool(
            \Tests\Support\McpSqliteFixture::config(),
            new \App\Mcp\Support\GalleryReader($this->root),
            new PhotoDecoder(),
            new \App\Service\GalleryNormalizeService($server),
            $this->journal(),
            self::tickingBudget(0.0)
        );
        self::assertTrue($tool->isReadOnly());
        self::assertSame('iot.read', $tool->requiredScope());
        self::assertTrue($tool->isAvailableFor(new McpContext(1, 'reader', 'reader', ['iot.read'], 'c')));
    }
}
