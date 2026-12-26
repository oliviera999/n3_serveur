<?php

declare(strict_types=1);

namespace Tests\Repository;

use App\Config\TableConfig;
use App\Domain\RpiSensorData;
use App\Mcp\Sql\MigrationCatalog;
use App\Mcp\Sql\MigrationFile;
use App\Mcp\Sql\MigrationRunner;
use App\Mcp\Sql\SchemaReader;
use App\Repository\IotDeviceRepository;
use App\Repository\RpiSensorRepository;
use App\Service\Rpi\RpiDeviceDirectory;
use PDO;
use PHPUnit\Framework\TestCase;
use Tests\Support\RpiSqliteSchema;

/**
 * Famille `rpi` multi-appareils (6.67.0) : migration additive et idempotente, portée appareil
 * du repository (lectures, santé sur l'heure de réception), rétrocompatibilité sans migration
 * et annuaire des Raspberry (déclarés + observés, appareil par défaut).
 */
final class RpiMultiDeviceTest extends TestCase
{
    private PDO $pdo;

    protected function setUp(): void
    {
        parent::setUp();
        if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
            $this->markTestSkipped('PDO sqlite driver not available');
        }
        $this->pdo = new PDO('sqlite::memory:');
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        TableConfig::setEnvironment('rpi_test');
    }

    protected function tearDown(): void
    {
        TableConfig::resetRequestEnvironment();
        parent::tearDown();
    }

    private function row(?string $device, string $readingTime, ?string $receivedAt, float $temp): void
    {
        $stmt = $this->pdo->prepare('INSERT INTO rpiDataTest (sensor, version, device, TempAir, reading_time, received_at) VALUES (?, ?, ?, ?, ?, ?)');
        $stmt->execute(['rpi', '1.1.0', $device, $temp, $readingTime, $receivedAt]);
    }

    private static function ago(int $seconds): string
    {
        return date('Y-m-d H:i:s', time() - $seconds);
    }

    // ── Migration ────────────────────────────────────────────────────────────────────────────

    public function testMigrationIsAdditiveAndSortedAfterTableCreation(): void
    {
        $dir = dirname(__DIR__, 2) . '/migrations';
        $statements = MigrationFile::parse((string) file_get_contents($dir . '/2026_12_rpi_tables_devices.sql'));

        self::assertTrue(MigrationFile::isAdditiveOnly($statements), 'additive → appliquée seule par le CRON / iot_migrate');
        self::assertSame(['rpiData', 'rpiDataTest'], array_column($statements, 'table'));
        foreach ($statements as $statement) {
            self::assertSame(['device', 'received_at'], $statement['columns']);
            self::assertSame(['idx_rpiData_device_time', 'idx_rpiData_device_received'], $statement['indexes']);
        }

        $files = array_map('basename', (array) glob($dir . '/2026_12_rpi*.sql'));
        sort($files, SORT_STRING);
        self::assertSame(['2026_12_rpi_tables.sql', '2026_12_rpi_tables_devices.sql'], $files, 'création des tables AVANT l\'ajout des colonnes');
    }

    public function testMigrationIsPendingThenSkippedOnceApplied(): void
    {
        RpiSqliteSchema::create($this->pdo, false);
        $dir = sys_get_temp_dir() . '/rpi-migr-' . bin2hex(random_bytes(4));
        mkdir($dir);
        copy(dirname(__DIR__, 2) . '/migrations/2026_12_rpi_tables_devices.sql', $dir . '/2026_12_rpi_tables_devices.sql');
        try {
            $schema = new SchemaReader($this->pdo);
            $catalog = new MigrationCatalog($dir, $schema);
            $runner = new MigrationRunner($this->pdo, $schema, $catalog);

            $inspected = $catalog->inspect('2026_12_rpi_tables_devices.sql');
            self::assertSame(MigrationCatalog::ST_PENDING, $inspected['status']);
            self::assertNull(MigrationRunner::blocker($inspected));
            self::assertSame(['2026_12_rpi_tables_devices.sql'], $runner->pendingFiles());

            // Appliquée (à la main ou par une passe précédente) sur rpiData : l'instruction de
            // cette table n'est plus rejouée — idempotence par instruction.
            $this->pdo->exec('ALTER TABLE rpiData ADD COLUMN device TEXT NULL');
            $this->pdo->exec('ALTER TABLE rpiData ADD COLUMN received_at TEXT NULL');
            $this->pdo->exec('CREATE INDEX idx_rpiData_device_time ON rpiData (device, reading_time)');
            $this->pdo->exec('CREATE INDEX idx_rpiData_device_received ON rpiData (device, received_at)');
            $schema->forget();

            $statements = $catalog->inspect('2026_12_rpi_tables_devices.sql')['statements'];
            self::assertSame(MigrationCatalog::ST_APPLIED, $statements[0]['status']);
            self::assertSame(MigrationCatalog::ST_PENDING, $statements[1]['status']);
            self::assertCount(1, MigrationRunner::runnable($catalog->inspect('2026_12_rpi_tables_devices.sql')));
        } finally {
            exec('rm -rf ' . escapeshellarg($dir));
        }
    }

    // ── Repository ───────────────────────────────────────────────────────────────────────────

    public function testInsertStoresDeviceMeasurementAndReceptionTimes(): void
    {
        RpiSqliteSchema::create($this->pdo);
        $repo = new RpiSensorRepository($this->pdo);
        $measured = self::ago(7200);

        $repo->insert(new RpiSensorData('rpi', '1.1.0', tempAir: 20.0, device: 'raspN3-f873', readingTime: $measured));

        $row = $this->pdo->query('SELECT device, reading_time, received_at FROM rpiDataTest')->fetch(PDO::FETCH_ASSOC);
        self::assertIsArray($row);
        self::assertSame('raspN3-f873', $row['device']);
        self::assertSame($measured, $row['reading_time']);
        self::assertGreaterThanOrEqual(time() - 5, (int) strtotime((string) $row['received_at']));
    }

    public function testDeviceScopeLimitsEveryRead(): void
    {
        RpiSqliteSchema::create($this->pdo);
        $this->row(null, self::ago(900), null, 10.0);           // ligne d'avant la migration (client 1.0.0)
        $this->row('raspN3-f873', self::ago(120), self::ago(120), 21.0);
        $this->row('raspN3-f873', self::ago(60), self::ago(60), 22.0);
        $this->row('salle-12', self::ago(30), self::ago(30), 18.0);

        $repo = new RpiSensorRepository($this->pdo);
        $a = $repo->forDevice('raspN3-f873');
        $principal = $repo->forDevice(RpiDeviceDirectory::PRINCIPAL);
        $unknown = $repo->forDevice('inconnu');

        self::assertNull($repo->getDeviceKey(), 'forDevice() renvoie une copie : l\'original reste sans portée');
        self::assertSame(4, $repo->countReadingsBetween(self::ago(3600), self::ago(0)), 'sans portée : toute la table');
        self::assertEqualsWithDelta(18.0, (float) $repo->getLatest()['TempAir'], 1e-9);

        self::assertEqualsWithDelta(22.0, (float) $a->getLatest()['TempAir'], 1e-9);
        self::assertCount(2, $a->fetchBetween(self::ago(3600), self::ago(0)));
        self::assertSame(2, $a->countReadingsBetween(self::ago(3600), self::ago(0)));
        self::assertSame(self::ago(120), $a->getFirstReadingDate());
        self::assertSame(['value' => 22.0, 'reading_time' => self::ago(60)], $a->getLastNonNull('TempAir', self::ago(3600)));

        self::assertEqualsWithDelta(10.0, (float) $principal->getLatest()['TempAir'], 1e-9, 'principal = device NULL');
        self::assertSame(self::ago(900), $principal->getLastReceivedDate(), 'received_at NULL → repli sur reading_time');
        self::assertSame(1, $principal->countReceivedBetween(self::ago(3600), self::ago(0)));

        self::assertNull($unknown->getLatest());
        self::assertSame(0, $unknown->countReadingsToday());
        self::assertSame('N/A', $unknown->getFirmwareVersion());
    }

    public function testHealthCountsReceptionNotMeasurementTime(): void
    {
        RpiSqliteSchema::create($this->pdo);
        // File locale vidée maintenant : 3 mesures prises il y a 3 h, reçues il y a 10 s.
        foreach ([10800, 10740, 10680] as $measuredAgo) {
            $this->row('raspN3-f873', self::ago($measuredAgo), self::ago(10), 20.0);
        }
        $a = (new RpiSensorRepository($this->pdo))->forDevice('raspN3-f873');

        self::assertSame(self::ago(10), $a->getLastReceivedDate());
        self::assertSame(self::ago(10680), $a->getLastReadingDate());
        self::assertSame(3, $a->countReceivedBetween(self::ago(60), self::ago(0)));
        self::assertSame(0, $a->countReadingsBetween(self::ago(60), self::ago(0)), 'mesures datées de leur heure réelle');
    }

    public function testObservedDevices(): void
    {
        RpiSqliteSchema::create($this->pdo);
        $this->row(null, self::ago(900), null, 10.0);
        $this->row('raspN3-f873', self::ago(60), self::ago(50), 22.0);

        $observed = (new RpiSensorRepository($this->pdo))->observedDevices();
        usort($observed, static fn (array $x, array $y): int => strcmp((string) $x['device'], (string) $y['device']));

        self::assertSame([
            ['device' => null, 'last_reading' => self::ago(900), 'last_received' => self::ago(900), 'readings_24h' => 0],
            ['device' => 'raspN3-f873', 'last_reading' => self::ago(60), 'last_received' => self::ago(50), 'readings_24h' => 1],
        ], $observed);
    }

    public function testWithoutMigrationEverythingBelongsToThePrincipalDevice(): void
    {
        RpiSqliteSchema::create($this->pdo, false);
        $repo = new RpiSensorRepository($this->pdo);
        $repo->insert(new RpiSensorData('rpi', '1.0.0', tempAir: 19.0, device: 'raspN3-f873'));

        self::assertFalse($repo->hasDeviceColumns());
        self::assertEqualsWithDelta(19.0, (float) $repo->forDevice(RpiDeviceDirectory::PRINCIPAL)->getLatest()['TempAir'], 1e-9);
        self::assertNull($repo->forDevice('raspN3-f873')->getLatest(), 'pas de colonne device : aucun appareil nommé');
        self::assertNotNull($repo->forDevice(RpiDeviceDirectory::PRINCIPAL)->getLastReceivedDate());
        self::assertCount(1, $repo->observedDevices());
        self::assertNull($repo->observedDevices()[0]['device']);
    }

    // ── Annuaire ─────────────────────────────────────────────────────────────────────────────

    public function testValidation(): void
    {
        self::assertTrue(RpiDeviceDirectory::isValidDevice('raspN3-f873'));
        self::assertTrue(RpiDeviceDirectory::isValidDevice(str_repeat('a', 30)));
        self::assertFalse(RpiDeviceDirectory::isValidDevice(str_repeat('a', 31)));
        self::assertFalse(RpiDeviceDirectory::isValidDevice(''));
        self::assertFalse(RpiDeviceDirectory::isValidDevice('_principal'));
        self::assertTrue(RpiDeviceDirectory::isValidKey('_principal'));
        self::assertFalse(RpiDeviceDirectory::isValidKey('a b'));
        self::assertSame('n3-rpi-raspn3-f873', RpiDeviceDirectory::suggestedDeviceId('raspN3-f873'));
        self::assertSame('n3-rpi-principal', RpiDeviceDirectory::suggestedDeviceId(RpiDeviceDirectory::PRINCIPAL));
    }

    public function testMergeDeclaredAndObservedDevices(): void
    {
        $declared = [
            ['device_id' => 'n3-rpi-salle12', 'family' => 'rpi', 'board' => 'salle-12', 'label' => 'Salle 12', 'env' => 'prod', 'notes' => 'Bât. B', 'active' => 1],
            ['device_id' => 'n3-rpi-f873', 'family' => 'rpi', 'board' => 'raspN3-f873', 'label' => 'Salle n³ (test)', 'env' => 'rpi_test', 'notes' => null, 'active' => 1],
            ['device_id' => 'n3-rpi-f873-prod', 'family' => 'rpi', 'board' => 'raspN3-f873', 'label' => 'Salle n³', 'env' => 'prod', 'notes' => null, 'active' => 1],
            ['device_id' => 'n3-msp-01', 'family' => 'msp1', 'board' => '2', 'label' => 'Potager', 'env' => 'prod', 'active' => 1],
            ['device_id' => 'n3-rpi-off', 'family' => 'rpi', 'board' => 'eteint', 'label' => 'Ancien', 'env' => 'prod', 'active' => 0],
        ];
        $observed = [
            ['device' => 'raspN3-f873', 'last_reading' => '2026-12-08 10:00:00', 'last_received' => '2026-12-08 10:00:00', 'readings_24h' => 50],
            ['device' => 'garage-7', 'last_reading' => '2026-12-08 09:00:00', 'last_received' => '2026-12-08 09:00:00', 'readings_24h' => 3],
            ['device' => null, 'last_reading' => '2026-12-07 09:00:00', 'last_received' => '2026-12-07 09:00:00', 'readings_24h' => 9],
        ];

        $entries = RpiDeviceDirectory::merge($declared, $observed, 'rpi_test');

        self::assertSame(['salle-12', 'raspN3-f873', 'garage-7', RpiDeviceDirectory::PRINCIPAL], array_column($entries, 'key'));
        self::assertSame('Salle n³ (test)', $entries[1]['label'], 'déclaration de l\'environnement courant prioritaire');
        self::assertSame('Bât. B', $entries[0]['location']);
        self::assertNull($entries[0]['last_reading'], 'déclaré mais encore muet');
        self::assertTrue($entries[1]['declared']);
        self::assertFalse($entries[2]['declared']);
        self::assertSame('garage-7 (appareil non déclaré)', $entries[2]['label']);
        self::assertSame(RpiDeviceDirectory::PRINCIPAL_LABEL, $entries[3]['label']);
        self::assertNull($entries[3]['device']);

        self::assertSame('raspN3-f873', RpiDeviceDirectory::defaultKeyOf($entries), 'premier déclaré qui a des mesures');
        self::assertSame('raspN3-f873', RpiDeviceDirectory::defaultKeyOf(RpiDeviceDirectory::merge([], $observed, 'prod')), 'sinon le plus récemment reçu (10:00 > 09:00)');
        self::assertSame(RpiDeviceDirectory::PRINCIPAL, RpiDeviceDirectory::defaultKeyOf([]));
    }

    public function testMergeFoldsDeviceCaseOntoTheDeclaredBoard(): void
    {
        $declared = [
            ['device_id' => 'n3-rpi-raspn3-6d1d', 'family' => 'rpi', 'board' => 'raspn3-6d1d', 'label' => 'Raspberry établi', 'env' => 'prod', 'notes' => 'Établi', 'active' => 1],
        ];
        $observed = [
            ['device' => 'raspN3-6d1d', 'last_reading' => '2026-12-09 12:05:06', 'last_received' => '2026-12-09 12:05:06', 'readings_24h' => 141],
            ['device' => 'RASPN3-6d1d', 'last_reading' => '2026-12-09 11:00:00', 'last_received' => '2026-12-09 11:00:00', 'readings_24h' => 10],
        ];

        $entries = RpiDeviceDirectory::merge($declared, $observed, 'prod');

        self::assertCount(1, $entries);
        self::assertSame('raspn3-6d1d', $entries[0]['key'], 'graphie du Board déclaré');
        self::assertTrue($entries[0]['declared']);
        self::assertSame('Raspberry établi', $entries[0]['label']);
        self::assertSame('2026-12-09 12:05:06', $entries[0]['last_reading']);
        self::assertSame('2026-12-09 12:05:06', $entries[0]['last_received']);
        self::assertSame(151, $entries[0]['readings_24h']);
    }

    public function testMergeFoldsUndeclaredCaseVariantsIntoOneDevice(): void
    {
        $entries = RpiDeviceDirectory::merge([], [
            ['device' => 'raspN3-f873', 'last_reading' => '2026-12-09 07:45:51', 'last_received' => '2026-12-09 07:45:59', 'readings_24h' => 100],
            ['device' => 'raspn3-f873', 'last_reading' => '2026-12-09 08:00:00', 'last_received' => '2026-12-09 08:00:00', 'readings_24h' => 4],
        ], 'prod');

        self::assertCount(1, $entries);
        self::assertSame('raspn3-f873', $entries[0]['key'], 'graphie de la réception la plus récente');
        self::assertFalse($entries[0]['declared']);
        self::assertSame('2026-12-09 08:00:00', $entries[0]['last_reading']);
        self::assertSame(104, $entries[0]['readings_24h']);
    }

    public function testMergeKeepsTheAdminOnlyRestrictionAcrossLetterCase(): void
    {
        $observed = [['device' => 'raspN3-aaaa', 'last_reading' => '2026-12-08 10:00:00', 'last_received' => '2026-12-08 10:00:00', 'readings_24h' => 5]];
        foreach ([1, 0] as $active) {
            $entries = RpiDeviceDirectory::merge([
                ['device_id' => 'n3-rpi-a', 'family' => 'rpi', 'board' => 'raspn3-aaaa', 'label' => 'Privé', 'env' => 'prod', 'active' => $active, 'admin_only' => 1],
            ], $observed, 'prod');

            self::assertCount(1, $entries);
            self::assertTrue($entries[0]['admin_only']);
            self::assertSame(5, $entries[0]['readings_24h']);
            self::assertSame([], RpiDeviceDirectory::visibleOf($entries, false));
        }
    }

    /** PHP convertit une clé de tableau « 1234 » en entier : l'identifiant doit rester une chaîne. */
    public function testMergeAcceptsAnAllDigitsDevice(): void
    {
        $entries = RpiDeviceDirectory::merge(
            [['device_id' => 'n3-rpi-1234', 'family' => 'rpi', 'board' => '1234', 'label' => 'Salle 12', 'env' => 'prod', 'active' => 1]],
            [['device' => '1234', 'last_reading' => '2026-12-08 10:00:00', 'last_received' => '2026-12-08 10:00:00', 'readings_24h' => 5]],
            'prod',
        );

        self::assertCount(1, $entries);
        self::assertSame('1234', $entries[0]['key']);
        self::assertSame(5, $entries[0]['readings_24h']);
    }

    public function testDirectoryReadsCatalogAndTable(): void
    {
        RpiSqliteSchema::create($this->pdo);
        $this->row('raspN3-f873', self::ago(60), self::ago(60), 22.0);
        $catalog = $this->createMock(IotDeviceRepository::class);
        $catalog->method('findAll')->willReturn([
            ['device_id' => 'n3-rpi-f873', 'family' => 'rpi', 'board' => 'raspN3-f873', 'label' => 'Salle n³', 'env' => 'prod', 'notes' => 'Salle n³', 'active' => 1],
        ]);

        $directory = new RpiDeviceDirectory(new RpiSensorRepository($this->pdo), $catalog);

        self::assertSame('raspN3-f873', $directory->defaultKey());
        self::assertSame('Salle n³', $directory->entry('raspN3-f873')['label']);
        self::assertSame('Salle n³', $directory->entry('RASPN3-F873')['label'], 'entry() ignore la casse');
        self::assertFalse($directory->entry('autre')['declared']);
        self::assertNull($directory->entry('autre')['last_reading']);
    }

    // ── Mesures reçues par appareil (6.69.0) ─────────────────────────────────────────────────

    public function testColumnsWithDataReflectsWhatEachDeviceSends(): void
    {
        RpiSqliteSchema::create($this->pdo);
        $stmt = $this->pdo->prepare('INSERT INTO rpiDataTest (sensor, version, device, TempAir, Humidite, Pression, Rssi, reading_time, received_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
        // Pi du lycée : pas d'humidité (BMP280), WiFi.
        $stmt->execute(['rpi', '1.1.0', 'raspN3-aaaa', 21.5, null, 1012.0, -60, self::ago(60), self::ago(60)]);
        // Pi en Ethernet : humidité, pas de RSSI.
        $stmt->execute(['rpi', '1.1.0', 'raspN3-bbbb', 20.0, 45.0, 1010.0, null, self::ago(60), self::ago(60)]);
        // Humidité très ancienne (hors fenêtre de 7 jours avant la dernière mesure) : ignorée.
        $stmt->execute(['rpi', '1.1.0', 'raspN3-aaaa', null, 50.0, null, null, self::ago(9 * 86400), self::ago(9 * 86400)]);

        $repo = new RpiSensorRepository($this->pdo);
        $columns = ['TempAir', 'Humidite', 'Pression', 'Rssi'];

        $this->assertSame(['TempAir', 'Pression', 'Rssi'], $repo->forDevice('raspN3-aaaa')->columnsWithData($columns));
        $this->assertSame(['TempAir', 'Humidite', 'Pression'], $repo->forDevice('raspN3-bbbb')->columnsWithData($columns));
    }

    public function testColumnsWithDataKeepsEverythingForASilentDevice(): void
    {
        RpiSqliteSchema::create($this->pdo);
        $repo = (new RpiSensorRepository($this->pdo))->forDevice('raspN3-cccc');

        $this->assertSame(['TempAir', 'Humidite'], $repo->columnsWithData(['TempAir', 'Humidite']), 'aucune mesure : ne rien masquer');
        $this->assertSame([], $repo->columnsWithData(['PasUneColonne']), 'colonne inconnue ignorée');
    }

    // ── Raspberry réservés aux administrateurs (6.69.0) ──────────────────────────────────────

    public function testAdminOnlyMigrationIsAdditive(): void
    {
        $statements = MigrationFile::parse((string) file_get_contents(dirname(__DIR__, 2) . '/migrations/2026_12_iot_devices_admin_only.sql'));

        self::assertTrue(MigrationFile::isAdditiveOnly($statements), 'additive → appliquée seule par le CRON / iot_migrate');
        self::assertSame(['iotDevices'], array_column($statements, 'table'));
        self::assertSame(['admin_only'], $statements[0]['columns']);
    }

    public function testAdminOnlyDevicesAreHiddenFromNonAdmins(): void
    {
        $declared = [
            ['device_id' => 'n3-rpi-a', 'family' => 'rpi', 'board' => 'raspN3-aaaa', 'label' => 'Maison', 'env' => 'prod', 'active' => 1, 'admin_only' => 1],
            ['device_id' => 'n3-rpi-b', 'family' => 'rpi', 'board' => 'raspN3-bbbb', 'label' => 'Établi', 'env' => 'prod', 'active' => 1],
        ];
        $observed = [
            ['device' => 'raspN3-aaaa', 'last_reading' => '2026-12-08 10:00:00', 'last_received' => '2026-12-08 10:00:00', 'readings_24h' => 50],
            ['device' => 'raspN3-bbbb', 'last_reading' => '2026-12-08 10:00:00', 'last_received' => '2026-12-08 10:00:00', 'readings_24h' => 50],
        ];
        $entries = RpiDeviceDirectory::merge($declared, $observed, 'prod');

        self::assertTrue($entries[0]['admin_only']);
        self::assertFalse($entries[1]['admin_only'], 'colonne absente (migration non appliquée) → public');

        self::assertSame(['raspN3-bbbb'], array_column(RpiDeviceDirectory::visibleOf($entries, false), 'key'));
        self::assertSame(['raspN3-aaaa', 'raspN3-bbbb'], array_column(RpiDeviceDirectory::visibleOf($entries, true), 'key'));
        self::assertSame('raspN3-bbbb', RpiDeviceDirectory::defaultKeyOf(RpiDeviceDirectory::visibleOf($entries, false)));
        self::assertSame('raspN3-aaaa', RpiDeviceDirectory::defaultKeyOf(RpiDeviceDirectory::visibleOf($entries, true)));

        $catalog = $this->createMock(IotDeviceRepository::class);
        $catalog->method('findAll')->willReturn($declared);
        RpiSqliteSchema::create($this->pdo);
        TableConfig::setEnvironment('prod');
        $directory = new RpiDeviceDirectory(new RpiSensorRepository($this->pdo), $catalog);

        self::assertFalse($directory->isAccessible('raspN3-aaaa', false));
        self::assertTrue($directory->isAccessible('raspN3-aaaa', true));
        self::assertTrue($directory->isAccessible('raspN3-bbbb', false));
        self::assertTrue($directory->isAccessible('inconnu-9', false), 'clé inconnue : comportement inchangé');
        self::assertSame(['raspN3-bbbb'], array_column($directory->visibleEntries(false), 'key'));
        self::assertSame('raspN3-bbbb', $directory->defaultKeyFor(false));
    }

    public function testOnlyRestrictedDeviceLeavesNonAdminsWithThePrincipalKey(): void
    {
        $entries = RpiDeviceDirectory::merge(
            [['device_id' => 'n3-rpi-a', 'family' => 'rpi', 'board' => 'raspN3-aaaa', 'label' => 'Maison', 'env' => 'prod', 'active' => 1, 'admin_only' => '1']],
            [['device' => 'raspN3-aaaa', 'last_reading' => '2026-12-08 10:00:00', 'last_received' => '2026-12-08 10:00:00', 'readings_24h' => 5]],
            'prod'
        );

        self::assertSame([], RpiDeviceDirectory::visibleOf($entries, false));
        self::assertSame(RpiDeviceDirectory::PRINCIPAL, RpiDeviceDirectory::defaultKeyOf([]));
    }

    public function testRestrictionIgnoresLetterCaseLikeMysql(): void
    {
        $catalog = $this->createMock(IotDeviceRepository::class);
        $catalog->method('findAll')->willReturn([
            ['device_id' => 'n3-rpi-a', 'family' => 'rpi', 'board' => 'raspN3-aaaa', 'label' => 'Privé', 'env' => 'prod', 'active' => 1, 'admin_only' => 1],
        ]);
        RpiSqliteSchema::create($this->pdo);
        TableConfig::setEnvironment('prod');
        $directory = new RpiDeviceDirectory(new RpiSensorRepository($this->pdo), $catalog);

        self::assertFalse($directory->isAccessible('RASPN3-AAAA', false), 'colonne device en collation insensible à la casse');
        self::assertFalse($directory->isAccessible('raspn3-aaaa', false));
        self::assertSame('raspN3-aaaa', $directory->canonicalKey('RASPN3-aaaa'));
        self::assertSame('inconnu-9', $directory->canonicalKey('inconnu-9'));
    }

    public function testRestrictedPrincipalIsNotServedByDefault(): void
    {
        $catalog = $this->createMock(IotDeviceRepository::class);
        $catalog->method('findAll')->willReturn([
            ['device_id' => 'n3-rpi-p', 'family' => 'rpi', 'board' => null, 'label' => 'Principal privé', 'env' => 'prod', 'active' => 1, 'admin_only' => 1],
        ]);
        RpiSqliteSchema::create($this->pdo);
        TableConfig::setEnvironment('prod');
        $directory = new RpiDeviceDirectory(new RpiSensorRepository($this->pdo), $catalog);

        self::assertSame(RpiDeviceDirectory::NONE, $directory->defaultKeyFor(false), 'aucun Pi visible : clé sans données');
        self::assertSame(RpiDeviceDirectory::PRINCIPAL, $directory->defaultKeyFor(true));
        self::assertFalse($directory->isAccessible(RpiDeviceDirectory::PRINCIPAL, false));
    }

    public function testDeactivatedRecordKeepsTheRestriction(): void
    {
        $entries = RpiDeviceDirectory::merge(
            [['device_id' => 'n3-rpi-a', 'family' => 'rpi', 'board' => 'raspN3-aaaa', 'label' => 'Privé', 'env' => 'prod', 'active' => 0, 'admin_only' => 1]],
            [['device' => 'raspN3-aaaa', 'last_reading' => '2026-12-08 10:00:00', 'last_received' => '2026-12-08 10:00:00', 'readings_24h' => 5]],
            'prod'
        );

        self::assertFalse($entries[0]['declared'], 'fiche désactivée : appareil observé');
        self::assertTrue($entries[0]['admin_only'], 'mais toujours réservé aux admins');
    }

    public function testCatalogFailureHidesEverythingFromNonAdmins(): void
    {
        $catalog = $this->createMock(IotDeviceRepository::class);
        $catalog->method('findAll')->willThrowException(new \PDOException('SQLSTATE[HY000]: General error: 2006 MySQL server has gone away'));
        RpiSqliteSchema::create($this->pdo);
        TableConfig::setEnvironment('prod');
        $this->pdo->exec("INSERT INTO rpiData (sensor, version, device, TempAir, reading_time, received_at) VALUES ('rpi', '1.1.0', 'raspN3-aaaa', 20, '" . self::ago(60) . "', '" . self::ago(60) . "')");
        $directory = new RpiDeviceDirectory(new RpiSensorRepository($this->pdo), $catalog);

        self::assertSame([], $directory->visibleEntries(false), 'réglages illisibles : rien de public (fail-closed)');
        self::assertFalse($directory->isAccessible('raspN3-aaaa', false));
        self::assertSame(RpiDeviceDirectory::NONE, $directory->defaultKeyFor(false));
        self::assertCount(1, $directory->visibleEntries(true));
    }
}
