<?php

declare(strict_types=1);

namespace Tests\Service\Realtime;

use App\Repository\RpiSensorRepository;
use App\Service\Realtime\RpiRealtimeDataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Fournisseur temps réel du Raspberry Pi + BME280 : format des lectures, santé
 * (en ligne < 300 s, uptime sur 1 440 lectures/jour, calculés sur l'heure de RÉCEPTION
 * depuis 6.67.0), portée par appareil et absence de sorties/alertes.
 */
final class RpiRealtimeDataProviderTest extends TestCase
{
    private const COLUMNS = ['TempAir', 'Humidite', 'Pression', 'Rssi'];

    private function repo(): RpiSensorRepository
    {
        $repo = $this->createMock(RpiSensorRepository::class);
        $repo->method('getSensorColumns')->willReturn(self::COLUMNS);

        return $repo;
    }

    public function testLatestReadingsWithoutDataReturnsEmptySensors(): void
    {
        $repo = $this->repo();
        $repo->method('getLatest')->willReturn(null);

        $latest = (new RpiRealtimeDataProvider($repo))->getLatestReadings();

        $this->assertNull($latest['reading_time']);
        $this->assertSame([], $latest['sensors']);
        $this->assertIsInt($latest['timestamp']);
    }

    public function testLatestReadingsExposeEverySensorColumn(): void
    {
        $repo = $this->repo();
        $repo->method('getLatest')->willReturn([
            'id' => 9,
            'sensor' => 'rpi',
            'TempAir' => '21.5',
            'Humidite' => '48.2',
            'Pression' => null,
            'Rssi' => '-61',
            'reading_time' => '2026-10-03 12:01:00',
        ]);

        $latest = (new RpiRealtimeDataProvider($repo))->getLatestReadings();

        $this->assertSame(strtotime('2026-10-03 12:01:00'), $latest['timestamp']);
        $this->assertSame('2026-10-03 12:01:00', $latest['reading_time']);
        $this->assertSame(
            ['TempAir' => '21.5', 'Humidite' => '48.2', 'Pression' => null, 'Rssi' => '-61'],
            $latest['sensors'],
            'seules les colonnes capteurs sont exposées (pas id/sensor)'
        );
    }

    public function testReadingsSinceKeepsChronologicalOrder(): void
    {
        $since = strtotime('2026-10-03 12:00:00');
        $repo = $this->repo();
        $repo->expects($this->once())
            ->method('fetchBetween')
            ->with('2026-10-03 12:00:00', $this->isType('string'))
            ->willReturn([
                ['reading_time' => '2026-10-03 12:00:00', 'TempAir' => '10'],
                ['reading_time' => '2026-10-03 12:01:00', 'TempAir' => '11'],
            ]);

        $readings = (new RpiRealtimeDataProvider($repo))->getReadingsSince($since);

        $this->assertCount(2, $readings);
        $this->assertSame($since, $readings[0]['timestamp']);
        $this->assertSame($since + 60, $readings[1]['timestamp']);
        $this->assertSame('11', $readings[1]['sensors']['TempAir']);
        $this->assertNull($readings[1]['sensors']['Humidite']);
    }

    public function testHealthWithoutDataIsOffline(): void
    {
        $repo = $this->repo();
        $repo->method('getLastReceivedDate')->willReturn(null);

        $health = (new RpiRealtimeDataProvider($repo))->getSystemHealth();

        $this->assertFalse($health['online']);
        $this->assertSame(0.0, $health['uptime_percentage']);
        $this->assertSame(0, $health['readings_today']);
        $this->assertNull($health['module_uptime_seconds']);
    }

    public function testHealthOnlineWhenLastReadingIsRecentAndUptimeOverOneDay(): void
    {
        $repo = $this->repo();
        $repo->method('getLastReceivedDate')->willReturn(date('Y-m-d H:i:s', time() - 120));
        $repo->method('getFirstReadingDate')->willReturn(date('Y-m-d H:i:s', time() - 3600));
        $repo->method('countReadingsToday')->willReturn(60);
        // 720 lectures reçues sur 1440 attendues (86400 s / 60 s) → 50 %.
        $repo->expects($this->once())
            ->method('countReceivedBetween')
            ->willReturnCallback(function (string $start, string $end): int {
                $span = strtotime($end) - strtotime($start);
                $this->assertEqualsWithDelta(86400, $span, 2, 'fenêtre d\'uptime = 1 jour');

                return 720;
            });

        $health = (new RpiRealtimeDataProvider($repo))->getSystemHealth();

        $this->assertTrue($health['online']);
        $this->assertGreaterThanOrEqual(120, $health['last_reading_ago_seconds']);
        $this->assertEqualsWithDelta(50.0, $health['uptime_percentage'], 1e-9);
        $this->assertSame(60, $health['readings_today']);
        $this->assertNull($health['device_ip']);
        $this->assertGreaterThanOrEqual(3600, $health['module_uptime_seconds']);
    }

    public function testHealthOfflineAfterFiveMinutesAndUptimeCapped(): void
    {
        $repo = $this->repo();
        $repo->method('getLastReceivedDate')->willReturn(date('Y-m-d H:i:s', time() - 301));
        $repo->method('getFirstReadingDate')->willReturn(date('Y-m-d H:i:s', time() - 86400 * 3));
        $repo->method('countReadingsToday')->willReturn(1);
        $repo->method('countReceivedBetween')->willReturn(2000);

        $health = (new RpiRealtimeDataProvider($repo))->getSystemHealth();

        $this->assertFalse($health['online']);
        $this->assertSame(100.0, $health['uptime_percentage']);
    }

    public function testHealthIgnoresMeasurementTimeOfReplayedReadings(): void
    {
        // Mesure rejouée : heure de mesure récente, mais dernière RÉCEPTION il y a 10 min → hors ligne.
        $repo = $this->repo();
        $repo->method('getLastReadingDate')->willReturn(date('Y-m-d H:i:s', time() - 30));
        $repo->method('getLastReceivedDate')->willReturn(date('Y-m-d H:i:s', time() - 600));

        $health = (new RpiRealtimeDataProvider($repo))->getSystemHealth();

        $this->assertFalse($health['online']);
        $this->assertGreaterThanOrEqual(600, $health['last_reading_ago_seconds']);
    }

    public function testForDeviceScopesTheRepository(): void
    {
        $scoped = $this->repo();
        $scoped->method('getDeviceKey')->willReturn('raspN3-f873');
        $repo = $this->repo();
        $repo->expects($this->once())->method('forDevice')->with('raspN3-f873')->willReturn($scoped);

        $provider = (new RpiRealtimeDataProvider($repo))->forDevice('raspN3-f873');

        $this->assertSame('raspN3-f873', $provider->getDeviceKey());
    }

    public function testMeasurementOnlyFamilyHasNoOutputsNorAlerts(): void
    {
        $provider = new RpiRealtimeDataProvider($this->repo());

        $this->assertSame([], $provider->getOutputsState());
        $this->assertSame([], $provider->getActiveAlerts());
    }
}
