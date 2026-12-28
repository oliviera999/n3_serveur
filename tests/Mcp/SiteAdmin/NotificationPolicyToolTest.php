<?php

declare(strict_types=1);

namespace Tests\Mcp\SiteAdmin;

use App\Notification\NotificationCategory;
use App\Notification\NotificationFamily;
use App\Notification\NotificationMode;

final class NotificationPolicyToolTest extends SiteAdminTestCase
{
    private const TOOL = 'iot_notification_policy';

    /**
     * @param array<string, mixed> $change
     * @return array<string, mixed>
     */
    private static function args(string $family, array $change): array
    {
        return ['family' => $family, 'reason' => 'trop de courriels'] + $change;
    }

    public function testRestrictedToAdminsWithTheFlagAndTheScope(): void
    {
        $this->assertWriteToolIsRestricted(self::TOOL, self::args('cam-n3pp', ['mode' => 'full']));
    }

    public function testWideningAlertsNeedsNoCodeAndTouchesOneCameraOnly(): void
    {
        $others = fn (): array => array_map(
            fn (string $t): array => $this->pdo->query("SELECT * FROM {$t}")->fetchAll(),
            ['UploadPhoto1Outputs', 'UploadPhoto2Outputs', 'n3ppOutputs', 'ffp3Outputs', 'msp1Outputs']
        );
        $before = $others();

        $result = $this->callTool(self::TOOL, self::args('cam-n3pp', ['mode' => 'full']));

        self::assertTrue($result['applied'], (string) json_encode($result));
        self::assertSame([], $this->mails);
        self::assertFalse($result['needs_code']);
        self::assertSame(['important', 'important'], [$result['before']['mode'], $result['before']['module_mode']]);
        self::assertSame(['full', 'full'], [$result['after']['mode'], $result['after']['module_mode']]);
        self::assertSame(NotificationMode::Full, $this->policies->getStoredPolicy(NotificationFamily::GalleryN3pp)?->mode);
        self::assertSame($before, $others());
        self::assertSame('cam-n3pp', $this->journal()[0]['family']);
        self::assertStringContainsString('mode : important → full', $this->journal()[0]['text']);
        self::assertSame('mcp:notifications', $this->audit[0]['module']);
        self::assertStringNotContainsString(self::EMAIL, (string) json_encode($result));
        self::assertSame(self::EMAIL, $this->pdo->query('SELECT state FROM UploadPhoto3Outputs WHERE gpio = 102')->fetchColumn());
    }

    public function testCuttingACategoryNeedsACode(): void
    {
        $keep = ['hydraulic', 'energy', 'environment', 'feeding', 'availability', 'lifecycle', 'system'];
        $arguments = self::args('cam-ffp3', ['categories' => $keep]);

        $pending = $this->callTool(self::TOOL, $arguments);
        self::assertStringContainsString('camera', $pending['summary']['effet']);
        self::assertSame(['alert_settings'], $pending['summary']['categories']);
        self::assertFalse($this->policies->getStoredPolicy(NotificationFamily::GalleryFfp3)?->isCategoryDisabled(NotificationCategory::Camera));

        $done = $this->confirm(self::TOOL, $arguments, $pending);
        self::assertTrue($done['applied']);
        self::assertSame(['camera'], $done['after']['categories_disabled']);
        self::assertTrue($this->policies->getStoredPolicy(NotificationFamily::GalleryFfp3)?->isCategoryDisabled(NotificationCategory::Camera));

        // Remettre la catégorie élargit : pas de nouveau code.
        $back = $this->callTool(self::TOOL, self::args('cam-ffp3', ['categories' => [...$keep, 'camera']]));
        self::assertTrue($back['applied']);
        self::assertSame([], $back['after']['categories_disabled']);
        self::assertCount(1, $this->mails);
    }

    public function testStricterModeNeedsACodeEvenWithWiderCategories(): void
    {
        $this->pdo->exec("UPDATE UploadPhoto2Outputs SET state = 'full' WHERE gpio IN (103, 107)");
        $this->pdo->exec("UPDATE UploadPhoto2Outputs SET state = 'camera' WHERE gpio = 108");

        $result = $this->callTool(self::TOOL, self::args('cam-msp1', ['mode' => 'partial', 'categories' => ['camera', 'system']]));

        self::assertTrue($result['confirmation_required'] ?? false);
    }

    public function testDryRunNeitherWritesNorSendsACode(): void
    {
        $before = $this->dump();

        $result = $this->callTool(self::TOOL, self::args('cam-n3pp', ['mode' => 'none', 'dry_run' => true]));

        self::assertTrue($result['dry_run']);
        self::assertTrue($result['needs_code']);
        self::assertSame('none', $result['after']['mode']);
        self::assertSame($before, $this->dump());
        self::assertSame([], $this->mails);
    }

    /** L'aperçu annonce exactement ce qui sera relu après écriture, y compris en mode none. */
    public function testPreviewMatchesWhatIsWritten(): void
    {
        $this->pdo->exec("UPDATE UploadPhoto3Outputs SET state = 'camera,system' WHERE gpio = 108");
        $arguments = self::args('cam-n3pp', ['mode' => 'none']);
        $preview = $this->callTool(self::TOOL, $arguments + ['dry_run' => true]);
        self::assertArrayHasKey('note', $preview);

        $done = $this->confirm(self::TOOL, $arguments, $this->callTool(self::TOOL, $arguments));

        self::assertSame($preview['before'], $done['before']);
        self::assertSame($preview['after'], $done['after']);
    }

