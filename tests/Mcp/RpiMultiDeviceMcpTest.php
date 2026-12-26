<?php

declare(strict_types=1);

namespace Tests\Mcp;

use App\Mcp\Health\CertificateProbe;
use App\Mcp\Health\CronStatusReader;
use App\Mcp\Health\DiskQuotaProbe;
use App\Mcp\Health\HealthReportBuilder;
use App\Mcp\Health\LogLocator;
use App\Mcp\McpContext;
use App\Mcp\McpServer;
use App\Mcp\Support\ActiveAlertsReader;
use App\Mcp\Support\ReadOnlyTransaction;
use App\Mcp\Support\RpiDevices;
use App\Mcp\ToolRegistry;
use App\Mcp\Tools\LatestTool;
use App\Mcp\Tools\OverviewTool;
use App\Mcp\Tools\SensorHealthTool;
use App\Mcp\Tools\SeriesTool;
use App\Repository\IotDeviceRepository;
use App\Repository\McpHealthRepository;
use App\Repository\McpOAuthRepository;
use App\Repository\McpReadRepository;
use App\Repository\OutputMonitorRepository;
use App\Service\LogService;
use App\Service\OfflineThresholdResolver;
use PDO;
use PHPUnit\Framework\TestCase;
use Tests\Support\McpSqliteFixture;
use Tests\Support\RpiSqliteSchema;

/**
 * Connecteur MCP et famille `rpi` multi-appareils (6.67.0) : iot_latest, iot_series,
 * iot_sensor_health, iot_overview et le rapport de santé présentent chaque Raspberry
 * séparément ; « device » limite la lecture à un seul Pi ; santé sur l'heure de réception.
 */
final class RpiMultiDeviceMcpTest extends TestCase
{
    private PDO $pdo;
    private string $tmp;

