<?php

declare(strict_types=1);

namespace Tests\Mcp\SiteAdmin;

use App\Mcp\McpConfig;
use App\Mcp\Tool;
use App\Mcp\Tools\DeviceRegistryTool;
use App\Repository\IotDeviceRepository;
use App\Repository\NavPageRepository;
use App\Service\DeviceRegistryService;

final class DeviceRegistryToolTest extends SiteAdminToolTestCase
{
    private const NAME = 'iot_device_registry';
    /** Raspberry fictif. */
    private const PI = 'n3-rpi-raspn3-dddd';

    private IotDeviceRepository $devices;
    private NavPageRepository $nav;

    protected function setUp(): void
    {
        parent::setUp();
        $this->devices = new IotDeviceRepository($this->pdo);
        $this->nav = new NavPageRepository($this->pdo);
        $this->nav->ensureSchema();
        $this->devices->upsert([
            'device_id' => self::PI, 'family' => 'rpi', 'board' => 'raspN3-dddd', 'label' => 'Raspberry labo', 'env' => 'prod',
            'page_key' => 'rpi-raspn3-dddd', 'page_url' => '/rpi?device=raspN3-dddd', 'live_module_id' => self::PI,
            'live_health_url' => '/rpi/api/realtime/system/health?device=raspN3-dddd', 'active' => true, 'sort_order' => 1000,
            'notes' => 'Labo', 'updated_by' => 'admin',
        ]);
    }

    protected function tool(McpConfig $config): Tool
    {
        return new DeviceRegistryTool(
            $config,
            $this->auditLogger(),
            $this->journal(),
            $this->devices,
            new DeviceRegistryService($this->devices, $this->nav),
            $this->gate($config),
        );
    }

    /** @return array<string, mixed> */
    private function row(string $id): array
    {
        $row = $this->devices->findByDeviceId($id);
        self::assertNotNull($row);

        return $row;
    }

    /** @return list<array<string, mixed>> */
    private function snapshot(): array
    {
        return [
            ...$this->pdo->query('SELECT * FROM iotDevices ORDER BY device_id')->fetchAll(),
            ...$this->pdo->query('SELECT * FROM navPages ORDER BY page_key')->fetchAll(),
        ];
    }

    public function testInvisibleAndRefusedWithoutFlagOrAdminRole(): void
    {
        $this->assertAdminAndFlagOnly(self::NAME, ['device_id' => 'n3-msp-01', 'label' => 'X', 'reason' => 'essai de droits'], $this->snapshot(...));
    }

    public function testOnlyRequestedFieldsChange(): void
    {
        $before = $this->row('n3-msp-01');
        $others = array_values(array_filter($this->snapshot(), static fn (array $r): bool => ($r['device_id'] ?? '') !== 'n3-msp-01'));

        $result = $this->callTool(self::NAME, ['device_id' => 'n3-msp-01', 'label' => ' Station météo ', 'sort_order' => 5, 'reason' => 'nom plus clair']);

        self::assertTrue($result['applied'], json_encode($result));
        self::assertSame('Potager (MSP1 prod)', $result['before']['label']);
        self::assertSame('Station météo', $result['after']['label']);
        $after = $this->row('n3-msp-01');
        self::assertSame('mcp:admin', $after['updated_by']);
        self::assertSame(
            ['label' => 'Station météo', 'sort_order' => 5, 'updated_by' => 'mcp:admin'] + $before,
            ['label' => $after['label'], 'sort_order' => $after['sort_order'], 'updated_by' => $after['updated_by']] + $after
        );
        self::assertSame($others, array_values(array_filter($this->snapshot(), static fn (array $r): bool => ($r['device_id'] ?? '') !== 'n3-msp-01')));

        self::assertCount(1, $this->audits);
        self::assertSame('mcp:device_registry', $this->audits[0]['module']);
        self::assertSame('mcp:admin', $this->audits[0]['who']);
        self::assertSame('msp1', $this->journalRows()[0]['family']);
        self::assertStringContainsString('n3-msp-01', $this->journalRows()[0]['text']);
        self::assertSame([], $this->mails);
    }

