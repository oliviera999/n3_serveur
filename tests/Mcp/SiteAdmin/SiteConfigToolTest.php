<?php

declare(strict_types=1);

namespace Tests\Mcp\SiteAdmin;

use App\Config\OperationalSettingsCatalog;

final class SiteConfigToolTest extends SiteAdminTestCase
{
    private const TOOL = 'iot_site_config';

    protected function setUp(): void
    {
        parent::setUp();
        $this->pdo->exec('CREATE TABLE iotDevices (device_id TEXT PRIMARY KEY, family TEXT, board TEXT, label TEXT, env TEXT, page_key TEXT, page_url TEXT,'
            . ' live_module_id TEXT, live_health_url TEXT, active INTEGER, admin_only INTEGER, sort_order INTEGER, notes TEXT, updated_by TEXT)');
        $this->pdo->exec("INSERT INTO iotDevices VALUES ('n3-n3pp-01','n3pp','3','Élevage','prod','elevage','/serre',NULL,NULL,1,0,70,NULL,'admin'),"
            . " ('banc-reserve','rpi','banc','Banc réservé','prod',NULL,NULL,NULL,NULL,0,1,96,'écrire à " . self::EMAIL . "','admin')");
        $this->pdo->exec('CREATE TABLE navPages (page_key TEXT PRIMARY KEY, label TEXT, url TEXT, active INTEGER, sort_order INTEGER, updated_by TEXT)');
        $this->pdo->exec("INSERT INTO navPages VALUES ('potager','Potager','/meteo',0,30,'admin'), ('home','Accueil','/',1,10,'admin')");
    }

    public function testAdminOnlyWithoutAnyFlag(): void
    {
        self::assertContains(self::TOOL, $this->visibleTools('admin', false));
        foreach (['reader', 'operator'] as $role) {
            self::assertNotContains(self::TOOL, $this->visibleTools($role, true));
            self::assertSame('forbidden', $this->callTool(self::TOOL, [], $role)['code'] ?? null);
        }
    }

    public function testFullConfigurationWithoutPersonalData(): void
    {
        $_ENV['AQUA_LOW_LEVEL_THRESHOLD'] = '200';
        $this->settings->set('GALLERY_NIGHT_LUMA', '40', 'admin');
        $before = $this->dump();

        $config = $this->callTool(self::TOOL, []);

        $settings = array_column($config['settings'], null, 'key');
        self::assertSame(array_keys(OperationalSettingsCatalog::all()), array_keys($settings));
        self::assertSame([40, 'base du site', 32, 0, 255, 'without_code'], [
            $settings['GALLERY_NIGHT_LUMA']['value'], $settings['GALLERY_NIGHT_LUMA']['origin'], $settings['GALLERY_NIGHT_LUMA']['after_reset'],
            $settings['GALLERY_NIGHT_LUMA']['min'], $settings['GALLERY_NIGHT_LUMA']['max'], $settings['GALLERY_NIGHT_LUMA']['change'],
        ]);
        self::assertSame([200, 'fichier .env', 'with_code'], [$settings['AQUA_LOW_LEVEL_THRESHOLD']['value'], $settings['AQUA_LOW_LEVEL_THRESHOLD']['origin'], $settings['AQUA_LOW_LEVEL_THRESHOLD']['change']]);
        self::assertSame(['désactivé', 'défaut du code'], [$settings['MSP_FROST_ALERT_THRESHOLD_C']['value'], $settings['MSP_FROST_ALERT_THRESHOLD_C']['origin']]);
        self::assertSame('refused', $settings['CLEAN_MIN_TEMP_EAU']['change']);
        self::assertNotSame('', $settings['CLEAN_MIN_TEMP_EAU']['refusal']);

        self::assertSame(['ffp3', 'n3pp', 'msp1', 'cam-ffp3', 'cam-n3pp', 'cam-msp1'], array_keys($config['notifications']));
        self::assertSame(['important', 'propre à la famille'], [$config['notifications']['cam-n3pp']['mode'], $config['notifications']['cam-n3pp']['origin']]);
        self::assertSame('réglage général', $config['notifications']['ffp3']['origin']);

        self::assertSame([['n3-n3pp-01', true, false], ['banc-reserve', false, true]], array_map(
            static fn (array $d): array => [$d['device_id'], $d['active'], $d['admin_only']],
            $config['devices']
        ));
        self::assertSame([['home', true], ['potager', false]], array_map(static fn (array $p): array => [$p['key'], $p['active']], $config['menu']));
        self::assertSame(['total' => 5, 'by_gallery' => ['msp1' => 0, 'n3pp' => 3, 'ffp3' => 2]], $config['trash']);

        self::assertDoesNotMatchRegularExpression('/@example\./', (string) json_encode($config));
        self::assertSame($before, $this->dump());
    }

    public function testSectionLimitsTheAnswer(): void
    {
        self::assertSame(['menu'], array_keys($this->callTool(self::TOOL, ['section' => 'menu'])));
    }

    public function testAnUnreadableTableDoesNotHideTheRest(): void
    {
        $this->pdo->exec('DROP TABLE UploadPhoto2Outputs');
        $this->pdo->exec('DROP TABLE navPages');

        $config = $this->callTool(self::TOOL, []);

        self::assertArrayHasKey('unavailable', $config['menu']);
        self::assertArrayHasKey('unavailable', $config['notifications']['cam-msp1']);
        self::assertSame('important', $config['notifications']['cam-ffp3']['mode']);
        self::assertCount(2, $config['devices']);
    }
}
