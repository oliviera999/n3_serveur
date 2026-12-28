<?php

declare(strict_types=1);

namespace Tests\Mcp\Gallery;

use App\Mcp\Support\PhotoDecoder;
use App\Mcp\Support\PhotoMetrics;

final class PhotoMetricsTest extends GalleryAnalysisTestCase
{
    /**
     * Repères relevés sur les vraies caméras (cahier des charges, lot 2).
     *
     * @return iterable<string, array{0: array{0: int, 1: int, 2: int}, 1: float, 2: float, 3: bool}>
     */
    public static function referenceCases(): iterable
    {
        yield 'n3pp à l\'ombre' => [self::SHADE_N3PP, 0.73, 0.26, true];
        yield 'ffp3 à l\'ombre' => [self::SHADE_FFP3, 0.45, 0.25, true];
        yield 'n3pp au soleil' => [self::SUN_N3PP, 1.05, 0.80, false];
        yield 'msp1 au soleil' => [self::SUN_MSP1, 0.87, 0.75, false];
    }

    /**
     * @dataProvider referenceCases
     * @param array{0: int, 1: int, 2: int} $dark
     */
    public function testReferenceCasesThroughJpegAndReduction(array $dark, float $redGreen, float $blueGreen, bool $cast): void
    {
        $image = (new PhotoDecoder())->read($this->path('n3pp', $this->photo('n3pp', '2026-12-26 12:00:00', $dark, 1600, 1200)), 320, 320);
        self::assertInstanceOf(\GdImage::class, $image);
        self::assertSame([320, 240], [imagesx($image), imagesy($image)]);

        $m = PhotoMetrics::measure($image);
        self::assertEqualsWithDelta($redGreen, $m['red_green'], 0.02);
        self::assertEqualsWithDelta($blueGreen, $m['blue_green'], 0.02);
        self::assertSame($cast, PhotoMetrics::greenCast($m['red_green'], $m['blue_green']));
        self::assertEqualsWithDelta(10.0, $m['white_pct'], 0.6);
        self::assertEqualsWithDelta(10.0, $m['black_pct'], 0.6);
    }

    public function testThresholdsAreInclusiveForWhiteAndBlackAndStrictForTheCast(): void
    {
        $image = imagecreatetruecolor(4, 1);
        self::assertNotFalse($image);
        foreach ([245, 244, 16, 17] as $x => $grey) {
            imagesetpixel($image, $x, 0, (int) imagecolorallocate($image, $grey, $grey, $grey));
        }
        $m = PhotoMetrics::measure($image);
        self::assertSame(25.0, $m['white_pct']);
        self::assertSame(25.0, $m['black_pct']);
        self::assertSame(130.5, $m['luma']);
        self::assertSame(1.0, $m['red_green']);

        self::assertFalse(PhotoMetrics::greenCast(0.90, 0.30));
        self::assertFalse(PhotoMetrics::greenCast(0.50, 0.60));
        self::assertTrue(PhotoMetrics::greenCast(0.899, 0.599));
        self::assertNull(PhotoMetrics::greenCast(null, 0.3));
    }

    public function testNoDarkPixelMeansNoRatio(): void
    {
        $image = imagecreatetruecolor(20, 20);
        self::assertNotFalse($image);
        imagefill($image, 0, 0, (int) imagecolorallocate($image, 200, 210, 190));
        $m = PhotoMetrics::measure($image);
        self::assertNull($m['red_green']);
        self::assertNull($m['blue_green']);
    }

    public function testDecoderExplainsWhatItRefuses(): void
    {
        $decoder = new PhotoDecoder();
        $path = $this->path('n3pp', $this->photo('n3pp', '2026-12-26 12:00:00'));
        $jpeg = (string) file_get_contents($path);

        file_put_contents($path, substr($jpeg, 0, intdiv(strlen($jpeg), 2)));
        self::assertStringContainsString('tronqué', (string) $decoder->read($path, 320, 320));
        file_put_contents($path, $jpeg . str_repeat("\0", 512));
        self::assertInstanceOf(\GdImage::class, $decoder->read($path, 320, 320), 'des octets de remplissage après la fin sont sans effet');
        file_put_contents($path, 'pas une image');
        self::assertSame('fichier illisible', $decoder->read($path, 320, 320));
        file_put_contents($path, '');
        clearstatcache();
        self::assertSame('fichier vide ou introuvable', $decoder->read($path, 320, 320));
        // En-tête annonçant 20000 × 20000 px : refusé avant tout décodage.
        $sof = (int) strpos($jpeg, "\xFF\xC0");
        file_put_contents($path, substr_replace($jpeg, pack('nn', 20000, 20000), $sof + 5, 4));
        clearstatcache();
        self::assertSame('image trop grande', $decoder->read($path, 320, 320));
    }
}