    protected function setUp(): void
    {
        \App\Config\Env::load();
        $this->pdo = McpSqliteFixture::pdo();
        McpSqliteFixture::seedFfp3($this->pdo);
        McpSqliteFixture::seedAllOutputs($this->pdo);
        RpiSqliteSchema::create($this->pdo);
        $this->tmp = sys_get_temp_dir() . '/mcp-rpi-' . bin2hex(random_bytes(4));
        mkdir($this->tmp . '/var/cache', 0777, true);
        mkdir($this->tmp . '/lock', 0777, true);

        // raspN3-f873 : 6 mesures récentes (dont 3 rejouées : mesurées il y a 3 h, reçues il y a 30 s).
        foreach ([300, 240, 180] as $ago) {
            $this->row('raspN3-f873', $ago, $ago, 21.0);
        }
        foreach ([10800, 10740, 10680] as $measuredAgo) {
            $this->row('raspN3-f873', $measuredAgo, 30, 20.0);
        }
        // salle-12 : muet depuis 2 h (hors ligne).
        foreach ([7500, 7440, 7380] as $ago) {
            $this->row('salle-12', $ago, $ago, 17.5);
        }
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->tmp));
        \App\Config\TableConfig::resetRequestEnvironment();
    }

    private function row(string $device, int $measuredAgo, int $receivedAgo, float $temp): void
    {
        $stmt = $this->pdo->prepare('INSERT INTO rpiData (sensor, version, device, TempAir, Humidite, reading_time, received_at) VALUES (?, ?, ?, ?, ?, ?, ?)');
        $stmt->execute(['rpi', '1.1.0', $device, $temp, 45.0, date('Y-m-d H:i:s', time() - $measuredAgo), date('Y-m-d H:i:s', time() - $receivedAgo)]);
    }

    private function rpiDevices(McpReadRepository $read): RpiDevices
    {
        $catalog = $this->createMock(IotDeviceRepository::class);
        $catalog->method('findAll')->willReturn([
            ['device_id' => 'n3-rpi-f873', 'family' => 'rpi', 'board' => 'raspN3-f873', 'label' => 'Salle n³', 'env' => 'prod', 'notes' => 'Labo', 'active' => 1],
        ]);

        return new RpiDevices($read, $catalog);
    }

    private function server(): McpServer
    {
        $config = McpSqliteFixture::config(['MCP_ALLOWED_ENVS' => 'prod,rpi_test']);
        $read = new McpReadRepository($this->pdo);
        $devices = $this->rpiDevices($read);
        $alerts = new ActiveAlertsReader($this->tmp . '/var/cache', $this->tmp . '/flag');
        $tools = [
            new OverviewTool($config, $read, new OfflineThresholdResolver(new OutputMonitorRepository($this->pdo)), $alerts, null, $devices),
            new LatestTool($config, $read, $devices),
            new SeriesTool($config, $read, $devices),
            new SensorHealthTool($config, $read, $devices),
        ];

        return new McpServer(new ToolRegistry($tools, $config), new ReadOnlyTransaction($this->pdo), $this->createMock(LogService::class), $config);
    }

    /**
     * @param array<string, mixed> $arguments
     * @return array{isError: bool, data: array<string, mixed>, text: string}
     */
    private function call(string $tool, array $arguments): array
    {
        $response = $this->server()->handle([
            'jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call',
            'params' => ['name' => $tool, 'arguments' => $arguments],
        ], new McpContext(1, 'reader', 'reader', ['iot.read'], 'client-test'));
        $text = (string) $response['result']['content'][0]['text'];

        return ['isError' => (bool) $response['result']['isError'], 'data' => (array) json_decode($text, true), 'text' => $text];
    }

    public function testLatestPresentsEachRaspberrySeparately(): void
    {
        $result = $this->call('iot_latest', ['family' => 'rpi']);

        self::assertFalse($result['isError'], $result['text']);
        self::assertSame(2, $result['data']['devices_count']);
        $byDevice = array_column($result['data']['per_device'], null, 'device');
        self::assertSame(21.0, $byDevice['raspN3-f873']['values']['TempAir']['value'], 'dernière MESURE du Pi (pas une rejouée plus ancienne)');
        self::assertSame('Salle n³', $byDevice['raspN3-f873']['device_label']);
        self::assertSame('Labo', $byDevice['raspN3-f873']['device_location']);
        self::assertSame(17.5, $byDevice['salle-12']['values']['TempAir']['value']);
        self::assertFalse($byDevice['salle-12']['device_declared']);
    }

    public function testDeviceArgumentReadsOneRaspberry(): void
    {
        $result = $this->call('iot_latest', ['family' => 'rpi', 'device' => 'salle-12']);

        self::assertFalse($result['isError'], $result['text']);
        self::assertSame('salle-12', $result['data']['device']);
        self::assertSame(17.5, $result['data']['values']['TempAir']['value']);
        self::assertArrayNotHasKey('per_device', $result['data']);
    }

    public function testDeviceArgumentIgnoresLetterCase(): void
    {
        $result = $this->call('iot_latest', ['family' => 'rpi', 'device' => 'RASPN3-F873']);

        self::assertFalse($result['isError']);
        self::assertSame('raspN3-f873', $result['data']['device'], "graphie de l'annuaire");
    }

    public function testInvalidDeviceArgumentIsRefused(): void
    {
        self::assertTrue($this->call('iot_latest', ['family' => 'rpi', 'device' => 'a b'])['isError']);
    }

    public function testSeriesAndSensorHealthArePerDevice(): void
    {
        $series = $this->call('iot_series', ['family' => 'rpi', 'fields' => ['TempAir'], 'from' => '-6h', 'interval' => '1h']);
        self::assertFalse($series['isError'], $series['text']);
        $byDevice = array_column($series['data']['per_device'], null, 'device');
        self::assertSame(6, array_sum(array_column($byDevice['raspN3-f873']['points'], 'n')));
        self::assertSame(3, array_sum(array_column($byDevice['salle-12']['points'], 'n')));

        $one = $this->call('iot_sensor_health', ['family' => 'rpi', 'device' => 'raspN3-f873', 'fields' => ['TempAir']]);
        self::assertFalse($one['isError'], $one['text']);
        self::assertSame('raspN3-f873', $one['data']['device']);
        self::assertSame(6, $one['data']['readings']);
    }

    public function testOverviewHasOneModulePerRaspberryWithReceptionBasedStatus(): void
    {
        $result = $this->call('iot_overview', []);
        self::assertFalse($result['isError'], $result['text']);

        $rpi = array_values(array_filter($result['data']['modules'], static fn (array $m): bool => $m['family'] === 'rpi'));
        self::assertCount(2, $rpi);
        $byDevice = array_column($rpi, null, 'device');
        self::assertTrue($byDevice['raspN3-f873']['online']);
        self::assertSame('en_ligne', $byDevice['raspN3-f873']['status']);
        self::assertLessThanOrEqual(60, $byDevice['raspN3-f873']['last_received_age_seconds']);
        self::assertFalse($byDevice['salle-12']['online'], 'muet depuis 2 h');
        self::assertSame('hors_ligne', $byDevice['salle-12']['status']);
    }

    public function testHealthReportListsEachRaspberry(): void
    {
        $read = new McpReadRepository($this->pdo);
        $logs = new LogLocator($this->tmp, ['LOG_FILE_PATH' => 'cronlog.txt'], '');
        $tls = $this->createMock(CertificateProbe::class); // TLS non contrôlé : build(false)
        $builder = new HealthReportBuilder(
            McpSqliteFixture::config(),
            $this->pdo,
            $read,
            new McpHealthRepository($this->pdo),
            new McpOAuthRepository($this->pdo),
            new OfflineThresholdResolver(new OutputMonitorRepository($this->pdo)),
            new CronStatusReader($this->tmp, $logs, 3600, 600, 86400, $this->tmp . '/var/cache', $this->tmp . '/lock'),
            $tls,
            $this->tmp,
            static fn (string $path): array => ['free' => 50.0 * 1073741824, 'total' => 100.0 * 1073741824],
            null,
            null,
            new DiskQuotaProbe(static fn (string $command): ?array => null, []),
            $logs,
            $this->rpiDevices($read),
        );

        $devices = array_column($builder->build(false)['report']['devices'], null, 'id');

        self::assertArrayHasKey('rpi:prod:raspN3-f873', $devices);
        self::assertArrayHasKey('rpi:prod:salle-12', $devices);
        self::assertArrayNotHasKey('rpi:prod', $devices);
        self::assertTrue($devices['rpi:prod:raspN3-f873']['online']);
        self::assertFalse($devices['rpi:prod:salle-12']['online']);
        self::assertTrue($devices['rpi:prod:salle-12']['active'], 'hors ligne mais actif (< 30 j)');
        self::assertStringContainsString('Salle n³', (string) $devices['rpi:prod:raspN3-f873']['label']);
    }
}
