<?php

declare(strict_types=1);

namespace Tests\Mcp\SiteAdmin;

use App\Mcp\McpConfig;
use App\Mcp\Tool;
use App\Mcp\Tools\NavPageTool;
use App\Repository\NavPageRepository;

final class NavPageToolTest extends SiteAdminToolTestCase
{
    private const NAME = 'iot_nav_page';

    private NavPageRepository $nav;

    protected function setUp(): void
    {
        parent::setUp();
        $this->nav = new NavPageRepository($this->pdo);
        $this->nav->ensureSchema();
        $this->nav->setActive('rpi-raspn3-dddd', 'Raspberry labo', '/rpi?device=raspN3-dddd', true, 'admin');
    }

    protected function tool(McpConfig $config): Tool
    {
        return new NavPageTool($config, $this->auditLogger(), $this->journal(), $this->nav);
    }

    /** @return array<string, array<string, mixed>> */
    private function pages(): array
    {
        return array_column($this->pdo->query('SELECT * FROM navPages ORDER BY page_key')->fetchAll(), null, 'page_key');
    }

    public function testInvisibleAndRefusedWithoutFlagOrAdminRole(): void
    {
        $this->assertAdminAndFlagOnly(self::NAME, ['key' => 'gallery', 'visible' => false, 'reason' => 'essai de droits'], $this->pages(...));
    }

    public function testHidesThenShowsAPageAndKeepsItsNameAddressAndOrder(): void
    {
        $before = $this->pages();
        $result = $this->callTool(self::NAME, ['key' => 'energie-test', 'visible' => false, 'reason' => 'banc démonté']);

        self::assertTrue($result['applied'], json_encode($result));
        self::assertSame([true, false], [$result['before']['visible'], $result['after']['visible']]);
        self::assertStringContainsString('/energie-test reste accessible', $result['note']);
        self::assertStringContainsString('seul le lien du menu change', $result['note']);
        self::assertNotContains('energie-test', array_column($this->nav->getActivePages(), 'key'));
        $after = $this->pages();
        self::assertSame(['Énergie (banc)', '/energie-test', 55, 'mcp:admin'], [
            $after['energie-test']['label'], $after['energie-test']['url'], $after['energie-test']['sort_order'], $after['energie-test']['updated_by'],
        ]);
        unset($before['energie-test'], $after['energie-test']);
        self::assertSame($before, $after, 'aucune autre page touchée');
        self::assertSame('site', $this->journalRows()[0]['family']);
        self::assertStringContainsString('energie-test', $this->journalRows()[0]['text']);
        self::assertSame('mcp:nav_page', $this->audits[0]['module']);

        self::assertTrue($this->callTool(self::NAME, ['key' => 'energie-test', 'visible' => true, 'reason' => 'banc remonté'])['applied']);
        self::assertContains(['key' => 'energie-test', 'label' => 'Énergie (banc)', 'url' => '/energie-test'], $this->nav->getActivePages());
    }

    public function testDryRunAndUnchangedWriteNothing(): void
    {
        $before = $this->pages();

        $dry = $this->callTool(self::NAME, ['key' => 'potager', 'visible' => false, 'reason' => 'essai à blanc', 'dry_run' => true]);
        self::assertSame([true, false, false], [$dry['dry_run'], $dry['applied'], $dry['after']['visible']]);
        self::assertTrue($this->callTool(self::NAME, ['key' => 'potager', 'visible' => true, 'reason' => 'déjà affichée'])['unchanged']);

        self::assertSame($before, $this->pages());
        self::assertSame([], $this->journalRows());
        self::assertSame([], $this->audits);
    }

    public function testRefusalsWriteNothing(): void
    {
        $this->pdo->exec("INSERT INTO navPages (page_key, label, url, active) VALUES ('sans-adresse', 'Sans adresse', '', 0)");
        $before = $this->pages();
        $cases = [
            ['page_not_allowed', ['key' => 'home', 'visible' => false]],
            ['page_not_allowed', ['key' => 'admin-users', 'visible' => false]],
            ['page_not_allowed', ['key' => 'rpi-raspn3-dddd', 'visible' => false]],
            ['page_not_allowed', ['key' => 'rpi-raspn3-dddd', 'visible' => true]],
            ['unknown_page', ['key' => 'nouvelle-page', 'visible' => true]],
            ['unknown_page', ['key' => 'HOME', 'visible' => false]],
            ['unknown_page', ['key' => 'home ', 'visible' => false]],
            ['page_incomplete', ['key' => 'sans-adresse', 'visible' => true]],
        ];
        foreach ($cases as [$code, $arguments]) {
            $result = $this->callTool(self::NAME, $arguments + ['reason' => 'essai refusé']);
            self::assertSame($code, $result['code'] ?? null, json_encode([$arguments, $result]));
        }
        self::assertStringNotContainsString('raspn3', $this->callTool(self::NAME, ['key' => 'x', 'visible' => true, 'reason' => 'essai refusé'])['error']);
        $withUrl = $this->callTool(self::NAME, ['key' => 'potager', 'visible' => true, 'url' => 'https://exemple.test', 'reason' => 'essai refusé']);
        self::assertArrayHasKey('error', $withUrl, 'adresse jamais fournie par l\'appelant');

        self::assertSame($before, $this->pages());
        self::assertSame([], $this->journalRows());
    }

    public function testNoteSaysWhatReallyChanges(): void
    {
        $note = fn (string $key): string => $this->callTool(self::NAME, ['key' => $key, 'visible' => false, 'reason' => 'lecture de la note', 'dry_run' => true])['note'];

        self::assertStringContainsString('page « Galeries »', $note('gallery-msp1'));
        self::assertStringContainsString('réglage de la caméra', $note('gallery-control-msp1'));
        self::assertStringContainsString('carte de la page d\'accueil', $note('aquaponie'));
    }

    public function testHomeCardKeysMatchTheHomeTemplate(): void
    {
        preg_match_all("/nav_states\['([^']+)'\]/", (string) file_get_contents(dirname(__DIR__, 3) . '/templates/home.twig'), $m);

        self::assertEqualsCanonicalizing(NavPageTool::HOME_CARDS, array_values(array_unique($m[1])));
    }
}
