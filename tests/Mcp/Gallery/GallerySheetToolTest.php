<?php

declare(strict_types=1);

namespace Tests\Mcp\Gallery;

use App\Mcp\Support\GalleryReader;
use App\Mcp\Support\PhotoDecoder;

final class GallerySheetToolTest extends GalleryAnalysisTestCase
{
    private const DAY = ['slug' => 'ffp3', 'from' => '2026-12-26', 'to' => '2026-12-27'];

    /**
     * @param array<string, mixed> $result
     */
    private static function image(array $result): \GdImage
    {
        $images = array_values(array_filter($result['content'], static fn (array $c): bool => $c['type'] === 'image'));
        self::assertCount(1, $images, 'une seule image');
        self::assertSame('image/jpeg', $images[0]['mimeType']);
        $raw = (string) base64_decode($images[0]['data'], true);
        self::assertLessThanOrEqual(900_000, strlen($raw));
        $image = imagecreatefromstring($raw);
        self::assertInstanceOf(\GdImage::class, $image);
        self::assertLessThanOrEqual(1200, max(imagesx($image), imagesy($image)));

        return $image;
    }

    public function testTwelveLargePhotosFitInOneSmallJpeg(): void
    {
        foreach (range(7, 18) as $h) {
            $name = $this->photo('ffp3', sprintf('2026-12-26 %02d:00:00', $h), self::SHADE_FFP3, 1600, 1200);
            // Grain sur toute l'image : le pire cas pour le poids du JPEG.
            $noisy = imagecreatefromjpeg($this->path('ffp3', $name));
            self::assertNotFalse($noisy);
            for ($i = 0; $i < 1600 * 1200; $i += 5) {
                imagesetpixel($noisy, $i % 1600, intdiv($i, 1600), mt_rand(0, 0xFFFFFF));
            }
            imagejpeg($noisy, $this->path('ffp3', $name), 90);
        }
        $before = $this->filesOnDisk();

        $result = $this->call('iot_gallery_sheet', self::DAY + ['samples' => 12]);
        $data = self::data($result);
        $image = self::image($result);

        self::assertSame($before, $this->filesOnDisk());
        self::assertCount(12, $data['photos']);
        self::assertSame(range(1, 12), array_column($data['photos'], 'position'));
        self::assertSame([imagesx($image), imagesy($image)], [$data['image']['width'], $data['image']['height']]);
        self::assertGreaterThan(1100, max(imagesx($image), imagesy($image)));
        self::assertFalse($data['partial']);
    }

    public function testNamedPhotosKeepTheRequestedOrderWithALabelEach(): void
    {
        $early = $this->photo('ffp3', '2026-12-20 09:00:00', self::SUN_MSP1);
        $late = $this->photo('ffp3', '2026-12-26 09:00:00', self::SHADE_FFP3);
        $this->markPurged('ffp3', $early);

        $result = $this->call('iot_gallery_sheet', ['slug' => 'ffp3', 'filenames' => [$late, $early]]);
        $data = self::data($result);
        self::assertSame([$late, $early], array_column($data['photos'], 'filename'));
        self::assertSame(['original', 'normalized'], array_column($data['photos'], 'source'));

        // Bandeau de légende : du texte noir sur fond blanc au-dessus de la première vignette.
        $image = self::image($result);
        $dark = 0;
        for ($y = 0; $y < 20; $y++) {
            for ($x = 0; $x < 200; $x++) {
                $dark += (imagecolorat($image, $x, $y) & 0xFF) < 100 ? 1 : 0;
            }
        }
        self::assertGreaterThan(200, $dark);
        self::assertLessThan(2000, $dark);
    }

    public function testNamesWithAPathOrUnknownAreRefused(): void
    {
        $name = $this->photo('ffp3', '2026-12-26 09:00:00');
        file_put_contents($this->root . '/uploads/secret.jpg', (string) file_get_contents($this->path('ffp3', $name)));

        foreach (['../secret.jpg', '..\\secret.jpg', '/etc/passwd.jpg', 'a/b.jpg'] as $bad) {
            self::assertRefused($this->call('iot_gallery_sheet', ['slug' => 'ffp3', 'filenames' => [$name, $bad]]));
        }
        self::assertToolError('not_found', $this->call('iot_gallery_sheet', ['slug' => 'ffp3', 'filenames' => [$name, 'inconnue.jpg']]));
        // Même sans le contrôle du schéma, la galerie ne donne aucun chemin hors de son dossier.
        self::assertNull((new GalleryReader($this->root))->measurable('ffp3', '../secret.jpg'));
    }

    public function testNamesAndPeriodAreExclusive(): void
    {
        $names = [$this->photo('ffp3', '2026-12-26 09:00:00'), $this->photo('ffp3', '2026-12-26 10:00:00')];
        self::assertToolError('invalid_arguments', $this->call('iot_gallery_sheet', self::DAY + ['filenames' => $names]));
        self::assertToolError('invalid_arguments', $this->call('iot_gallery_sheet', ['slug' => 'ffp3', 'samples' => 4, 'filenames' => $names]));
    }

    public function testUnreadablePhotoLeavesALabelledCell(): void
    {
        $good = $this->photo('ffp3', '2026-12-26 09:00:00');
        $bad = '0000000002_2026-12-26_10-00-00_a.jpg';
        file_put_contents($this->path('ffp3', $bad), 'cassé');

        $result = $this->call('iot_gallery_sheet', self::DAY);
        $data = self::data($result);
        self::image($result);
        self::assertSame([null, 'fichier illisible'], array_column($data['photos'], 'error'));

        unlink($this->path('ffp3', $good));
        self::assertToolError('image_unavailable', $this->call('iot_gallery_sheet', self::DAY));
    }

    public function testEmptyPeriodGivesNoImage(): void
    {
        $result = $this->call('iot_gallery_sheet', self::DAY);
        self::assertSame([], self::data($result)['photos']);
        self::assertCount(1, $result['content']);
    }

    public function testFullNightStillGivesASheet(): void
    {
        foreach ([20, 21, 22] as $h) {
            $this->photo('ffp3', '2026-12-26 ' . $h . ':00:00', self::NIGHT);
        }
        $result = $this->call('iot_gallery_sheet', self::DAY);
        self::assertCount(3, self::data($result)['photos']);
        self::image($result);
    }

    public function testWithoutGdTheToolSaysSo(): void
    {
        $this->photo('ffp3', '2026-12-26 09:00:00');
        self::assertToolError('gd_unavailable', $this->call('iot_gallery_sheet', self::DAY, null, new PhotoDecoder(false)));
    }

    public function testSpentBudgetGivesAPartialSheet(): void
    {
        foreach (range(8, 13) as $h) {
            $this->photo('ffp3', sprintf('2026-12-26 %02d:00:00', $h));
        }
        $result = $this->call('iot_gallery_sheet', self::DAY, self::tickingBudget(7.0));
        $data = self::data($result);
        self::image($result);
        self::assertTrue($data['partial']);
        self::assertStringContainsString('manquante', $data['note']);
        self::assertSame([null, null, null], array_slice(array_column($data['photos'], 'error'), 0, 3));
        self::assertCount(3, array_filter(array_column($data['photos'], 'error')));
    }
}
