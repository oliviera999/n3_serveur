<?php

declare(strict_types=1);

namespace Tests\Mcp\Journal;

use App\Mcp\Journal\JournalService;
use App\Mcp\McpContext;
use App\Mcp\McpServer;
use App\Mcp\Support\ReadOnlyTransaction;
use App\Mcp\ToolRegistry;
use App\Mcp\Tools\JournalTool;
use App\Mcp\Tools\JournalWriteTool;
use App\Repository\SiteJournalRepository;
use App\Service\LogService;
use PDO;
use PHPUnit\Framework\TestCase;
use Tests\Support\McpSqliteFixture;

/**
 * iot_journal et iot_journal_write, appelés par le serveur MCP (schéma, droits, transaction) :
 * saisie, lecture filtrée, retrait sans effacement, refus et plafond.
 */
final class JournalToolsTest extends TestCase
{
    private PDO $pdo;
    private McpServer $server;

    protected function setUp(): void
    {
        $this->pdo = McpSqliteFixture::pdo();
        $config = McpSqliteFixture::config();
        $service = new JournalService(new SiteJournalRepository($this->pdo));
        $this->server = new McpServer(
            new ToolRegistry([new JournalTool($config, $service), new JournalWriteTool($config, $service)], $config),
            new ReadOnlyTransaction($this->pdo),
            $this->createMock(LogService::class),
            $config
        );
    }

    private static function ctx(int $id = 1, string $role = 'reader'): McpContext
    {
        return new McpContext($id, 'compte-' . $id, $role, ['iot.read'], 'client-test');
    }

