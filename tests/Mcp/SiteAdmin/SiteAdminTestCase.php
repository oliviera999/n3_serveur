<?php

declare(strict_types=1);

namespace Tests\Mcp\SiteAdmin;

use App\Config\TableConfig;
use App\Mcp\Confirm\ConfirmationGate;
use App\Mcp\InsufficientScopeException;
use App\Mcp\Journal\SiteJournal;
use App\Mcp\McpContext;
use App\Mcp\McpServer;
use App\Mcp\Support\NotificationPolicyReader;
use App\Mcp\Support\ReadOnlyTransaction;
use App\Mcp\ToolRegistry;
use App\Mcp\Tools\NotificationPolicyTool;
use App\Mcp\Tools\SiteConfigTool;
use App\Mcp\Tools\SiteSettingTool;
use App\Repository\IotDeviceRepository;
use App\Repository\McpConfirmRepository;
use App\Repository\NavPageRepository;
use App\Repository\NotificationPolicyRepository;
use App\Repository\ServerSettingsRepository;
use App\Repository\SiteJournalRepository;
use App\Repository\UserRepository;
use App\Service\ControlAuditLogger;
use App\Service\GalleryTrashService;
use App\Service\LogService;
use App\Service\NotificationPolicySaveService;
use App\Service\NotificationService;
use App\Service\OperationalSettingsService;
use PDO;
use PHPUnit\Framework\TestCase;
use Tests\Support\McpSqliteFixture;

/**
 * Appels JSON-RPC complets (droits, schéma, transaction de lecture) sur la base SQLite du fixture.
 */
abstract class SiteAdminTestCase extends TestCase
{
    protected const EMAIL = 'prive@example.test';

    protected PDO $pdo;
    protected OperationalSettingsService $settings;
    protected NotificationPolicyRepository $policies;

    /** @var list<string> corps des e-mails de code envoyés */
    protected array $mails = [];

    /** @var list<array{module: string, action: string, success: bool, who: string|null}> */
    protected array $audit = [];

    /** @var array<string, int> */
    protected array $trashed = ['msp1' => 0, 'n3pp' => 3, 'ffp3' => 2];

    /** @var array<string, mixed> */
    private array $savedEnv = [];

    protected function setUp(): void
    {
        foreach (['NOTIF_MODE', 'NOTIF_DISABLED_CATEGORIES', 'GALLERY_NIGHT_LUMA', 'AQUA_LOW_LEVEL_THRESHOLD', 'MSP_FROST_ALERT_THRESHOLD_C', 'GALLERY_NORMALIZE_ENABLED'] as $key) {
            $this->savedEnv[$key] = $_ENV[$key] ?? null;
            unset($_ENV[$key]);
        }
        $this->pdo = McpSqliteFixture::pdo();
        $this->pdo->sqliteCreateFunction('NOW', static fn (): string => date('Y-m-d H:i:s'), 0);
        McpSqliteFixture::seedAllOutputs($this->pdo);
        $this->pdo->exec('CREATE TABLE serverSettings (setting_key TEXT PRIMARY KEY, setting_value TEXT NOT NULL, updated_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_by TEXT)');
        foreach ([5, 6, 7] as $i => $board) {
            $table = 'UploadPhoto' . ($i + 1) . 'Outputs';
            $this->pdo->exec("CREATE TABLE {$table} (id INTEGER PRIMARY KEY AUTOINCREMENT, board INTEGER NOT NULL, gpio INTEGER NOT NULL, name TEXT, state TEXT, requestTime TEXT)");
            foreach ([[102, 'mail', self::EMAIL], [103, 'mailNotif', 'important'], [107, 'notifMode', 'important'], [108, 'notifCategories', '']] as [$gpio, $name, $state]) {
                $this->pdo->prepare("INSERT INTO {$table} (board, gpio, name, state) VALUES (?, ?, ?, ?)")->execute([$board, $gpio, $name, $state]);
            }
        }
        $db = new UpsertSqlitePdo($this->pdo);
        $this->settings = new OperationalSettingsService(new ServerSettingsRepository($db));
        $this->policies = new NotificationPolicyRepository($db);
    }

    protected function tearDown(): void
    {
        foreach ($this->savedEnv as $key => $value) {
            if ($value === null) {
                unset($_ENV[$key]);
            } else {
                $_ENV[$key] = $value;
            }
        }
        TableConfig::resetRequestEnvironment();
    }

