<?php

declare(strict_types=1);

namespace Tests\Mcp\SiteAdmin;

use App\Notification\NotificationPolicy;
use PHPUnit\Framework\Attributes\DataProvider;

final class SiteSettingToolTest extends SiteAdminTestCase
{
    private const TOOL = 'iot_site_setting';

    /**
     * @return array<string, mixed>
     */
    private static function set(string $key, string $value): array
    {
        return ['action' => 'set', 'key' => $key, 'value' => $value, 'reason' => 'essai du réglage'];
    }

    public function testRestrictedToAdminsWithTheFlagAndTheScope(): void
    {
        $this->assertWriteToolIsRestricted(self::TOOL, self::set('GALLERY_NIGHT_LUMA', '40'));
    }

    public function testSetThenReset(): void
    {
        $_ENV['GALLERY_NIGHT_LUMA'] = '28';

        $set = $this->callTool(self::TOOL, self::set('GALLERY_NIGHT_LUMA', '40'));
        self::assertTrue($set['applied']);
        self::assertSame(['GALLERY_NIGHT_LUMA' => 28, 'origin' => 'fichier .env'], $set['before']);
        self::assertSame(['GALLERY_NIGHT_LUMA' => 40, 'origin' => 'base du site'], $set['after']);
        self::assertSame(40, $this->settings->int('GALLERY_NIGHT_LUMA', 32));
        self::assertSame('mcp:admin', $this->pdo->query('SELECT updated_by FROM serverSettings')->fetchColumn());
        self::assertSame([['module' => 'mcp:site', 'action' => 'reglage', 'success' => true, 'who' => 'mcp:admin']], $this->audit);
        $journal = $this->journal();
        self::assertSame(['site', 'reglage', 'admin'], [$journal[0]['family'], $journal[0]['kind'], $journal[0]['author']]);
        self::assertStringContainsString('GALLERY_NIGHT_LUMA : 28 → 40', $journal[0]['text']);

        $reset = $this->callTool(self::TOOL, ['action' => 'reset', 'key' => 'GALLERY_NIGHT_LUMA', 'reason' => 'retour']);
        self::assertSame(['GALLERY_NIGHT_LUMA' => 28, 'origin' => 'fichier .env'], $reset['after']);
        self::assertSame(28, $this->settings->int('GALLERY_NIGHT_LUMA', 32));
        self::assertSame([], $this->mails);
    }

    public function testResetAnnouncesTheCodeDefaultWhenEnvIsEmpty(): void
    {
        $this->settings->set('GALLERY_NIGHT_LUMA', '40', 'admin');

        $preview = $this->callTool(self::TOOL, ['action' => 'reset', 'key' => 'GALLERY_NIGHT_LUMA', 'reason' => 'retour', 'dry_run' => true]);

        self::assertSame(['GALLERY_NIGHT_LUMA' => 32, 'origin' => 'défaut du code'], $preview['after']);
        self::assertSame(40, $this->settings->int('GALLERY_NIGHT_LUMA', 32));
    }

    /** Le défaut annoncé pour NOTIF_MODE est bien celui que les alertes appliquent. */
    public function testResetOfNotifModeAnnouncesTheModeReallyApplied(): void
    {
        $this->settings->set('NOTIF_MODE', 'none', 'admin');
        $preview = $this->callTool(self::TOOL, ['action' => 'reset', 'key' => 'NOTIF_MODE', 'reason' => 'retour', 'dry_run' => true]);

        $this->settings->reset('NOTIF_MODE');
        self::assertSame(NotificationPolicy::fromOperationalSettings($this->settings)->mode->value, $preview['after']['NOTIF_MODE']);
    }

