<?php

declare(strict_types=1);

namespace Tests\Service;

use App\Service\GalleryCameraDiag;
use PHPUnit\Framework\TestCase;

final class GalleryCameraDiagTest extends TestCase
{
    public function testOldFirmwareSendsNoDiag(): void
    {
        $this->assertNull(GalleryCameraDiag::encodeFromPost(['version' => '2.82', 'board' => '6', 'sensor' => 'msp1']));
    }

    public function testEncodesAndDescribes(): void
    {
        $encoded = GalleryCameraDiag::encodeFromPost([
            'sd' => '0', 'lost' => '3', 'camfail' => '0', 'rssi' => '-67', 'reset' => 'deepsleep', 'ae' => '-1', 'wb' => '0',
        ]);
        $this->assertSame('sd=0;lost=3;fail=0;rssi=-67;ae=-1;wb=0;rst=deepsleep', $encoded);

        $rows = array_column(GalleryCameraDiag::describe($encoded), null, 'label');
        $this->assertSame('absente ou illisible', $rows['Carte SD']['value']);
        $this->assertTrue($rows['Carte SD']['warn']);
        $this->assertSame('automatique', $rows['Balance des blancs appliquée']['value']);
        $this->assertFalse($rows['Dernier démarrage']['warn']);
    }

    public function testSdCardThatDoesNotRecordIsReported(): void
    {
        $encoded = GalleryCameraDiag::encodeFromPost(['sd' => '2', 'lost' => '4']);
        $this->assertSame('sd=2;lost=4', $encoded);

        $rows = array_column(GalleryCameraDiag::describe($encoded), null, 'label');
        $this->assertStringContainsString("n'enregistre pas", $rows['Carte SD']['value']);
        $this->assertTrue($rows['Carte SD']['warn']);
        $this->assertFalse(GalleryCameraDiag::describe('sd=1')[0]['warn']);
    }

    public function testWorstCaseFitsColumnAndIsClamped(): void
    {
        $encoded = GalleryCameraDiag::encodeFromPost([
            'sd' => '-1', 'lost' => '4294967295', 'camfail' => '65535', 'rssi' => '-127', 'reset' => 'deepsleep', 'ae' => '-2', 'wb' => '4',
        ]);
        $this->assertSame('sd=-1;lost=99999;fail=65535;rssi=-127;ae=-2;wb=4;rst=deepsleep', $encoded);
        $this->assertLessThanOrEqual(GalleryCameraDiag::MAX_LENGTH, strlen($encoded));
    }

    public function testInvalidFieldsAreDropped(): void
    {
        $this->assertSame('rssi=-60', GalleryCameraDiag::encodeFromPost([
            'sd' => 'x', 'lost' => ['1'], 'rssi' => '-60', 'reset' => '<script>',
        ]));
        $this->assertSame([], GalleryCameraDiag::describe(''));
    }
}
