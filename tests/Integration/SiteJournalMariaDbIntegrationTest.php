<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Config\TableConfig;
use App\Mcp\Journal\JournalService;
use App\Mcp\Journal\SiteJournal;
use App\Mcp\McpContext;
use App\Mcp\McpServer;
use App\Mcp\Sql\MigrationCatalog;
use App\Mcp\Sql\MigrationRunner;
use App\Mcp\Sql\SchemaReader;
use App\Mcp\Support\ReadOnlyTransaction;
use App\Mcp\ToolRegistry;
use App\Mcp\Tools\JournalTool;
use App\Mcp\Tools\JournalWriteTool;
use App\Repository\SiteJournalRepository;
use App\Service\LogService;
use PDO;
use PHPUnit\Framework\Attributes\BackupGlobals;
use Tests\Support\McpSqliteFixture;

/**
 * Intégration MariaDB/MySQL du journal des interventions, sur la VRAIE migration
 * (migrations/2026_12_site_journal.sql).
 *
 * Prouve ce que SQLite ne peut pas : migration acceptée, rejouable et reconnue « additive » par
 * iot_migrate / le CRON, colonnes et index réels, accents, lecture en transaction READ ONLY.
 * Données isolées : textes « mcp-it … », comptes 91001 et 91002. Une table créée par le test est
 * supprimée à la fin ; une table déjà présente est conservée.
 */
#[BackupGlobals(false)]
final class SiteJournalMariaDbIntegrationTest extends IntegrationDbTestCase
{
    private const MIGRATION = '2026_12_site_journal.sql';

    private PDO $pdo;
    private bool $createdHere = false;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pdo = $this->createPdoOrSkip();
        $this->pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $this->createdHere = !(new SchemaReader($this->pdo))->tableExists('site_journal');
    }

    protected function tearDown(): void
    {
        if (isset($this->pdo)) {
            if ($this->createdHere) {
                $this->pdo->exec('DROP TABLE IF EXISTS site_journal');
            } else {
                $this->pdo->exec("DELETE FROM site_journal WHERE text LIKE 'mcp-it%'");
            }
        }
        TableConfig::resetRequestEnvironment();
        parent::tearDown();
    }

    private function applyTwice(): void
    {
        $sql = (string) file_get_contents(__DIR__ . '/../../migrations/' . self::MIGRATION);
        $this->pdo->exec($sql);
        $this->pdo->exec($sql);
    }

    public function testMigrationIsAdditiveAndReplayable(): void
    {
        $schema = new SchemaReader($this->pdo);
        $catalog = new MigrationCatalog(__DIR__ . '/../../migrations', $schema);
        $before = $catalog->inspect(self::MIGRATION);
        self::assertTrue($before['additive_only']);
        self::assertNull(MigrationRunner::blocker($before), 'applicable seule par le CRON');
        self::assertSame($this->createdHere ? MigrationCatalog::ST_PENDING : MigrationCatalog::ST_APPLIED, $before['status']);

        $applied = (new MigrationRunner($this->pdo, $schema, $catalog))->apply(self::MIGRATION);
        self::assertTrue($applied['ok'], (string) json_encode($applied));
        self::assertSame(MigrationCatalog::ST_APPLIED, $applied['status_after']);

        $repo = new SiteJournalRepository($this->pdo);
        $id = $repo->insert('2026-11-06 10:00:00', 'site', 'entretien', 'mcp-it conservée', 'it-a', 91001);
        $this->applyTwice();
        self::assertNotNull($repo->find($id), 'rejouer la migration ne perd aucune entrée');

        $schema->forget();
        foreach (['id', 'occurred_at', 'family', 'kind', 'text', 'author', 'author_id', 'created_at', 'deleted_at'] as $column) {
            self::assertTrue($schema->columnExists('site_journal', $column), $column);
        }
        $indexes = array_column($schema->indexes('site_journal'), 'name');
        self::assertContains('idx_site_journal_time', $indexes);
        self::assertContains('idx_site_journal_family', $indexes);
    }

    public function testVocabularyAndLongestTextFitTheColumns(): void
    {
        $this->applyTwice();
        $repo = new SiteJournalRepository($this->pdo);
        $text = mb_substr('mcp-it ' . str_repeat('é🌱', 400), 0, SiteJournal::MAX_TEXT);
        foreach (SiteJournal::FAMILIES as $family) {
            foreach (SiteJournal::KINDS as $kind) {
                $row = $repo->find($repo->insert('2026-11-06 10:00:00', $family, $kind, $text, str_repeat('a', 64), 91001));
                self::assertSame([$family, $kind, $text], [$row['family'], $row['kind'], $row['text']]);
            }
        }
    }

    public function testToolsRoundTripOnRealSchema(): void
    {
        $this->applyTwice();
        $config = McpSqliteFixture::config();
        $service = new JournalService(new SiteJournalRepository($this->pdo));
        $server = new McpServer(
            new ToolRegistry([new JournalTool($config, $service), new JournalWriteTool($config, $service)], $config),
            new ReadOnlyTransaction($this->pdo),
            $this->createMock(LogService::class),
            $config
        );
        $alice = new McpContext(91001, 'it-a', 'reader', ['iot.read'], 'mcp-it');
        $bob = new McpContext(91002, 'it-b', 'operator', ['iot.read'], 'mcp-it');
        $call = static function (string $tool, array $args, McpContext $ctx) use ($server): array {
            $r = $server->handle(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $tool, 'arguments' => $args]], $ctx);

            return json_decode($r['result']['content'][0]['text'], true);
        };
        $entry = ['action' => 'add', 'family' => 'cam-n3pp', 'kind' => 'materiel', 'text' => 'mcp-it Caméra déplacée 🌱', 'occurred_at' => '-3h'];

        $added = $call('iot_journal_write', $entry, $alice);
        self::assertSame('ajout', $added['action'] ?? null, (string) json_encode($added));
        self::assertSame('deja_consigne', $call('iot_journal_write', $entry, $alice)['action']);
        $id = $added['entry']['id'];

        $mine = static fn (array $read): array => array_values(array_filter($read['entries'], static fn (array $e): bool => $e['id'] === $id));
        $seen = $mine($call('iot_journal', ['family' => 'cam-n3pp', 'kind' => 'materiel'], $bob));
        self::assertSame('mcp-it Caméra déplacée 🌱', $seen[0]['text']);
        self::assertSame('compte #91001', $seen[0]['author']);

        self::assertSame('forbidden', $call('iot_journal_write', ['action' => 'remove', 'id' => $id], $bob)['code']);
        self::assertSame('retrait', $call('iot_journal_write', ['action' => 'remove', 'id' => $id], $alice)['action']);
        self::assertSame([], $mine($call('iot_journal', [], $alice)));
        self::assertNotNull($this->pdo->query('SELECT deleted_at FROM site_journal WHERE id = ' . (int) $id)->fetchColumn(), 'masquée, pas effacée');
        self::assertFalse($this->pdo->inTransaction());
    }
}