    /** Module sans réglage propre : « avant » est le réglage général réellement appliqué (base > .env). */
    public function testFamilyWithoutOwnPolicyStartsFromTheGeneralSetting(): void
    {
        $this->settings->set('NOTIF_MODE', 'partial', 'admin');
        $this->settings->set('NOTIF_DISABLED_CATEGORIES', 'lifecycle', 'admin');

        $result = $this->callTool(self::TOOL, self::args('n3pp', ['mode' => 'full']));

        self::assertTrue($result['applied'], (string) json_encode($result));
        self::assertSame(['partial', ['lifecycle'], 'réglage général'], [$result['before']['mode'], $result['before']['categories_disabled'], $result['before']['origin']]);
        self::assertSame(['full', ['lifecycle'], 'propre à la famille'], [$result['after']['mode'], $result['after']['categories_disabled'], $result['after']['origin']]);
        self::assertSame(0, (int) $this->pdo->query('SELECT COUNT(*) FROM n3ppOutputsTest WHERE gpio IN (108, 109)')->fetchColumn());
    }

    /** La carte envoie ses propres e-mails : baisser son mode est aussi une réduction. */
    public function testLoweringTheModuleModeCountsAsAReduction(): void
    {
        // ffp3 : mailNotif = « checked » (ancien « tout ») alors que le réglage général est « important ».
        $this->settings->set('NOTIF_MODE', 'important', 'admin');

        $result = $this->callTool(self::TOOL, self::args('ffp3', ['mode' => 'important', 'dry_run' => true]));

        self::assertSame(['full', 'important'], [$result['before']['module_mode'], $result['after']['module_mode']]);
        self::assertSame(['mode de la carte full → important'], $result['reductions']);
    }

    /** Un GPIO 101 qui contiendrait une adresse ne ressort jamais. */
    public function testModuleModeNeverEchoesTheRawValue(): void
    {
        $this->pdo->exec("UPDATE ffp3Outputs SET state = '" . self::EMAIL . "' WHERE gpio = 101");

        $result = $this->callTool(self::TOOL, self::args('ffp3', ['mode' => 'full', 'dry_run' => true]));

        self::assertStringNotContainsString(self::EMAIL, (string) json_encode($result));
        self::assertStringNotContainsString('secret@example.org', (string) json_encode($result));
    }

    /** « false » est une vraie valeur : muet pour une caméra, « tout » pour la serre. */
    public function testOldFalseValueIsReadLikeTheFirmwareDoes(): void
    {
        $this->pdo->exec("UPDATE UploadPhoto3Outputs SET state = 'false' WHERE gpio = 103");
        $camera = $this->callTool(self::TOOL, self::args('cam-n3pp', ['mode' => 'important']));
        self::assertTrue($camera['applied'], (string) json_encode($camera));
        self::assertSame(['none', 'important'], [$camera['before']['module_mode'], $camera['after']['module_mode']]);

        $this->settings->set('NOTIF_MODE', 'important', 'admin');
        $this->pdo->exec("UPDATE ffp3Outputs SET state = 'false' WHERE gpio = 101");
        $board = $this->callTool(self::TOOL, self::args('ffp3', ['mode' => 'partial', 'dry_run' => true]));
        self::assertSame(['mode de la carte full → partial'], $board['reductions']);
    }

    public function testFfp3PolicyIsWrittenInTheRealInstallationOnly(): void
    {
        $tables = $this->pdo->query("SELECT name FROM sqlite_master WHERE type = 'table' AND name LIKE '%Outputs%' AND name <> 'ffp3Outputs'")->fetchAll(\PDO::FETCH_COLUMN);
        $others = fn (): array => array_map(fn (string $t): array => $this->pdo->query("SELECT * FROM {$t}")->fetchAll(), $tables);
        $before = $others();

        $result = $this->callTool(self::TOOL, self::args('ffp3', ['mode' => 'full']));

        self::assertTrue($result['applied'], (string) json_encode($result));
        self::assertSame('full', $this->pdo->query('SELECT state FROM ffp3Outputs WHERE gpio = 101')->fetchColumn());
        self::assertSame($before, $others());
        self::assertGreaterThan(3, count($tables));
    }

    public function testUnchangedPolicyWritesNothing(): void
    {
        $before = $this->dump();

        $result = $this->callTool(self::TOOL, self::args('cam-n3pp', ['mode' => 'important']));

        self::assertTrue($result['unchanged']);
        self::assertSame($before, $this->dump());
    }

    public function testInvalidArgumentsWriteNothing(): void
    {
        $before = $this->dump();
        foreach ([
            ['mode' => 'silence'], ['categories' => []], ['categories' => ['camera', 'poissons']], [],
            ['mode' => 'none', 'categories' => ['camera']], ['family' => 'rpi', 'mode' => 'full'], ['mode' => 'full', 'recipient' => 'a@example.test'],
        ] as $change) {
            self::assertSame('invalid_arguments', $this->callTool(self::TOOL, $change + self::args('cam-n3pp', []))['code'] ?? null, (string) json_encode($change));
        }
        self::assertSame($before, $this->dump());
    }
}