    public function testDryRunWritesNothing(): void
    {
        $before = $this->snapshot();
        $result = $this->callTool(self::NAME, ['device_id' => self::PI, 'active' => false, 'notes' => '', 'admin_only' => true, 'reason' => 'essai à blanc', 'dry_run' => true]);

        self::assertTrue($result['dry_run']);
        self::assertFalse($result['applied']);
        self::assertSame([true, 'Labo', false], [$result['before']['active'], $result['before']['notes'], $result['before']['admin_only']]);
        self::assertSame([false, null, true], [$result['after']['active'], $result['after']['notes'], $result['after']['admin_only']]);
        self::assertFalse($result['confirmation_required']);
        self::assertSame($before, $this->snapshot());
        self::assertSame([], $this->journalRows());
        self::assertSame([], $this->audits);
    }

    public function testInvalidArgumentsWriteNothing(): void
    {
        $before = $this->snapshot();
        $base = ['device_id' => 'n3-msp-01', 'active' => false, 'reason' => 'essai invalide'];
        $cases = [
            ['device_id' => 'n3-inconnu', 'reason' => 'essai invalide', 'active' => false],
            ['device_id' => 'n3-msp-01', 'reason' => 'essai invalide'],
            $base + ['label' => '   '],
            $base + ['label' => str_repeat('a', 129)],
            $base + ['notes' => str_repeat('a', 256)],
            $base + ['sort_order' => -1],
            $base + ['family' => 'rpi'],
            $base + ['env' => 'test'],
            $base + ['board' => '9'],
            $base + ['notes' => 'wifi password=Azerty123!'],
            $base + ['label' => 'API_KEY=abcd1234efgh'],
            ['reason' => 'abc'] + $base,
        ];
        foreach ($cases as $arguments) {
            $result = $this->callTool(self::NAME, $arguments);
            self::assertTrue(isset($result['error']) || isset($result['protocol_error']), json_encode([$arguments, $result]));
        }
        self::assertSame('unknown_device', $this->callTool(self::NAME, $cases[0])['code']);
        self::assertSame('secret_refused', $this->callTool(self::NAME, $cases[9])['code']);
        self::assertSame($before, $this->snapshot());
        self::assertSame([], $this->journalRows());
    }

    public function testSameValuesAreNeitherRewrittenNorJournaled(): void
    {
        $before = $this->snapshot();
        $result = $this->callTool(self::NAME, ['device_id' => self::PI, 'label' => 'Raspberry labo', 'active' => true, 'admin_only' => false, 'reason' => 'rien de neuf']);

        self::assertTrue($result['unchanged']);
        self::assertFalse($result['applied']);
        self::assertSame($before, $this->snapshot());
        self::assertSame([], $this->mails);
    }

    public function testRaspberryMenuPageFollowsLikeOnTheSupervisionPage(): void
    {
        $this->nav->setActive('rpi-raspn3-dddd', 'Raspberry labo', '/rpi?device=raspN3-dddd', true, 'admin');
        $this->nav->setActive('rpi', 'Raspberry', '/rpi', true, 'admin');

        $this->callTool(self::NAME, ['device_id' => self::PI, 'label' => 'Raspberry CDI', 'reason' => 'appareil déplacé']);
        self::assertSame('Raspberry CDI', $this->nav->findPage('rpi-raspn3-dddd')['label'] ?? null);
        self::assertTrue($this->nav->getAllStates()['rpi-raspn3-dddd']);

        $this->callTool(self::NAME, ['device_id' => self::PI, 'active' => false, 'reason' => 'appareil retiré']);
        self::assertFalse($this->nav->getAllStates()['rpi-raspn3-dddd']);
        self::assertSame(['key' => 'rpi', 'label' => 'Raspberry', 'url' => '/rpi', 'active' => true], $this->nav->findPage('rpi'));
        self::assertSame(0, (int) $this->row(self::PI)['active']);
        self::assertSame('raspN3-dddd', $this->row(self::PI)['board']);
    }

