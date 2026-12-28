<?php

declare(strict_types=1);

namespace Tests\Mcp\Camera;

use App\Config\TableConfig;
use App\Mcp\InsufficientScopeException;
use App\Mcp\Journal\SiteJournal;
use App\Mcp\McpContext;
use App\Mcp\McpServer;
use App\Mcp\Support\ActiveAlertsReader;
use App\Mcp\Support\CameraStatusReader;
use App\Mcp\Support\GalleryReader;
use App\Mcp\Support\ReadOnlyTransaction;
use App\Mcp\ToolRegistry;
use App\Mcp\Tools\CameraSettingsTool;
use App\Mcp\Tools\CameraStatusTool;
use App\Mcp\Tools\OverviewTool;
use App\Repository\BoardRepository;
use App\Repository\GalleryControlRepository;
use App\Repository\GallerySyncRepository;
use App\Repository\McpReadRepository;
use App\Repository\OutputMonitorRepository;
use App\Repository\SiteJournalRepository;
use App\Service\ControlAuditLogger;
use App\Service\LogService;
use App\Service\OfflineThresholdResolver;
use PDO;
use PHPUnit\Framework\TestCase;
use Tests\Support\McpSqliteFixture;

/**
 * Caméras de galerie dans le connecteur : iot_camera_status, iot_camera_settings et la ligne par caméra
 * de iot_overview, sur une vraie base SQLite et un vrai dossier de photos.
 */
final class CameraToolsTest extends TestCase
{
    private const TABLES = ['ffp3' => ['UploadPhoto1Outputs', 5], 'msp1' => ['UploadPhoto2Outputs', 6], 'n3pp' => ['UploadPhoto3Outputs', 7]];
    private const FLAG = ['MCP_CAMERA_CONTROL_ENABLED' => 'true'];
    private const MAIL = 'camera@example.test';

    private PDO $pdo;
    private string $root;
    /** @var array<string, string|null> */
    private array $galleryEnv = [];
    /** @var list<array<int, mixed>> */
    private array $audited = [];
    private string $timezone;
    private ?string $envTimezone;

    protected function setUp(): void
    {
        // Comme en production : PHP et la base à l'heure du serveur (APP_TIMEZONE).
        $this->timezone = date_default_timezone_get();
        $this->envTimezone = $_ENV['APP_TIMEZONE'] ?? null;
        $_ENV['APP_TIMEZONE'] = 'Europe/Paris';
        date_default_timezone_set('Europe/Paris');
        $this->pdo = McpSqliteFixture::pdo();
        $this->pdo->sqliteCreateFunction('NOW', static fn (): string => date('Y-m-d H:i:s'), 0);
        McpSqliteFixture::seedFfp3($this->pdo);
        McpSqliteFixture::seedAllOutputs($this->pdo);
        foreach (self::TABLES as [$table, $board]) {
            $this->pdo->exec("CREATE TABLE {$table} (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT, board TEXT NOT NULL, gpio INTEGER NOT NULL, state TEXT, requestTime TEXT, UNIQUE (board, gpio))");
            // Lignes historiques seulement : pas de GPIO 109 à 115 (créés à la première écriture).
            foreach ([100 => '2.85', 102 => self::MAIL, 103 => 'checked', 104 => '0', 105 => '600', 106 => '0'] as $gpio => $state) {
                $this->setGpio($table, $board, $gpio, (string) $state, 7200);
            }
        }
        $this->root = sys_get_temp_dir() . '/mcp-cam-' . bin2hex(random_bytes(4));
        mkdir($this->root . '/ota/cam', 0777, true);
        file_put_contents($this->root . '/ota/cam/metadata.json', '{"msp1":{"version":"2.85"},"n3pp":{"version":"2.86"},"ffp3":{"version":"2.85"}}');
        foreach (array_keys(self::TABLES) as $slug) {
            $key = 'GALLERY_' . strtoupper($slug) . '_DIR';
            $this->galleryEnv[$key] = $_ENV[$key] ?? null;
            unset($_ENV[$key]);
            mkdir($this->root . '/uploads/' . $slug, 0777, true);
        }
    }

