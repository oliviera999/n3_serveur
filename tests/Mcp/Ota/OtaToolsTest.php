<?php

declare(strict_types=1);

namespace Tests\Mcp\Ota;

use App\Config\TableConfig;
use App\Mcp\Confirm\ConfirmationGate;
use App\Mcp\Journal\SiteJournal;
use App\Mcp\McpConfig;
use App\Mcp\McpContext;
use App\Mcp\McpServer;
use App\Mcp\Support\OtaFleet;
use App\Mcp\Support\ReadOnlyTransaction;
use App\Mcp\ToolRegistry;
use App\Mcp\Tools\OtaChannelTool;
use App\Mcp\Tools\OtaStatusTool;
use App\Repository\BoardRepository;
use App\Repository\DeviceEventRepository;
use App\Repository\GalleryControlRepository;
use App\Repository\McpConfirmRepository;
use App\Repository\McpReadRepository;
use App\Repository\OtaEventRepository;
use App\Repository\OtaReleaseRepository;
use App\Repository\ServerSettingsRepository;
use App\Repository\SiteJournalRepository;
use App\Repository\UserRepository;
use App\Service\ControlAuditLogger;
use App\Service\LogService;
use App\Service\NotificationService;
use App\Service\OperationalSettingsService;
use App\Service\OtaChannelPolicy;
use App\Service\OtaReleaseSyncService;
use PDO;
use PHPUnit\Framework\TestCase;
use Tests\Support\McpSqliteFixture;

/**
 * `iot_ota_status` et `iot_ota_channel` à travers McpServer (schéma, drapeau, rôle, scope), sur SQLite
 * et un dossier `ota/` temporaire de même topologie que le vrai.
 */
final class OtaToolsTest extends TestCase
{
    private const KEY = 'op_OTA_PAUSED_CHANNELS';

    private PDO $pdo;
    private string $ota;
    private ?string $envPaused = null;
    /** @var list<string> */
    private array $mails = [];
    /** @var list<array<int, mixed>> */
    private array $audits = [];