    /**
     * @param array<string, mixed> $arguments
     * @param list<string> $scopes
     * @return array<string, mixed> contenu JSON de la réponse (`error` + `code` en cas de refus)
     */
    protected function callTool(string $tool, array $arguments, string $role = 'admin', bool $flag = true, array $scopes = ['iot.read', 'iot.control']): array
    {
        $response = $this->server($flag)->handle(
            ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $tool, 'arguments' => $arguments]],
            $this->context($role, $scopes)
        );

        return json_decode((string) $response['result']['content'][0]['text'], true, 512, JSON_THROW_ON_ERROR);
    }

    /**
     * @return list<string>
     */
    protected function visibleTools(string $role, bool $flag): array
    {
        $response = $this->server($flag)->handle(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'], $this->context($role, ['iot.read', 'iot.control']));

        return array_column($response['result']['tools'], 'name');
    }

    /** Droits communs aux outils d'écriture : sans drapeau, lecteur, opérateur, jeton sans `iot.control`. */
    protected function assertWriteToolIsRestricted(string $tool, array $arguments): void
    {
        $before = $this->dump();
        self::assertContains($tool, $this->visibleTools('admin', true));
        foreach ([['admin', false], ['reader', true], ['operator', true]] as [$role, $flag]) {
            self::assertNotContains($tool, $this->visibleTools($role, $flag));
            self::assertSame('forbidden', $this->callTool($tool, $arguments, $role, $flag)['code'] ?? null);
        }
        try {
            $this->callTool($tool, $arguments, 'admin', true, ['iot.read']);
            self::fail('Jeton sans iot.control accepté');
        } catch (InsufficientScopeException) {
        }
        self::assertSame($before, $this->dump());
        self::assertSame([], $this->mails);
    }

    /**
     * Rappelle l'outil avec le code reçu dans le dernier e-mail.
     *
     * @param array<string, mixed> $arguments
     * @param array<string, mixed> $pending
     * @return array<string, mixed>
     */
    protected function confirm(string $tool, array $arguments, array $pending): array
    {
        self::assertTrue($pending['confirmation_required'] ?? false, (string) json_encode($pending));
        self::assertSame(1, preg_match('/Code à usage unique[^\n]*: (\d{6})/', (string) end($this->mails), $m));

        return $this->callTool($tool, $arguments + ['confirmation_id' => $pending['confirmation_id'], 'confirmation_code' => $m[1]]);
    }

    /** Contenu de toutes les tables que ces outils peuvent toucher. */
    protected function dump(): string
    {
        $out = [];
        foreach ([...McpSqliteFixture::OUTPUT_TABLES, 'UploadPhoto1Outputs', 'UploadPhoto2Outputs', 'UploadPhoto3Outputs', 'serverSettings', 'site_journal', 'mcp_confirmations'] as $table) {
            $out[$table] = $this->pdo->query("SELECT * FROM {$table}")->fetchAll();
        }

        return (string) json_encode($out);
    }

    /**
     * @return list<array<string, mixed>>
     */
    protected function journal(): array
    {
        return $this->pdo->query('SELECT family, kind, text, author FROM site_journal')->fetchAll();
    }

    /**
     * @param list<string> $scopes
     */
    private function context(string $role, array $scopes): McpContext
    {
        return new McpContext(['reader' => 1, 'operator' => 2, 'admin' => 3][$role], $role, $role, $scopes, 'client-test', null, false, $role . '@example.test');
    }

    private function server(bool $flag): McpServer
    {
        $config = McpSqliteFixture::config($flag ? ['MCP_SITE_ADMIN_ENABLED' => 'true'] : ['MCP_CONTROL_ENABLED' => 'true']);
        $logger = $this->createMock(LogService::class);
        $audit = $this->createMock(ControlAuditLogger::class);
        $audit->method('logAction')->willReturnCallback(
            function ($request, string $module, string $action, array $target, bool $success, ?string $reason = null, ?string $who = null): void {
                $this->audit[] = ['module' => $module, 'action' => $action, 'success' => $success, 'who' => $who];
            }
        );
        $notifier = $this->createMock(NotificationService::class);
        $notifier->method('sendConfirmationCode')->willReturnCallback(function (string $to, string $subject, string $body): bool {
            $this->mails[] = $body;

            return true;
        });
        $trash = $this->createMock(GalleryTrashService::class);
        $trash->method('countAllTrashed')->willReturn($this->trashed);

        $gate = new ConfirmationGate($config, new McpConfirmRepository($this->pdo), $notifier, new UserRepository($this->pdo), $audit, $logger);
        $journal = new SiteJournal(new SiteJournalRepository($this->pdo), $logger);
        $reader = new NotificationPolicyReader($this->policies, $this->settings);
        $tools = [
            new SiteConfigTool($config, $this->settings, $reader, new IotDeviceRepository($this->pdo), new NavPageRepository($this->pdo), $trash, $logger),
            new SiteSettingTool($config, $audit, $journal, $this->settings, $gate),
            new NotificationPolicyTool($config, $audit, $journal, $reader, new NotificationPolicySaveService($this->policies), $gate),
        ];

        return new McpServer(new ToolRegistry($tools, $config), new ReadOnlyTransaction($this->pdo), $logger, $config);
    }
}