    protected function tearDown(): void
    {
        TableConfig::resetRequestEnvironment();
        date_default_timezone_set($this->timezone);
        unset($_ENV['APP_TIMEZONE']);
        if ($this->envTimezone !== null) {
            $_ENV['APP_TIMEZONE'] = $this->envTimezone;
        }
        foreach ($this->galleryEnv as $key => $value) {
            if ($value !== null) {
                $_ENV[$key] = $value;
            }
        }
        exec('rm -rf ' . escapeshellarg($this->root));
    }

    private function setGpio(string $table, int $board, int $gpio, string $state, int $ageSeconds = 0): void
    {
        $this->pdo->prepare("INSERT OR REPLACE INTO {$table} (name, board, gpio, state, requestTime) VALUES (?, ?, ?, ?, ?)")
            ->execute(['g' . $gpio, (string) $board, $gpio, $state, date('Y-m-d H:i:s', time() - $ageSeconds)]);
    }

    private function contact(int $board, int $ageSeconds): void
    {
        $this->pdo->exec("DELETE FROM Boards WHERE board = '{$board}'");
        $this->pdo->prepare('INSERT INTO Boards (board, last_request) VALUES (?, ?)')->execute([(string) $board, date('Y-m-d H:i:s', time() - $ageSeconds)]);
        // Au même réveil, la caméra renvoie sa version (GPIO 100).
        $this->pdo->prepare('UPDATE ' . array_column(self::TABLES, 0, 1)[$board] . ' SET requestTime = ? WHERE gpio = 100')->execute([date('Y-m-d H:i:s', time() - $ageSeconds)]);
    }

    private function photo(string $slug, int $ts, int $seq = 1): void
    {
        touch(sprintf('%s/uploads/%s/%010d_%s_%s.jpg', $this->root, $slug, $seq, date('Y-m-d_H-i-s', $ts), bin2hex(random_bytes(4))));
    }

    private function control(): GalleryControlRepository
    {
        return new GalleryControlRepository($this->pdo, new BoardRepository($this->pdo));
    }

    private function reader(): CameraStatusReader
    {
        return new CameraStatusReader($this->control(), new GallerySyncRepository($this->pdo), new GalleryReader($this->root), $this->root);
    }

    /**
     * @param array<string, string> $env
     */
    private function server(array $env = []): McpServer
    {
        $config = McpSqliteFixture::config($env + ['MCP_ALLOWED_ENVS' => 'prod,s3,test']);
        $logger = $this->createMock(LogService::class);
        $audit = $this->createMock(ControlAuditLogger::class);
        $audit->method('logAction')->willReturnCallback(function (mixed ...$args): void {
            $this->audited[] = $args;
        });
        $cameras = $this->reader();
        $tools = [
            new OverviewTool(
                $config,
                new McpReadRepository($this->pdo),
                new OfflineThresholdResolver(new OutputMonitorRepository($this->pdo)),
                new ActiveAlertsReader($this->root . '/none', $this->root . '/none'),
                null,
                null,
                $cameras
            ),
            new CameraStatusTool($config, $cameras),
            new CameraSettingsTool($config, $audit, new SiteJournal(new SiteJournalRepository($this->pdo), $logger), $this->control()),
        ];

        return new McpServer(new ToolRegistry($tools, $config), new ReadOnlyTransaction($this->pdo), $logger, $config);
    }

    private static function ctx(string $role): McpContext
    {
        return new McpContext(['reader' => 1, 'operator' => 2, 'admin' => 3][$role], $role, $role, ['iot.read', 'iot.control'], 'client-test');
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed> données de la réponse, plus `_error`
     */
    private function call(McpServer $server, string $tool, array $args = [], string $role = 'admin'): array
    {
        $r = $server->handle(
            ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $tool, 'arguments' => $args === [] ? new \stdClass() : $args]],
            self::ctx($role)
        );