    protected function setUp(): void
    {
        \App\Config\Env::load();
        putenv('ENV=prod');
        $_ENV['ENV'] = 'prod';
        $this->envPaused = $_ENV['OTA_PAUSED_CHANNELS'] ?? null;
        unset($_ENV['OTA_PAUSED_CHANNELS'], $_ENV['OTA_CANARY_CHANNELS']);

        $this->pdo = McpSqliteFixture::pdo();
        // La table des réglages n'est créée qu'à l'écriture : même DDL qu'en production.
        (new ServerSettingsRepository($this->pdo))->deleteKey(self::KEY);
        foreach (['UploadPhoto1Outputs' => 5, 'UploadPhoto2Outputs' => 6, 'UploadPhoto3Outputs' => 7] as $table => $board) {
            $this->pdo->exec("CREATE TABLE {$table} (id INTEGER PRIMARY KEY, name TEXT, board TEXT, gpio INTEGER, state TEXT, requestTime TEXT)");
            $this->pdo->exec("INSERT INTO {$table} (board, gpio, state) VALUES ('{$board}', 100, '2.85'), ('{$board}', 102, 'secret@example.org'), ('{$board}', 103, 'true')");
            $this->pdo->prepare('INSERT INTO Boards (board, last_request) VALUES (?, ?)')->execute([(string) $board, self::ago(600)]);
        }

        $this->ota = sys_get_temp_dir() . '/ota_tools_' . bin2hex(random_bytes(4));
        $this->manifest('metadata.json', ['version' => '15.36', 'channels' => [
            'prod' => ['esp32-wroom' => self::entry('15.36', 'esp32-wroom'), 'esp32-s3' => self::entry('15.33', 'esp32-s3')],
            'test' => ['esp32-wroom' => self::entry('15.33', 'esp32-wroom-beta')],
        ]]);
        $this->manifest('n3pp/metadata.json', ['version' => '4.76', 'url' => 'https://iot.example/ota/n3pp/firmware.bin']);
        $this->manifest('msp/metadata.json', ['version' => '2.79', 'url' => 'https://iot.example/ota/msp/firmware.bin']);
        $this->manifest('cam/metadata.json', array_fill_keys(['msp1', 'n3pp', 'ffp3'], ['version' => '2.85', 'url' => 'https://iot.example/ota/cam/x/firmware.bin']));
        $this->manifest('cam/history/2.84/metadata.json', ['version' => '2.84']);
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->ota));
        if ($this->envPaused !== null) {
            $_ENV['OTA_PAUSED_CHANNELS'] = $this->envPaused;
        }
        TableConfig::resetRequestEnvironment();
    }

    // ---- iot_ota_status --------------------------------------------------------------------

    public function testStatusIsOpenToReadersAndNeverShowsCameraEmail(): void
    {
        $data = $this->call('iot_ota_status', [], 'reader');

        self::assertSame('2.85', self::module($data, 'cam-n3pp')['installed_version']);
        self::assertSame('a_jour', self::module($data, 'cam-n3pp')['status']);
        self::assertStringNotContainsString('secret@example.org', (string) json_encode($data));
    }

    public function testActiveBoardIsLateButSilentBoardIsNot(): void
    {
        $this->measure('n3ppData', '4.9', self::ago(600));
        $this->measure('msp1Data', '2.9', self::ago(90 * 86400));

        $data = $this->call('iot_ota_status', []);
        $n3pp = self::module($data, 'n3pp');
        $msp = self::module($data, 'msp1');

        self::assertSame('en_retard', $n3pp['status'], '4.9 est plus ancien que 4.76');
        self::assertTrue($n3pp['active']);
        self::assertSame(['n3pp'], $data['late']);
        self::assertSame('inactif_version_ancienne', $msp['status']);
        self::assertSame(90, $msp['silent_days']);
        self::assertStringContainsString('90 jours', $msp['note']);
        self::assertSame(['msp1'], $data['silent_with_old_version']);
    }

    public function testInstalledVersionComesFromTheMostRecentMessage(): void
    {
        $this->measure('ffp3Data', '15.33', self::ago(3600));
        $this->pdo->prepare('INSERT INTO ffp3Heartbeat (version, `timestamp`) VALUES (?, ?)')->execute(['15.36', self::ago(60)]);

        $wroom = self::module($this->call('iot_ota_status', []), 'ffp3-wroom');

        self::assertSame('15.36', $wroom['installed_version']);
        self::assertSame('a_jour', $wroom['status']);
        self::assertSame(['root', 'esp32-wroom'], $wroom['channels']);
    }

    public function testBoardNewerThanPublishedAndUnknownVersions(): void
    {
        $this->measure('n3ppData', '4.77', self::ago(600));
        $data = $this->call('iot_ota_status', []);

        self::assertSame('plus_recente_que_publiee', self::module($data, 'n3pp')['status']);
        self::assertSame('inconnu', self::module($data, 'msp1')['status']);
        self::assertSame('inconnu', self::module($data, 'ffp3-wroom-test')['status']);
        self::assertStringContainsString('pas ouvert au connecteur', self::module($data, 'ffp3-wroom-test')['note']);
        self::assertSame([], $data['late']);
    }

    public function testOnlyMissingFilesInTheJournalMeansPolicyIsNotEffective(): void
    {
        $this->request('n3pp-universal/metadata.json', 404, self::ago(3600));
        $this->request('cam/ffp3/firmware.bin', 200, self::ago(31 * 86400));
        $data = $this->call('iot_ota_status', []);

        self::assertFalse($data['policy_effective']);
        self::assertStringContainsString('sans passer par le site', $data['policy_explanation']);
        self::assertSame([], $data['last_downloads'], 'le téléchargement date de plus de 30 jours');
    }

    public function testPartialDownloadProvesPolicyAndIsReportedOncePerFile(): void
    {
        $this->request('cam/ffp3/firmware.bin', 206, self::ago(300));
        $last = self::ago(200);
        $this->request('cam/ffp3/firmware.bin', 206, $last, true);
        $data = $this->call('iot_ota_status', []);

        self::assertTrue($data['policy_effective']);
        self::assertCount(1, $data['last_downloads']);
        self::assertSame($last, $data['last_downloads'][0]['last_complete_at']);
        self::assertSame(2, $data['last_downloads'][0]['requests']);
    }

    public function testRefusedRequestsAreExplainedDifferently(): void
    {
        $this->request('cam/metadata.json', 503, self::ago(300));
        $data = $this->call('iot_ota_status', []);

        self::assertFalse($data['policy_effective']);
        self::assertStringContainsString('réessayez plus tard', $data['policy_explanation']);
        self::assertStringNotContainsString('sans passer par le site', $data['policy_explanation']);
    }

    public function testChannelsComeFromManifestsAndSayWhomTheyCover(): void
    {
        $data = $this->call('iot_ota_status', []);
        $channels = array_column($data['channels'], null, 'channel');
        self::assertSame(['energie', 'pgl'], $data['modules_without_updates']);

        self::assertSame(['root', 'cam', 'msp', 'n3pp', 'esp32-wroom', 'esp32-s3', 'esp32-wroom-beta'], array_keys($channels));
        self::assertStringContainsString('TROIS caméras', $channels['cam']['covers']);
        self::assertStringContainsString('TOUTES les cartes ffp5cs', $channels['root']['covers']);
        self::assertStringContainsString('téléchargement seul', $channels['esp32-wroom']['pause_blocks']);
        self::assertSame('annonce et téléchargement', $channels['cam']['pause_blocks']);
    }

    public function testPublicationDateIsTheOneOfTheVersionNotOfTheManifest(): void
    {
        (new OtaReleaseRepository($this->pdo))->recordIfNew(['target' => 'cam', 'channel' => 'cam', 'board' => 'n3pp', 'version' => '2.85', 'published_at' => '2026-12-01 10:00:00', 'author' => 'Personne <x@example.org>']);
        $data = $this->call('iot_ota_status', []);

        self::assertSame('2026-12-01 10:00:00', self::module($data, 'cam-n3pp')['published_at']);
        self::assertStringNotContainsString('x@example.org', (string) json_encode($data));
    }

    public function testMissingCameraOrDiagnosticTablesDoNotBreakTheStatus(): void
    {
        $this->pdo->exec('DROP TABLE UploadPhoto2Outputs');
        $this->pdo->exec('DROP TABLE ota_events');
        $this->pdo->exec('DROP TABLE ota_releases');
        $this->pdo->exec('DROP TABLE device_events');
        $data = $this->call('iot_ota_status', []);

        self::assertSame('inconnu', self::module($data, 'cam-msp1')['status']);
        self::assertSame('a_jour', self::module($data, 'cam-n3pp')['status']);
        self::assertFalse($data['policy_effective']);
    }

    public function testFirmwareReportIsAttachedToItsBoard(): void
    {
        (new DeviceEventRepository($this->pdo))->record(['family' => 'n3pp', 'env' => 'prod', 'source' => 'ota_report', 'seq' => 1, 'event' => 'fail', 'detail' => 'sha256 KO', 'firmware_version' => '4.75']);
        $data = $this->call('iot_ota_status', []);

        self::assertSame('fail', self::module($data, 'n3pp')['last_update_report']['event']);
        self::assertArrayNotHasKey('last_update_report', self::module($data, 'msp1'));
    }

    // ---- iot_ota_channel -------------------------------------------------------------------

    public function testChannelToolIsHiddenWithoutFlagOrAdmin(): void
    {
        $this->effective();
        foreach ([['admin', false], ['operator', true], ['reader', true]] as [$role, $flag]) {
            $server = $this->server($flag);
            self::assertNotContains('iot_ota_channel', $this->names($server, $role), $role);
            $result = $this->raw($server, 'iot_ota_channel', self::pause('cam'), $role);
            self::assertTrue($result['isError'], $role);
        }
        self::assertNull($this->stored());
        self::assertContains('iot_ota_channel', $this->names($this->server(true), 'admin'));
        self::assertContains('iot_ota_status', $this->names($this->server(false), 'reader'));
    }

    public function testPauseIsImmediateKeepsOtherChannelsAndNamesTheBoards(): void
    {
        $this->effective();
        $this->store('n3pp,ancien-canal');

        $data = $this->call('iot_ota_channel', self::pause('cam'));

        self::assertTrue($data['applied']);
        self::assertSame(['n3pp', 'ancien-canal'], $data['before']['paused_channels']);
        self::assertSame(['n3pp', 'ancien-canal', 'cam'], $data['after']['paused_channels']);
        self::assertSame('n3pp,ancien-canal,cam', $this->stored());
        self::assertStringContainsString('TROIS caméras', $data['covers']);
        self::assertCount(3, $data['cards']);
        self::assertStringContainsString('503', $data['effective']);
        self::assertSame([], $this->mails);
        self::assertTrue($data['journaled']);
        $journal = $this->pdo->query('SELECT family, kind, text, author FROM site_journal')->fetchAll();
        self::assertCount(1, $journal);
        self::assertSame(['site', 'reglage', 'admin'], [$journal[0]['family'], $journal[0]['kind'], $journal[0]['author']]);
        self::assertStringContainsString('version suspecte', $journal[0]['text']);
        self::assertSame('mcp:ota', $this->audits[0][1]);
        self::assertSame('mcp:admin', $this->audits[0][6]);

        self::assertSame(OtaChannelPolicy::DECISION_PAUSED, (new OtaChannelPolicy($this->settings()))->decide('cam', null));
        self::assertSame(OtaChannelPolicy::DECISION_ALLOW, (new OtaChannelPolicy($this->settings()))->decide('msp', null));
    }

    public function testPauseOfRootCoversEveryAquaponicsBoard(): void
    {
        $this->effective();
        $data = $this->call('iot_ota_channel', self::pause('root'));

        self::assertStringContainsString('TOUTES les cartes ffp5cs', $data['covers']);
        self::assertCount(3, $data['cards']);
        $status = $this->call('iot_ota_status', []);
        self::assertSame(['root'], self::module($status, 'ffp3-wroom')['paused_by']);
        self::assertSame([], self::module($status, 'n3pp')['paused_by']);
    }

    public function testPauseAlreadyInPlaceWritesNothing(): void
    {
        $this->effective();
        $this->store('cam,n3pp');
        $data = $this->call('iot_ota_channel', self::pause('cam'));

        self::assertFalse($data['applied']);
        self::assertSame($data['before'], $data['after']);
        self::assertNothingWritten($this, 'cam,n3pp');
    }

    public function testResumeOfAnOpenChannelAsksNoCode(): void
    {
        $this->effective();
        $data = $this->call('iot_ota_channel', self::resume('cam'));

        self::assertFalse($data['applied']);
        self::assertSame([], $this->mails);
        self::assertNothingWritten($this, null);
    }

    public function testResumeNeedsTheCodeThenKeepsOtherChannels(): void
    {
        $this->effective();
        $this->store('root,esp32-wroom,cam');

        $asked = $this->call('iot_ota_channel', self::resume('esp32-wroom'));
        self::assertTrue($asked['confirmation_required']);
        self::assertSame(['ota'], $asked['summary']['categories']);
        self::assertNothingWritten($this, 'root,esp32-wroom,cam');

        self::assertSame(1, preg_match('/usage unique[^\n]*: (\d{6})/', $this->mails[0], $m));
        $done = $this->call('iot_ota_channel', self::resume('esp32-wroom') + ['confirmation_id' => $asked['confirmation_id'], 'confirmation_code' => $m[1]]);

        self::assertTrue($done['applied']);
        self::assertSame('root,cam', $this->stored());
        self::assertSame(['root'], $done['cards'][0]['still_held_by'], 'root retient encore l\'annonce');
    }

    public function testResumingTheLastChannelOverridesAPauseSetInTheEnvFile(): void
    {
        $this->effective();
        $_ENV['OTA_PAUSED_CHANNELS'] = 'cam';
        $server = $this->server(true, ['MCP_CONFIRM_SKIP' => 'ota']);
        try {
            $result = $this->raw($server, 'iot_ota_channel', self::resume('cam'), 'admin');
            self::assertFalse($result['isError'] ?? false);
            self::assertSame('', $this->stored());
            self::assertSame([], (new OtaChannelPolicy($this->settings()))->pausedChannels());
        } finally {
            unset($_ENV['OTA_PAUSED_CHANNELS']);
        }
    }

    /** Tout en pause depuis plus de 30 jours : plus aucune preuve, mais la reprise doit rester possible. */
    public function testResumeNeverNeedsTheProof(): void
    {
        $this->store('cam');

        self::assertArrayNotHasKey('warning', $this->call('iot_ota_channel', self::resume('cam') + ['dry_run' => true]));
        self::assertTrue($this->call('iot_ota_channel', self::resume('cam'))['confirmation_required']);
        self::assertNothingWritten($this, 'cam');
    }

    public function testRefusedWhileThePauseWouldStopNothing(): void
    {
        $this->request('n3pp-universal/metadata.json', 404, self::ago(60));
        $this->store('cam');
        foreach ([self::pause('n3pp'), self::pause('cam')] as $arguments) {
            $error = $this->error('iot_ota_channel', $arguments);
            self::assertSame('policy_not_effective', $error['code']);
        }
        self::assertSame([], $this->mails);
        self::assertNothingWritten($this, 'cam');
    }

    public function testDryRunWritesNothingAndWarnsWhenItWouldBeRefused(): void
    {
        $warned = $this->call('iot_ota_channel', self::pause('cam') + ['dry_run' => true]);
        self::assertTrue($warned['dry_run']);
        self::assertStringContainsString('Serait refusé', $warned['warning']);

        $this->effective();
        $this->store('n3pp');
        $pause = $this->call('iot_ota_channel', self::pause('cam') + ['dry_run' => true]);
        self::assertSame(['n3pp', 'cam'], $pause['after']['paused_channels']);
        self::assertArrayNotHasKey('warning', $pause);
        $resume = $this->call('iot_ota_channel', self::resume('n3pp') + ['dry_run' => true]);
        self::assertSame([], $resume['after']['paused_channels']);
        self::assertSame([], $this->mails);
        self::assertNothingWritten($this, 'n3pp');
    }

    public function testInvalidArgumentsWriteNothing(): void
    {
        $this->effective();
        foreach ([
            self::pause('pgl'),
            self::pause('history'),
            self::pause('cam,root'),
            ['action' => 'stop'] + self::pause('cam'),
            ['reason' => 'non'] + self::pause('cam'),
            ['action' => 'pause', 'channel' => 'cam'],
        ] as $arguments) {
            self::assertSame('invalid_arguments', $this->error('iot_ota_channel', $arguments)['code']);
        }
        self::assertStringContainsString('root, cam, msp, n3pp', $this->error('iot_ota_channel', self::pause('pgl'))['error']);
        self::assertNothingWritten($this, null);
    }

    // ---- Outillage -------------------------------------------------------------------------

    /** @return array<string, mixed> */
    private static function pause(string $channel): array
    {
        return ['action' => 'pause', 'channel' => $channel, 'reason' => 'version suspecte'];
    }

    /** @return array<string, mixed> */
    private static function resume(string $channel): array
    {
        return ['action' => 'resume', 'channel' => $channel, 'reason' => 'version vérifiée'];
    }

    private static function assertNothingWritten(self $test, ?string $stored): void
    {
        self::assertSame($stored, $test->stored());
        self::assertSame(0, (int) $test->pdo->query('SELECT COUNT(*) FROM site_journal')->fetchColumn());
        self::assertSame([], array_values(array_filter($test->audits, static fn (array $a): bool => $a[1] === 'mcp:ota')));
    }

    private static function ago(int $seconds): string
    {
        return date('Y-m-d H:i:s', time() - $seconds);
    }

    /** @return array<string, string> */
    private static function entry(string $version, string $dir): array
    {
        return ['version' => $version, 'bin_url' => 'https://iot.example/ota/' . $dir . '/firmware.bin'];
    }

    /** @param array<string, mixed> $content */
    private function manifest(string $path, array $content): void
    {
        $file = $this->ota . '/' . $path;
        if (!is_dir(dirname($file))) {
            mkdir(dirname($file), 0777, true);
        }
        file_put_contents($file, json_encode($content));
    }

    private function measure(string $table, string $version, string $at): void
    {
        if ($table === 'msp1Data') {
            $fields = array_keys(\App\Mcp\Support\FieldCatalog::fields('msp1'));
            $this->pdo->exec('CREATE TABLE IF NOT EXISTS msp1Data (id INTEGER PRIMARY KEY, version TEXT, reading_time TEXT, `' . implode('` REAL, `', $fields) . '` REAL)');
        }
        $this->pdo->prepare("INSERT INTO {$table} (version, reading_time) VALUES (?, ?)")->execute([$version, $at]);
    }

    private function request(string $path, int $status, string $at, bool $complete = false): void
    {
        (new OtaEventRepository($this->pdo))->record([
            'path' => $path, 'channel' => OtaChannelPolicy::channelOf($path), 'kind' => OtaChannelPolicy::kindOf($path),
            'http_status' => $status, 'complete' => $complete, 'occurred_at' => $at,
        ]);
    }

    private function effective(): void
    {
        $this->request('msp/metadata.json', 200, self::ago(3600), true);
    }

    private function store(string $value): void
    {
        $this->settings()->set('OTA_PAUSED_CHANNELS', $value, 'test');
    }

    private function stored(): ?string
    {
        $value = $this->pdo->query("SELECT setting_value FROM serverSettings WHERE setting_key = '" . self::KEY . "'")->fetchColumn();

        return $value === false ? null : (string) $value;
    }

    /** Réglages sur SQLite : même table, seule la syntaxe d'écriture de MySQL est remplacée. */
    private function settings(): OperationalSettingsService
    {
        $repo = new class ($this->pdo) extends ServerSettingsRepository {
            public function setRaw(string $key, string $value, ?string $updatedBy): void
            {
                $this->execute('REPLACE INTO serverSettings (setting_key, setting_value, updated_by) VALUES (?, ?, ?)', [$key, $value, $updatedBy]);
            }
        };

        return new OperationalSettingsService($repo);
    }

    /** @param array<string, scalar> $overrides */
    private function server(bool $flag, array $overrides = []): McpServer
    {
        $config = McpSqliteFixture::config($overrides + ($flag ? ['MCP_SITE_ADMIN_ENABLED' => 'true'] : []));
        $logger = $this->createMock(LogService::class);
        $settings = $this->settings();
        $releases = new OtaReleaseRepository($this->pdo);
        $fleet = new OtaFleet(
            $config,
            new OtaReleaseSyncService($releases, $logger, $this->ota),
            new OtaChannelPolicy($settings),
            new OtaEventRepository($this->pdo),
            $releases,
            new DeviceEventRepository($this->pdo),
            new McpReadRepository($this->pdo),
            new GalleryControlRepository($this->pdo, new BoardRepository($this->pdo)),
        );
        $audit = $this->createMock(ControlAuditLogger::class);
        $audit->method('logAction')->willReturnCallback(function (mixed ...$args): void {
            $this->audits[] = $args;
        });
        $notifier = $this->createMock(NotificationService::class);
        $notifier->method('recipient')->willReturn('admin@example.test');
        $notifier->method('sendConfirmationCode')->willReturnCallback(function (string $to, string $subject, string $body): bool {
            $this->mails[] = $body;

            return true;
        });
        $gate = new ConfirmationGate($config, new McpConfirmRepository($this->pdo), $notifier, new UserRepository($this->pdo), $audit, $logger);
        $tools = [
            new OtaStatusTool($config, $fleet),
            new OtaChannelTool($config, $audit, new SiteJournal(new SiteJournalRepository($this->pdo), $logger), $fleet, $settings, $gate),
        ];

        return new McpServer(new ToolRegistry($tools, $config), new ReadOnlyTransaction($this->pdo), $logger, $config);
    }

    private function context(string $role): McpContext
    {
        return new McpContext(['reader' => 1, 'operator' => 2, 'admin' => 3][$role], $role, $role, [McpConfig::SCOPE_READ, McpConfig::SCOPE_CONTROL], 'client', null, false, $role . '@example.test');
    }

    /** @return list<string> */
    private function names(McpServer $server, string $role): array
    {
        $response = $server->handle(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'], $this->context($role));

        return array_column($response['result']['tools'], 'name');
    }

    /**
     * @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function raw(McpServer $server, string $tool, array $arguments, string $role): array
    {
        $response = $server->handle([
            'jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call',
            'params' => ['name' => $tool, 'arguments' => $arguments],
        ], $this->context($role));

        return $response['result'];
    }

    /**
     * @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function call(string $tool, array $arguments, string $role = 'admin'): array
    {
        $result = $this->raw($this->server(true), $tool, $arguments, $role);
        self::assertFalse($result['isError'] ?? false, $result['content'][0]['text']);

        return json_decode($result['content'][0]['text'], true, 512, JSON_THROW_ON_ERROR);
    }

    /**
     * @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function error(string $tool, array $arguments): array
    {
        $result = $this->raw($this->server(true), $tool, $arguments, 'admin');
        self::assertTrue($result['isError'] ?? false);

        return json_decode($result['content'][0]['text'], true, 512, JSON_THROW_ON_ERROR);
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private static function module(array $data, string $id): array
    {
        return array_column($data['modules'], null, 'id')[$id];
    }
}
