<?php

declare(strict_types=1);

namespace Tests\Mcp\Journal;

use App\Mcp\Journal\SiteJournal;
use App\Mcp\McpContext;
use App\Repository\SiteJournalRepository;
use App\Service\LogService;
use PDO;
use PHPUnit\Framework\TestCase;
use Tests\Support\McpSqliteFixture;

final class SiteJournalTest extends TestCase
{
    private PDO $pdo;
    private SiteJournal $journal;

    protected function setUp(): void
    {
        $this->pdo = McpSqliteFixture::pdo();
        $this->journal = new SiteJournal(new SiteJournalRepository($this->pdo), $this->createMock(LogService::class));
    }

    private function context(): McpContext
    {
        return new McpContext(3, 'admin', 'admin', ['iot.read', 'iot.control'], 'client');
    }

    public function testSettingIsRecordedAndReadBackForItsFamily(): void
    {
        self::assertTrue($this->journal->recordSetting($this->context(), 'cam-n3pp', "wbMode : 0 → 2\n(teinte verte)"));

        $rows = $this->journal->during(time() - 60, time() + 60, ['cam-n3pp']);
        self::assertCount(1, $rows);
        self::assertSame('wbMode : 0 → 2 (teinte verte)', $rows[0]['text']);
        self::assertSame('reglage', $rows[0]['kind']);
        self::assertSame([], $this->journal->during(time() - 60, time() + 60, ['cam-ffp3']));
    }

    public function testUnknownFamilyFallsBackToSiteVisibleEverywhere(): void
    {
        $this->journal->recordSetting($this->context(), 'inconnue', 'réglage général');

        self::assertSame('site', $this->journal->during(time() - 60, time() + 60, ['ffp3'])[0]['family']);
    }

    public function testMissingTableNeverBreaksTheCaller(): void
    {
        $this->pdo->exec('DROP TABLE site_journal');

        self::assertFalse($this->journal->recordSetting($this->context(), 'site', 'x'));
        self::assertSame([], $this->journal->during(0, time(), ['ffp3']));
    }

    public function testHiddenEntryStaysInTheTable(): void
    {
        $repo = new SiteJournalRepository($this->pdo);
        $id = $repo->insert('2026-12-28 10:00:00', 'site', 'entretien', 'nettoyage', 'admin', 3);

        self::assertTrue($repo->hide($id));
        self::assertFalse($repo->hide($id));
        self::assertNull($repo->find($id));
        self::assertSame(1, (int) $this->pdo->query('SELECT COUNT(*) FROM site_journal')->fetchColumn());
    }
}