        return (json_decode((string) $r['result']['content'][0]['text'], true) ?? []) + ['_error' => $r['result']['isError']];
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function set(array $args): array
    {
        return $this->call($this->server(self::FLAG), 'iot_camera_settings', $args + ['reason' => 'photos trop sombres']);
    }

    /**
     * @return array<string, mixed>
     */
    private function camera(string $slug): array
    {
        $r = $this->call($this->server(), 'iot_camera_status', ['slug' => $slug], 'reader');
        self::assertFalse($r['_error']);

        return $r['cameras'][0];
    }

    /**
     * Contenu complet des tables de caméras, dates comprises.
     *
     * @return array<string, string>
     */
    private function cameraTables(): array
    {
        $out = [];
        foreach (self::TABLES as $slug => [$table]) {
            $out[$slug] = (string) json_encode($this->pdo->query("SELECT * FROM {$table} ORDER BY id")->fetchAll());
        }

        return $out;
    }

    private function journalCount(): int
    {
        return (int) $this->pdo->query('SELECT COUNT(*) FROM site_journal')->fetchColumn();
    }

    // ── iot_camera_settings ────────────────────────────────────────────

    public function testWritesMissingRowAndCameraReadsItBack(): void
    {
        $this->contact(6, 300);
        $modules = McpSqliteFixture::outputsSnapshot($this->pdo);
        $r = $this->set(['slug' => 'msp1', 'wbMode' => 0, 'aeLevel' => 1]);
        self::assertFalse($r['_error']);
        self::assertTrue($r['applied']);
        self::assertSame(['msp1' => ['aeLevel' => 'auto', 'wbMode' => 'auto']], self::sorted($r['before']));
        self::assertSame(['msp1' => ['aeLevel' => 1, 'wbMode' => 0]], self::sorted($r['after']));
        self::assertStringContainsString('prochain réveil', $r['effective']);
        self::assertSame([], $r['warnings']);

        $state = $this->control()->getStateForFirmware('msp1');
        self::assertSame('0', $state['112']);
        self::assertSame('1', $state['109']);
        self::assertSame('600', $state['105']);
        self::assertSame($modules, McpSqliteFixture::outputsSnapshot($this->pdo));

        $journal = $this->pdo->query('SELECT family, kind, text, author FROM site_journal')->fetchAll();
        self::assertCount(1, $journal);
        self::assertSame('cam-msp1', $journal[0]['family']);
        self::assertStringContainsString('aeLevel : auto → 1', $journal[0]['text']);
        self::assertStringContainsString('photos trop sombres', $journal[0]['text']);
        self::assertCount(1, $this->audited);
    }

    public function testSleepTimeRowIsCreatedWhenMissing(): void
    {
        $this->pdo->exec('DELETE FROM UploadPhoto3Outputs WHERE gpio = 105');
        $r = $this->set(['slug' => 'n3pp', 'sleepTime' => 7200]);
        self::assertTrue($r['applied']);
        self::assertSame(600, $r['before']['n3pp']['sleepTime']);
        self::assertSame('7200', $this->control()->getStateForFirmware('n3pp')['105']);
        self::assertStringContainsString('prochain réveil', $r['warnings'][0]);
    }