    public function testReservingADeviceNeedsNoCodeAndLeavesNoTraceInTheOpenJournal(): void
    {
        $result = $this->callTool(self::NAME, ['device_id' => self::PI, 'admin_only' => true, 'label' => 'Pi privé', 'reason' => 'réserver raspN3-dddd']);

        self::assertTrue($result['applied'], json_encode($result));
        self::assertTrue($result['after']['admin_only']);
        self::assertSame(1, (int) $this->row(self::PI)['admin_only']);
        self::assertSame([], $this->mails);
        $text = $this->journalRows()[0]['text'];
        self::assertDoesNotMatchRegularExpression('/dddd|privé|Raspberry labo/iu', $text);
        self::assertSame(self::PI, $this->audits[0]['target']['after']['device_id'], 'détail complet dans l\'audit');

        $this->callTool(self::NAME, ['device_id' => self::PI, 'notes' => 'Salle 12', 'reason' => 'lieu de raspN3-dddd']);
        self::assertSame(1, (int) $this->row(self::PI)['admin_only'], 'la réécriture de la fiche garde la réserve');
        self::assertDoesNotMatchRegularExpression('/dddd|Salle/iu', $this->journalRows()[1]['text']);
    }

    public function testMakingAReservedDevicePublicNeedsTheEmailedCode(): void
    {
        $this->devices->setAdminOnly(self::PI, true, 'admin');
        $before = $this->snapshot();
        $arguments = ['device_id' => self::PI, 'admin_only' => false, 'label' => 'Raspberry public', 'reason' => 'ouvert aux élèves'];

        self::assertTrue($this->callTool(self::NAME, $arguments + ['dry_run' => true])['confirmation_required']);
        self::assertSame([], $this->mails, 'aucun code envoyé pour un essai à blanc');

        $pending = $this->callTool(self::NAME, $arguments);
        self::assertTrue($pending['confirmation_required']);
        self::assertSame(['alert_settings'], $pending['summary']['categories']);
        self::assertSame($before, $this->snapshot(), 'rien n\'est écrit avant le code, même le nom');

        $code = $this->lastCode();
        $wrong = $code === '000000' ? '000001' : '000000';
        self::assertSame('confirm_bad_code', $this->callTool(self::NAME, $arguments + ['confirmation_id' => $pending['confirmation_id'], 'confirmation_code' => $wrong])['code']);
        self::assertSame($before, $this->snapshot());

        $done = $this->callTool(self::NAME, $arguments + ['confirmation_id' => $pending['confirmation_id'], 'confirmation_code' => $code]);
        self::assertTrue($done['applied'], json_encode($done));
        self::assertSame(0, (int) $this->row(self::PI)['admin_only']);
        self::assertSame('Raspberry public', $this->row(self::PI)['label']);
    }

    public function testMissingAdminOnlyColumnIsExplainedAndNothingIsWritten(): void
    {
        $this->pdo->exec('ALTER TABLE iotDevices DROP COLUMN admin_only');
        $before = $this->snapshot();

        $result = $this->callTool(self::NAME, ['device_id' => self::PI, 'admin_only' => true, 'label' => 'X', 'reason' => 'colonne absente']);
        self::assertSame('migration_pending', $result['code']);
        self::assertSame($before, $this->snapshot());

        $result = $this->callTool(self::NAME, ['device_id' => self::PI, 'label' => 'Nouveau nom', 'reason' => 'colonne absente']);
        self::assertTrue($result['applied']);
        self::assertNull($result['after']['admin_only']);
    }

    public function testFailureOfOneWriteCancelsTheWholeChange(): void
    {
        $this->pdo->exec("CREATE TRIGGER refus BEFORE UPDATE OF admin_only ON iotDevices WHEN NEW.admin_only = 1 BEGIN SELECT RAISE(ABORT, 'refus'); END");
        $before = $this->snapshot();

        $result = $this->callTool(self::NAME, ['device_id' => self::PI, 'label' => 'Demi-changement', 'admin_only' => true, 'reason' => 'écriture en échec']);

        self::assertArrayHasKey('error', $result);
        self::assertSame($before, $this->snapshot());
        self::assertFalse($this->audits[0]['success']);
        self::assertSame([], $this->journalRows());
    }

    public function testEmailAlreadyInTheNotesIsNeverReturned(): void
    {
        $this->pdo->exec("UPDATE iotDevices SET notes = 'voir quelquun@example.test' WHERE device_id = 'n3-msp-01'");

        $result = $this->callTool(self::NAME, ['device_id' => 'n3-msp-01', 'sort_order' => 7, 'reason' => 'ordre des cartes']);

        self::assertStringNotContainsString('@example.test', (string) json_encode($result));
        self::assertSame('voir quelquun@example.test', $this->row('n3-msp-01')['notes'], 'la note elle-même est conservée');
    }
}