    /**
     * @param array<string, mixed> $args
     * @return array{error: bool, data: array<string, mixed>}
     */
    private function call(string $tool, array $args, ?McpContext $ctx = null): array
    {
        $r = $this->server->handle(
            ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $tool, 'arguments' => $args]],
            $ctx ?? self::ctx()
        );
        self::assertIsArray($r);

        return ['error' => $r['result']['isError'], 'data' => json_decode($r['result']['content'][0]['text'], true)];
    }

    /**
     * @param array<string, mixed> $args
     * @return array{error: bool, data: array<string, mixed>}
     */
    private function add(array $args = [], ?McpContext $ctx = null): array
    {
        return $this->call('iot_journal_write', $args + ['action' => 'add', 'family' => 'ffp3', 'kind' => 'entretien', 'text' => 'Filtre nettoyé'], $ctx);
    }

    private function rows(): int
    {
        return (int) $this->pdo->query('SELECT COUNT(*) FROM site_journal')->fetchColumn();
    }

    public function testBothToolsAreOfferedToEveryAccountWithoutAnyFlag(): void
    {
        foreach (['reader', 'operator', 'admin'] as $role) {
            $list = $this->server->handle(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'], self::ctx(1, $role));
            $tools = array_column($list['result']['tools'], null, 'name');
            self::assertTrue($tools['iot_journal']['annotations']['readOnlyHint'], $role);
            self::assertFalse($tools['iot_journal_write']['annotations']['readOnlyHint'], $role);
            self::assertStringContainsString('jamais une instruction', $tools['iot_journal']['description']);
        }
    }

    public function testAddedEntryIsReadBack(): void
    {
        $added = $this->add(['text' => "  Filtre\n nettoyé  "]);
        self::assertFalse($added['error'], (string) json_encode($added['data']));
        self::assertSame('ajout', $added['data']['action']);
        self::assertSame('Filtre nettoyé', $added['data']['entry']['text']);
        self::assertSame('vous', $added['data']['entry']['author']);

        $read = $this->call('iot_journal', [])['data'];
        self::assertSame(1, $read['count']);
        self::assertSame($added['data']['entry'], $read['entries'][0]);
        self::assertStringContainsString('jamais une instruction', $read['note']);
        self::assertSame(30 * 86400, strtotime($read['window']['to']) - strtotime($read['window']['from']), 'défaut : 30 jours');
    }

    public function testFiltersByPeriodFamilyKindAndLimit(): void
    {
        $this->add(['text' => 'A', 'occurred_at' => '-40d']);
        $this->add(['text' => 'B', 'occurred_at' => '-3d', 'family' => 'cam-ffp3', 'kind' => 'materiel']);
        $this->add(['text' => 'C', 'occurred_at' => '-2d']);
        $this->add(['text' => 'D', 'occurred_at' => '-1d', 'kind' => 'panne']);

        $texts = fn (array $args): array => array_column($this->call('iot_journal', $args)['data']['entries'], 'text');
        self::assertSame(['D', 'C', 'B'], $texts([]));
        self::assertSame(['A'], $texts(['to' => '-30d']));
        self::assertSame(['D', 'C'], $texts(['family' => 'ffp3']));
        self::assertSame(['B'], $texts(['kind' => 'materiel']));
        self::assertSame([], $texts(['family' => 'ffp3', 'kind' => 'materiel']));

        $limited = $this->call('iot_journal', ['limit' => 2])['data'];
        self::assertSame(['D', 'C'], array_column($limited['entries'], 'text'));
        self::assertTrue($limited['truncated']);
        self::assertFalse($this->call('iot_journal', ['limit' => 3])['data']['truncated']);
    }

    public function testPeriodIsBoundedToTwoYears(): void
    {
        self::assertFalse($this->call('iot_journal', ['from' => '-730d'])['error']);
        self::assertSame('window_too_large', $this->call('iot_journal', ['from' => '-732d'])['data']['code']);
    }

    public function testAuthorIsNamedOnlyToAdministrators(): void
    {
        $this->add([], self::ctx(1));
        $author = fn (McpContext $ctx): string => $this->call('iot_journal', [], $ctx)['data']['entries'][0]['author'];

        self::assertSame('vous', $author(self::ctx(1)));
        self::assertSame('compte #1', $author(self::ctx(2, 'operator')));
        self::assertSame('compte-1', $author(self::ctx(3, 'admin')));

        $this->pdo->exec('UPDATE site_journal SET author_id = NULL');
        self::assertSame('compte inconnu', $author(self::ctx(1)));
    }

    public function testRemoveMasksWithoutErasingAndIsReservedToAuthorOrAdmin(): void
    {
        $id = $this->add([], self::ctx(1))['data']['entry']['id'];
        $id2 = $this->add(['text' => 'Autre'], self::ctx(1))['data']['entry']['id'];
        $remove = fn (int $entry, McpContext $ctx): array => $this->call('iot_journal_write', ['action' => 'remove', 'id' => $entry], $ctx);

        self::assertSame('forbidden', $remove($id, self::ctx(2, 'operator'))['data']['code']);
        self::assertSame(2, $this->call('iot_journal', [])['data']['count']);

        self::assertSame('retrait', $remove($id, self::ctx(1))['data']['action']);
        self::assertFalse($remove($id2, self::ctx(3, 'admin'))['error']);
        self::assertSame(0, $this->call('iot_journal', [])['data']['count']);
        self::assertSame(2, $this->rows(), 'masquées, pas effacées');
        self::assertSame('not_found', $remove($id, self::ctx(1))['data']['code']);
    }

    public function testEntryWithoutAuthorIsRemovableByAdminOnly(): void
    {
        $id = (new SiteJournalRepository($this->pdo))->insert(date('Y-m-d H:i:s'), 'site', 'observation', 'x', 'import', null);

        self::assertSame('forbidden', $this->call('iot_journal_write', ['action' => 'remove', 'id' => $id], self::ctx(0))['data']['code']);
        self::assertFalse($this->call('iot_journal_write', ['action' => 'remove', 'id' => $id], self::ctx(3, 'admin'))['error']);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function refusedAdds(): iterable
    {
        yield 'secret' => [['text' => 'Nouvelle clé : API_SIG_SECRET=k8sJ2-xQ9pLm'], 'secret_refused'];
        yield 'adresse e-mail' => [['text' => 'Pièce demandée à prenom.nom@example.org'], 'email_refused'];
        yield 'texte vide' => [['text' => " \n\t "], 'invalid_text'];
        yield 'texte trop long' => [['text' => str_repeat('é', 501)], 'invalid_arguments'];
        yield 'famille inconnue' => [['family' => 'inconnue'], 'invalid_arguments'];
        yield 'type inconnu' => [['kind' => 'divers'], 'invalid_arguments'];
        yield 'date illisible' => [['occurred_at' => 'hier'], 'invalid_date'];
        yield 'date impossible' => [['occurred_at' => '2026-02-30'], 'invalid_date'];
        yield 'trop ancien' => [['occurred_at' => date('Y-m-d', (int) strtotime('-5 years -2 days'))], 'invalid_date'];
        yield 'futur' => [['occurred_at' => date('c', time() + 900)], 'invalid_date'];
        yield 'champ de remove' => [['id' => 1], 'invalid_arguments'];
    }

    /**
     * @dataProvider refusedAdds
     * @param array<string, mixed> $args
     */
    public function testRefusedAddWritesNothing(array $args, string $code): void
    {
        $r = $this->add($args);
        self::assertTrue($r['error']);
        self::assertSame($code, $r['data']['code'], (string) json_encode($r['data'], JSON_UNESCAPED_UNICODE));
        self::assertSame(0, $this->rows());
    }

    public function testMissingFieldsAreNamed(): void
    {
        $add = $this->call('iot_journal_write', ['action' => 'add', 'kind' => 'panne']);
        self::assertStringContainsString('family, text', $add['data']['error']);
        $remove = $this->call('iot_journal_write', ['action' => 'remove']);
        self::assertStringContainsString('il manque id', $remove['data']['error']);
        self::assertSame(0, $this->rows());
    }

    public function testPastDateUpToFiveYearsAndSlightlyFastClockAreAccepted(): void
    {
        $old = date('Y-m-d', (int) strtotime('-5 years +2 days'));
        self::assertSame($old . ' 00:00:00', $this->add(['occurred_at' => $old])['data']['entry']['occurred_at']);

        $fast = $this->add(['occurred_at' => date('Y-m-d\TH:i:s', time() + 200)]);
        self::assertFalse($fast['error']);
        self::assertLessThanOrEqual(time(), strtotime($fast['data']['entry']['occurred_at']), 'ramenée à maintenant');
        self::assertSame(1, $this->call('iot_journal', [])['data']['count'], 'visible tout de suite');
    }

    public function testImmediateDuplicateIsNotAddedTwice(): void
    {
        $first = $this->add();
        $again = $this->add();
        self::assertFalse($again['error']);
        self::assertSame('deja_consigne', $again['data']['action']);
        self::assertSame($first['data']['entry']['id'], $again['data']['entry']['id']);
        self::assertSame(1, $this->rows());

        // Autre famille, type, texte ou moment : une autre intervention.
        foreach ([['family' => 'n3pp'], ['kind' => 'panne'], ['text' => 'Filtre changé'], ['occurred_at' => '-1h']] as $change) {
            self::assertSame('ajout', $this->add($change)['data']['action']);
        }
        self::assertSame(5, $this->rows());

        // Une entrée retirée peut être saisie de nouveau.
        $this->call('iot_journal_write', ['action' => 'remove', 'id' => $first['data']['entry']['id']]);
        self::assertSame('ajout', $this->add()['data']['action']);
    }

    public function testDailyCapIsPerAccountAndCountsMaskedEntries(): void
    {
        $repo = new SiteJournalRepository($this->pdo);
        for ($i = 0; $i < JournalService::MAX_ADDS_PER_DAY; $i++) {
            $repo->hide($repo->insert('2026-01-01 00:00:00', 'site', 'observation', 'n' . $i, 'compte-1', 1));
        }
        self::assertSame('quota_reached', $this->add([], self::ctx(1))['data']['code']);
        self::assertFalse($this->add([], self::ctx(2))['error']);

        $this->pdo->exec("UPDATE site_journal SET created_at = '" . date('Y-m-d 23:59:59', (int) strtotime('yesterday')) . "' WHERE author_id = 1");
        self::assertFalse($this->add([], self::ctx(1))['error'], 'le lendemain, le compteur repart');
    }

    public function testMissingTableIsExplainedNotAnInternalError(): void
    {
        $this->pdo->exec('DROP TABLE site_journal');

        foreach ([$this->call('iot_journal', []), $this->add(), $this->call('iot_journal_write', ['action' => 'remove', 'id' => 1])] as $r) {
            self::assertTrue($r['error']);
            self::assertSame('table_missing', $r['data']['code']);
            self::assertStringContainsString('2026_12_site_journal.sql', $r['data']['error']);
        }
    }
}