    public function testWritingOneCameraLeavesTheOthersAndTheModulesUntouched(): void
    {
        $before = $this->cameraTables();
        $modules = McpSqliteFixture::outputsSnapshot($this->pdo);
        self::assertTrue($this->set(['slug' => 'n3pp', 'contrast' => 2])['applied']);
        $after = $this->cameraTables();
        self::assertSame($before['msp1'], $after['msp1']);
        self::assertSame($before['ffp3'], $after['ffp3']);
        self::assertNotSame($before['n3pp'], $after['n3pp']);
        self::assertSame($modules, McpSqliteFixture::outputsSnapshot($this->pdo), 'n3ppOutputs compris');
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function invalidRequests(): iterable
    {
        yield 'une valeur fausse parmi trois' => [['slug' => 'msp1', 'aeLevel' => 1, 'brightness' => 1, 'contrast' => 3]];
        yield 'veille trop courte' => [['slug' => 'msp1', 'aeLevel' => 1, 'sleepTime' => 5]];
        yield 'veille trop longue' => [['slug' => 'msp1', 'sleepTime' => 90000]];
        yield 'début après fin' => [['slug' => 'msp1', 'aeLevel' => 1, 'photoStartHour' => 18, 'photoEndHour' => 8]];
        yield 'une heure seule' => [['slug' => 'msp1', 'photoStartHour' => 8]];
        yield 'aucun réglage' => [['slug' => 'msp1']];
        yield 'réveil forcé' => [['slug' => 'msp1', 'aeLevel' => 1, 'forceWakeUp' => 1]];
        yield 'remise à zéro' => [['slug' => 'msp1', 'aeLevel' => 1, 'resetMode' => 1]];
        yield 'adresse e-mail' => [['slug' => 'msp1', 'mail' => 'autre@example.test']];
        yield 'caméra inconnue' => [['slug' => 'salon', 'aeLevel' => 1]];
        yield 'sans caméra' => [['aeLevel' => 1]];
    }

    /**
     * @dataProvider invalidRequests
     * @param array<string, mixed> $args
     */
    public function testInvalidRequestWritesNothing(array $args): void
    {
        $before = $this->cameraTables();
        $r = $this->set($args);
        self::assertTrue($r['_error']);
        self::assertSame('invalid_arguments', $r['code']);
        self::assertSame($before, $this->cameraTables());
        self::assertSame(0, $this->journalCount());
    }

    public function testAllCamerasOrNone(): void
    {
        // ffp3 a déjà une fin à 9 h : début 10 h y est impossible, donc rien n'est écrit nulle part.
        foreach (['ffp3' => 9, 'msp1' => 18, 'n3pp' => 18] as $slug => $end) {
            [$table, $board] = self::TABLES[$slug];
            $this->setGpio($table, $board, 113, '8');
            $this->setGpio($table, $board, 114, (string) $end);
        }
        $before = $this->cameraTables();
        $refused = $this->set(['slug' => 'all', 'photoStartHour' => 10]);
        self::assertSame('invalid_arguments', $refused['code']);
        self::assertStringContainsString('ffp3', $refused['error']);
        self::assertSame($before, $this->cameraTables());

        $ok = $this->set(['slug' => 'all', 'photoStartHour' => 7]);
        self::assertTrue($ok['applied']);
        foreach (array_keys(self::TABLES) as $slug) {
            self::assertSame('7', $this->control()->getStateForFirmware($slug)['113'], $slug);
        }
        $families = $this->pdo->query('SELECT family FROM site_journal ORDER BY family')->fetchAll(PDO::FETCH_COLUMN);
        self::assertSame(['cam-ffp3', 'cam-msp1', 'cam-n3pp'], $families);
    }

    public function testDatabaseFailureOnOneCameraRollsBackTheOthers(): void
    {
        // La dernière caméra de la liste refuse l'écriture.
        $this->pdo->exec("CREATE TRIGGER refuse BEFORE UPDATE ON UploadPhoto1Outputs BEGIN SELECT RAISE(ABORT, 'disque plein'); END");
        $before = $this->cameraTables();
        $r = $this->set(['slug' => 'all', 'aeLevel' => 1, 'brightness' => 1]);
        self::assertTrue($r['_error']);
        self::assertSame($before, $this->cameraTables());
        self::assertSame(0, $this->journalCount());
        self::assertFalse($this->pdo->inTransaction());
        self::assertCount(1, $this->audited);
        self::assertFalse($this->audited[0][4], 'échec audité');
    }

    public function testDryRunShowsTheChangeAndWritesNothing(): void
    {
        $before = $this->cameraTables();
        $r = $this->set(['slug' => 'all', 'wbMode' => 3, 'dry_run' => true]);
        self::assertTrue($r['dry_run']);
        self::assertFalse($r['applied']);
        self::assertSame(3, $r['after']['ffp3']['wbMode']);
        self::assertSame('auto', $r['before']['ffp3']['wbMode']);
        self::assertSame($before, $this->cameraTables());
        self::assertSame(0, $this->journalCount());
        self::assertSame([], $this->audited);
    }

    public function testNothingToChangeWritesNothing(): void
    {
        $before = $this->cameraTables();
        $r = $this->set(['slug' => 'msp1', 'sleepTime' => 600, 'aeLevel' => 'auto']);
        self::assertFalse($r['_error']);
        self::assertFalse($r['applied']);
        self::assertSame($before, $this->cameraTables());
        self::assertSame(0, $this->journalCount());
    }

    public function testOldFirmwareIsReported(): void
    {
        $this->setGpio('UploadPhoto2Outputs', 6, 100, '2.82');
        $r = $this->set(['slug' => 'msp1', 'aeLevel' => 1]);
        self::assertTrue($r['applied']);
        self::assertStringContainsString('2.83', $r['warnings'][0]);
        // La veille, elle, est lue par toutes les versions.
        self::assertSame([], $this->set(['slug' => 'msp1', 'sleepTime' => 900])['warnings']);
    }

    public function testInvisibleAndRefusedWithoutFlagOrForNonAdmins(): void
    {
        $before = $this->cameraTables();
        $cases = [
            'drapeau absent' => [[], 'admin'],
            'pilotage des modules seul' => [['MCP_CONTROL_ENABLED' => 'true'], 'admin'],
            'lecteur' => [self::FLAG, 'reader'],
            'opérateur' => [self::FLAG, 'operator'],
        ];
        foreach ($cases as $label => [$env, $role]) {
            $server = $this->server($env);
            $list = $server->handle(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'], self::ctx($role));
            $names = array_column($list['result']['tools'], 'name');
            self::assertNotContains('iot_camera_settings', $names, $label);
            self::assertContains('iot_camera_status', $names, $label);
            $r = $this->call($server, 'iot_camera_settings', ['slug' => 'msp1', 'aeLevel' => 1, 'reason' => 'essai interdit'], $role);
            self::assertTrue($r['_error'], $label);
            self::assertSame('forbidden', $r['code'], $label);
        }
        self::assertSame($before, $this->cameraTables());

        $list = $this->server(self::FLAG)->handle(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'], self::ctx('admin'));
        self::assertContains('iot_camera_settings', array_column($list['result']['tools'], 'name'));
    }

    public function testReadOnlyTokenIsAskedForTheControlScope(): void
    {
        $this->expectException(InsufficientScopeException::class);
        $this->server(self::FLAG)->handle(
            ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'iot_camera_settings', 'arguments' => ['slug' => 'msp1', 'aeLevel' => 1, 'reason' => 'essai']]],
            new McpContext(3, 'admin', 'admin', ['iot.read'], 'client-test')
        );
    }

    // ── iot_camera_status ──────────────────────────────────────────────

    public function testStatusGathersEverySource(): void
    {
        $now = time();
        $this->contact(7, 120);
        $this->photo('n3pp', $now - 300, 3);
        $this->photo('n3pp', $now - 900, 2);
        $this->photo('n3pp', $now - 3 * 86400, 1);
        $this->setGpio('UploadPhoto3Outputs', 7, 115, 'sd=2;lost=3;fail=0;rssi=-85;ae=-1;wb=0;rst=brownout', 120);
        $this->setGpio('UploadPhoto3Outputs', 7, 109, '1', 3600);
        $this->createSyncTable();
        $this->pdo->exec("INSERT INTO gallerySyncSessions (slug, device_session, total, received, failed, status, started_at) VALUES ('n3pp', 'secret-session', 12, 11, 1, 'completed', '2026-12-01 08:00:00')");

        $cam = $this->camera('n3pp');
        self::assertSame('online', $cam['state']);
        self::assertSame(300, $cam['last_photo']['age_seconds']);
        self::assertSame(120, $cam['last_contact']['age_seconds']);
        self::assertSame(['installed' => '2.85', 'published' => '2.86', 'up_to_date' => false], $cam['firmware']);
        self::assertSame(2, $cam['photos_24h']);
        $items = array_column($cam['diagnostic']['items'], null, 'label');
        self::assertTrue($items['Signal WiFi']['warning']);
        self::assertSame('brownout', $items['Dernier démarrage']['value']);
        self::assertStringContainsString("n'a pas pu y être enregistrée", $cam['diagnostic']['sd_note']);
        self::assertSame(1, $cam['requested_settings']['aeLevel']);
        self::assertSame('auto', $cam['requested_settings']['wbMode']);
        self::assertSame(600, $cam['requested_settings']['sleepTime']);
        self::assertSame(['aeLevel' => -1, 'wbMode' => 0], $cam['applied_settings']);
        self::assertTrue($cam['pending']);
        self::assertSame(['aeLevel'], $cam['pending_settings'], '« auto » n\'est pas comparé à la valeur appliquée');
        self::assertSame(11, $cam['last_sd_sync']['received']);
        self::assertSame([], $cam['notes']);
    }

    public function testDetectedSdCardIsNotPresentedAsWorking(): void
    {
        $this->setGpio('UploadPhoto2Outputs', 6, 115, 'sd=1;ae=0;wb=0');
        self::assertStringContainsString('ne prouve pas', $this->camera('msp1')['diagnostic']['sd_note']);
    }

    public function testSettingWrittenAfterTheLastContactIsPending(): void
    {
        $this->contact(6, 300);
        self::assertFalse($this->camera('msp1')['pending']);
        $this->set(['slug' => 'msp1', 'contrast' => 1]);
        self::assertSame(['contrast'], $this->camera('msp1')['pending_settings']);
        $this->contact(6, -1);
        self::assertFalse($this->camera('msp1')['pending'], 'lu par la caméra depuis');
    }

    public function testNeverReturnsMailNorNotificationFlag(): void
    {
        $this->createSyncTable();
        $server = $this->server(self::FLAG);
        $texts = [];
        foreach ([['iot_camera_status', []], ['iot_overview', []], ['iot_camera_settings', ['slug' => 'all', 'aeLevel' => 1, 'reason' => 'essai réel']]] as [$tool, $args]) {
            $texts[$tool] = (string) json_encode($this->call($server, $tool, $args), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        foreach ($texts as $tool => $text) {
            self::assertStringNotContainsString(self::MAIL, $text, $tool);
            self::assertStringNotContainsString('checked', $text, $tool);
            self::assertDoesNotMatchRegularExpression('/mailNotif|"mail"|\b10[23]\b/', $text, $tool);
        }
    }

    public function testMissingTablesDoNotLoseTheAnswer(): void
    {
        $this->pdo->exec('DROP TABLE UploadPhoto2Outputs');
        $this->photo('msp1', time() - 60);
        $cam = $this->camera('msp1');
        self::assertSame('online', $cam['state']);
        self::assertNull($cam['last_sd_sync']);
        self::assertCount(2, $cam['notes']);
        self::assertArrayNotHasKey('requested_settings', $cam);

        $all = $this->call($this->server(), 'iot_camera_status');
        self::assertSame(['msp1', 'n3pp', 'ffp3'], array_column($all['cameras'], 'slug'));
        self::assertSame('offline', $all['cameras'][1]['state'], 'dernière version envoyée il y a deux heures');
    }

    public function testLongestDaytimeGapIgnoresTheNight(): void
    {
        // Heure marocaine fixe (UTC+1), midi : la fenêtre va de la veille 12 h à aujourd'hui 12 h.
        $noon = (new \DateTimeImmutable('2026-12-10 12:00:00', new \DateTimeZone('+01:00')))->getTimestamp();
        $h = static fn (float $hours): int => $noon + (int) ($hours * 3600);
        // Créneau ffp3 6 h-22 h. Photos la veille à 13 h, 14 h, 21 h 30 ; ce matin à 6 h 30, 9 h, 11 h 45.
        foreach ([-23, -22, -14.5, -5.5, -3, -0.25] as $i => $offset) {
            $this->photo('ffp3', $h($offset), $i + 1);
        }
        $gap = $this->reader()->status('ffp3', $noon)['longest_daytime_gap_24h'];
        self::assertSame(450, $gap['minutes'], '14 h → 21 h 30, pas la nuit');
        self::assertSame(date('Y-m-d H:i:s', $h(-22)), $gap['from']);
        self::assertFalse($gap['ongoing']);

        // Créneau fixé 9 h-16 h : le trou de la veille s'arrête à 16 h ; celui de ce matin compte autrement.
        $this->setGpio('UploadPhoto1Outputs', 5, 113, '9');
        $this->setGpio('UploadPhoto1Outputs', 5, 114, '16');
        $gap = $this->reader()->status('ffp3', $noon)['longest_daytime_gap_24h'];
        self::assertSame(165, $gap['minutes'], '9 h → 11 h 45');

        // Sans aucune photo : toute la fin de journée manque, et cela continue.
        $gap = $this->reader()->status('msp1', $noon)['longest_daytime_gap_24h'];
        self::assertSame('du lever au coucher du soleil', $gap['daytime']);
        self::assertGreaterThan(200, $gap['minutes']);
        self::assertLessThan(400, $gap['minutes']);
    }

    public function testS3BoardSharingTheNumberDoesNotMakeADeadCameraAlive(): void
    {
        $this->contact(5, 3 * 86400);
        $this->set(['slug' => 'ffp3', 'contrast' => 1]);
        // L'aquaponie S3 poste avec le même numéro de carte (5) : seule la ligne `Boards` est rafraîchie.
        $this->pdo->prepare("UPDATE Boards SET last_request = ? WHERE board = '5'")->execute([date('Y-m-d H:i:s', time() + 1)]);
        $cam = $this->camera('ffp3');
        self::assertSame('offline', $cam['state']);
        self::assertContains('contrast', $cam['pending_settings']);
    }

    public function testSleepingCameraIsNotOffline(): void
    {
        $this->contact(7, 9000);
        self::assertSame('offline', $this->camera('n3pp')['state'], 'veille de 600 s : trop de réveils manqués');
        $this->setGpio('UploadPhoto3Outputs', 7, 105, '10800', 86400);
        self::assertSame('no_photo', $this->camera('n3pp')['state'], 'veille de 3 h : prochain réveil dans 30 min');
    }

    public function testOldFirmwareNeverAppliesImageSettings(): void
    {
        $this->setGpio('UploadPhoto3Outputs', 7, 100, '2.80');
        $this->setGpio('UploadPhoto3Outputs', 7, 112, '2', 7200);
        self::assertSame(['wbMode'], $this->camera('n3pp')['pending_settings']);
    }

    public function testTrashedPhotosCountAsTakenByTheCamera(): void
    {
        $noon = (new \DateTimeImmutable('2026-12-10 12:00:00', new \DateTimeZone('+01:00')))->getTimestamp();
        mkdir($this->root . '/uploads/trash/ffp3', 0777, true);
        for ($i = 1; $i <= 96; ++$i) {
            $this->photo($i % 2 === 0 ? 'ffp3' : 'trash/ffp3', $noon - $i * 900 + 60, $i);
        }
        $cam = $this->reader()->status('ffp3', $noon);
        self::assertSame(48, $cam['trashed_24h']);
        self::assertSame(96, $cam['photos_24h']);
        self::assertLessThanOrEqual(15, $cam['longest_daytime_gap_24h']['minutes']);
    }

    public function testPhotoAgeIsRightInSummer(): void
    {
        // La caméra écrit en UTC+1 toute l'année ; le serveur est à UTC+2 l'été.
        $now = (new \DateTimeImmutable('2027-07-15 12:00:00', new \DateTimeZone('+01:00')))->getTimestamp();
        touch($this->root . '/uploads/ffp3/0000000001_2027-07-15_11-59-00_abcdef01.jpg');
        self::assertSame(60, $this->reader()->status('ffp3', $now)['last_photo']['age_seconds']);
    }

    public function testWarnsThatTheCameraStillSleepsTheOldDuration(): void
    {
        $this->contact(7, 60);
        self::assertSame([], $this->set(['slug' => 'n3pp', 'contrast' => 1])['warnings']);
        $this->setGpio('UploadPhoto3Outputs', 7, 105, '600');
        self::assertStringContainsString('ancienne durée', implode(' ', $this->set(['slug' => 'n3pp', 'contrast' => 2])['warnings']));
    }

    // ── iot_overview ───────────────────────────────────────────────────

    public function testOverviewGivesOneLinePerCamera(): void
    {
        $this->photo('ffp3', time() - 300);
        $this->setGpio('UploadPhoto1Outputs', 5, 115, 'sd=0;lost=0;rssi=-60');
        $r = $this->call($this->server(), 'iot_overview', [], 'reader');
        self::assertSame(['msp1', 'n3pp', 'ffp3'], array_column($r['cameras'], 'slug'));
        $line = $r['cameras'][2];
        self::assertSame('online', $line['state']);
        self::assertStringContainsString('1 photo(s) sur 24 h', $line['summary']);
        self::assertStringContainsString('firmware 2.85', $line['summary']);
        self::assertStringContainsString('Carte SD : absente', $line['summary']);
        self::assertStringNotContainsString("\n", $line['summary']);
        self::assertArrayNotHasKey('cameras_note', $r);

        $test = $this->call($this->server(), 'iot_overview', ['env' => 'test'], 'reader');
        self::assertCount(3, $test['cameras']);
        self::assertStringContainsString('pas d\'environnement de test', $test['cameras_note']);
    }

    public function testOverviewSurvivesACameraFailure(): void
    {
        $config = McpSqliteFixture::config();
        foreach ([...array_column(self::TABLES, 0), 'Boards'] as $table) {
            $this->pdo->exec('DROP TABLE ' . $table);
        }
        exec('rm -rf ' . escapeshellarg($this->root . '/uploads'));
        $r = $this->call($this->server(), 'iot_overview', [], 'reader');
        self::assertFalse($r['_error']);
        self::assertNotSame([], $r['modules']);
        self::assertSame('unknown', $r['cameras'][0]['state']);

        // Sans lecteur de caméras (câblage absent) : réponse inchangée.
        $bare = new OverviewTool($config, new McpReadRepository($this->pdo), new OfflineThresholdResolver(new OutputMonitorRepository($this->pdo)), new ActiveAlertsReader($this->root . '/none', $this->root . '/none'));
        self::assertArrayNotHasKey('cameras', (array) $bare->call([], self::ctx('reader'))->structured());
    }

    private function createSyncTable(): void
    {
        $this->pdo->exec('CREATE TABLE gallerySyncSessions (id INTEGER PRIMARY KEY AUTOINCREMENT, slug TEXT, device_session TEXT, total INTEGER, received INTEGER, failed INTEGER, status TEXT, started_at TEXT, updated_at TEXT, finished_at TEXT)');
    }

    /**
     * @param array<string, array<string, mixed>> $bySlug
     * @return array<string, array<string, mixed>>
     */
    private static function sorted(array $bySlug): array
    {
        foreach ($bySlug as &$settings) {
            ksort($settings);
        }

        return $bySlug;
    }
}
