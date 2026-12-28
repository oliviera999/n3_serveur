<?php

declare(strict_types=1);

namespace Tests\Mcp\SiteAdmin;

use App\Mcp\Confirm\ConfirmationGate;
use App\Mcp\Journal\SiteJournal;
use App\Mcp\McpConfig;
use App\Mcp\McpContext;
use App\Mcp\McpServer;
use App\Mcp\Support\ReadOnlyTransaction;
use App\Mcp\Tool;
use App\Mcp\ToolRegistry;
use App\Repository\McpConfirmRepository;
use App\Repository\SiteJournalRepository;
use App\Repository\UserRepository;
use App\Service\ControlAuditLogger;
use App\Service\LogService;
use App\Service\NotificationService;
use PDO;
use PHPUnit\Framework\TestCase;
use Tests\Support\McpSqliteFixture;
use Tests\Support\MysqlFlavouredSqlitePdo;

/**
 * Appels de bout en bout (serveur MCP → outil → base SQLite) des outils `MCP_SITE_ADMIN_ENABLED`.
 */
abstract class SiteAdminToolTestCase extends TestCase
{
    protected PDO $pdo;

    /** @var list<string> corps des e-mails de code */
    protected array $mails = [];

    /** @var list<array{module: string, action: string, target: array<string, mixed>, success: bool, reason: string|null, who: string|null}> */
    protected array $audits = [];

    protected function setUp(): void
    {
        if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
            self::markTestSkipped('Extension PDO SQLite absente.');
        }
        $this->pdo = MysqlFlavouredSqlitePdo::create();
    }

    abstract protected function tool(McpConfig $config): Tool;

    protected function auditLogger(): ControlAuditLogger
    {
        $audit = $this->createMock(ControlAuditLogger::class);
        $audit->method('logAction')->willReturnCallback(
            function ($request, string $module, string $action, array $target, bool $success, ?string $reason = null, ?string $who = null): void {
                if ($module !== 'mcp:confirm') {
                    $this->audits[] = compact('module', 'action', 'target', 'success', 'reason', 'who');
                }
            }
        );

        return $audit;
    }

    protected function journal(): SiteJournal
    {
        return new SiteJournal(new SiteJournalRepository($this->pdo), $this->createMock(LogService::class));
    }

    /** @return list<array<string, mixed>> */
    protected function journalRows(): array
    {
        return $this->pdo->query('SELECT family, kind, text FROM site_journal ORDER BY id')->fetchAll();
    }

    protected function gate(McpConfig $config): ConfirmationGate
    {
        $notifier = $this->createMock(NotificationService::class);
        $notifier->method('sendConfirmationCode')->willReturnCallback(function (string $to, string $subject, string $body): bool {
            $this->mails[] = $body;

            return true;
        });

        return new ConfirmationGate(
            $config,
            new McpConfirmRepository($this->pdo),
            $notifier,
            new UserRepository($this->pdo),
            $this->auditLogger(),
            $this->createMock(LogService::class),
        );
    }

    protected function lastCode(): string
    {
        self::assertSame(1, preg_match('/Code à usage unique[^\n]*: (\d{6})/', (string) end($this->mails), $m));

        return $m[1];
    }

    /**
     * @param array<string, mixed> $params
     * @param list<string>         $scopes
     * @return array<string, mixed>
     */
    private function request(string $method, array $params, string $role, bool $flag, array $scopes): array
    {
        $config = McpSqliteFixture::config($flag ? ['MCP_SITE_ADMIN_ENABLED' => 'true'] : ['MCP_CONTROL_ENABLED' => 'true', 'MCP_CAMERA_CONTROL_ENABLED' => 'true']);
        $server = new McpServer(
            new ToolRegistry([$this->tool($config)], $config),
            new ReadOnlyTransaction($this->pdo),
            $this->createMock(LogService::class),
            $config,
        );
        $ids = ['reader' => 1, 'operator' => 2, 'admin' => 3];
        $response = $server->handle(
            ['jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => $params],
            new McpContext($ids[$role], $role, $role, $scopes, 'client-test', null, false, $role . '@example.test')
        );
        self::assertIsArray($response);

        return $response;
    }

    /**
     * @param array<string, mixed> $arguments
     * @param list<string>         $scopes
     * @return array<string, mixed> données de la réponse, ou `error` / `code`
     */
    protected function callTool(string $name, array $arguments, string $role = 'admin', bool $flag = true, array $scopes = ['iot.read', 'iot.control']): array
    {
        $response = $this->request('tools/call', ['name' => $name, 'arguments' => $arguments], $role, $flag, $scopes);
        if (isset($response['error'])) {
            return ['protocol_error' => $response['error']['message']];
        }

        return (array) json_decode((string) $response['result']['content'][0]['text'], true, 512, JSON_THROW_ON_ERROR);
    }

    /** @return list<string> */
    protected function visibleTools(string $role, bool $flag): array
    {
        $response = $this->request('tools/list', [], $role, $flag, ['iot.read', 'iot.control']);

        return array_column($response['result']['tools'], 'name');
    }

    /**
     * Outil invisible et refusé sans drapeau, au lecteur et à l'opérateur ; `$unchanged` reste identique.
     *
     * @param array<string, mixed> $arguments appel valide pour un admin
     * @param callable(): mixed    $state
     */
    protected function assertAdminAndFlagOnly(string $name, array $arguments, callable $state): void
    {
        $before = $state();
        self::assertSame([$name], $this->visibleTools('admin', true));
        foreach ([['admin', false], ['operator', true], ['reader', true]] as [$role, $flag]) {
            self::assertSame([], $this->visibleTools($role, $flag), $role);
            $result = $this->callTool($name, $arguments, $role, $flag);
            self::assertTrue(isset($result['protocol_error']) || isset($result['error']), $role . ' : ' . json_encode($result));
        }
        try {
            $this->callTool($name, $arguments, 'admin', true, ['iot.read']);
            self::fail('scope iot.control exigé');
        } catch (\App\Mcp\InsufficientScopeException) {
            // attendu
        }
        self::assertSame($before, $state());
        self::assertSame([], $this->audits);
        self::assertSame([], $this->journalRows());
    }
}