    public function testOptionalThresholdCanBeSwitchedOff(): void
    {
        $_ENV['MSP_FROST_ALERT_THRESHOLD_C'] = '2.5';

        $off = $this->callTool(self::TOOL, self::set('MSP_FROST_ALERT_THRESHOLD_C', 'off'));

        self::assertSame(2.5, $off['before']['MSP_FROST_ALERT_THRESHOLD_C']);
        self::assertSame('désactivé', $off['after']['MSP_FROST_ALERT_THRESHOLD_C']);
        self::assertNull($this->settings->optionalFloat('MSP_FROST_ALERT_THRESHOLD_C'));
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string, string}>
     */
    public static function refusals(): iterable
    {
        yield 'trop haut' => [self::set('GALLERY_NIGHT_LUMA', '256'), 'invalid_arguments', '0 à 255'];
        yield 'trop bas' => [self::set('MSP_HEAT_ALERT_THRESHOLD_C', '24.9'), 'invalid_arguments', '25 à 55'];
        yield 'nombre à virgule pour un entier' => [self::set('GALLERY_NIGHT_LUMA', '40.5'), 'invalid_arguments', 'nombre entier'];
        yield 'virgule française' => [self::set('GALLERY_NORMALIZE_STRENGTH', '0,5'), 'invalid_arguments', 'point décimal'];
        yield 'booléen invalide' => [self::set('GALLERY_NORMALIZE_ENABLED', 'peut-être'), 'invalid_arguments', 'true ou false'];
        yield 'option inconnue' => [self::set('NOTIF_MODE', 'silence'), 'invalid_arguments', 'none, important'];
        yield 'catégorie inconnue' => [self::set('NOTIF_DISABLED_CATEGORIES', 'camera,poissons'), 'invalid_arguments', 'poissons'];
        yield 'seuil vide' => [self::set('RESERVE_LOW_LEVEL_THRESHOLD', ''), 'invalid_arguments', 'off pour désactiver'];
        yield 'nettoyage' => [self::set('CLEAN_MIN_TEMP_EAU', '5'), 'setting_refused', 'efface des mesures'];
        yield 'pompe' => [self::set('TIDE_MAX_PUMP_CUTS_PER_DAY', '0'), 'setting_refused', 'pompe'];
        yield 'canal OTA' => [self::set('OTA_PAUSED_CHANNELS', 'cam'), 'setting_refused', 'iot_ota_channel'];
        yield 'refus aussi en reset' => [['action' => 'reset', 'key' => 'SIG_VALID_WINDOW', 'reason' => 'essai'], 'setting_refused', 'sécurité'];
        yield 'inconnu' => [self::set('hmac_strict_mode', '0'), 'invalid_arguments', 'key'];
        yield 'hors catalogue' => [self::set('HMAC_STRICT_MODE', '0'), 'invalid_arguments', 'Réglage inconnu'];
        yield 'set sans valeur' => [['action' => 'set', 'key' => 'GALLERY_NIGHT_LUMA', 'reason' => 'essai'], 'invalid_arguments', 'value'];
        yield 'reset avec valeur' => [['action' => 'reset', 'key' => 'GALLERY_NIGHT_LUMA', 'value' => '3', 'reason' => 'essai'], 'invalid_arguments', 'value'];
        yield 'motif absent' => [['action' => 'set', 'key' => 'GALLERY_NIGHT_LUMA', 'value' => '3'], 'invalid_arguments', 'reason'];
    }

    /**
     * @param array<string, mixed> $arguments
     */
    #[DataProvider('refusals')]
    public function testInvalidOrRefusedChangeWritesNothing(array $arguments, string $code, string $message): void
    {
        $before = $this->dump();

        $result = $this->callTool(self::TOOL, $arguments);

        self::assertSame($code, $result['code'] ?? null, (string) json_encode($result));
        self::assertStringContainsString($message, $result['error']);
        self::assertSame($before, $this->dump());
        self::assertSame([], $this->mails);
    }

    public function testDryRunNeitherWritesNorSendsACode(): void
    {
        $before = $this->dump();

        $result = $this->callTool(self::TOOL, self::set('AQUA_LOW_LEVEL_THRESHOLD', '300') + ['dry_run' => true]);

        self::assertTrue($result['dry_run']);
        self::assertTrue($result['needs_code']);
        self::assertSame(180, $result['before']['AQUA_LOW_LEVEL_THRESHOLD']);
        self::assertSame(300, $result['after']['AQUA_LOW_LEVEL_THRESHOLD']);
        self::assertSame($before, $this->dump());
        self::assertSame([], $this->mails);
        self::assertSame([], $this->audit);
    }

    public function testAlertSettingAsksForACodeThenAppliesOnce(): void
    {
        $arguments = self::set('AQUA_LOW_LEVEL_THRESHOLD', '300');

        $pending = $this->callTool(self::TOOL, $arguments);
        self::assertSame(['alert_settings'], $pending['summary']['categories']);
        self::assertStringContainsString('180 → 300', $pending['summary']['effet']);
        self::assertSame(180, $this->settings->int('AQUA_LOW_LEVEL_THRESHOLD', 180));

        $done = $this->confirm(self::TOOL, $arguments, $pending);
        self::assertTrue($done['applied']);
        self::assertSame(300, $this->settings->int('AQUA_LOW_LEVEL_THRESHOLD', 180));
        self::assertCount(1, $this->mails);
        self::assertCount(1, $this->journal());
    }

    public function testCodeForOneValueDoesNotAllowAnother(): void
    {
        $pending = $this->callTool(self::TOOL, self::set('AQUA_LOW_LEVEL_THRESHOLD', '300'));

        $result = $this->confirm(self::TOOL, self::set('AQUA_LOW_LEVEL_THRESHOLD', '900'), $pending);

        self::assertSame('confirm_args_changed', $result['code']);
        self::assertSame(180, $this->settings->int('AQUA_LOW_LEVEL_THRESHOLD', 180));
    }

    public function testSameValueSendsNoCodeAndWritesNothing(): void
    {
        $this->settings->set('NOTIF_DISABLED_CATEGORIES', 'camera', 'admin');
        $before = $this->dump();

        $result = $this->callTool(self::TOOL, self::set('NOTIF_DISABLED_CATEGORIES', ' Camera '));

        self::assertTrue($result['unchanged']);
        self::assertFalse($result['applied']);
        self::assertSame($before, $this->dump());
        self::assertSame([], $this->mails);
    }
}
