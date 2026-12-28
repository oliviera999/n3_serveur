<?php

declare(strict_types=1);

namespace Tests\Mcp\SiteAdmin;

use App\Config\OperationalSettingsCatalog;
use App\Mcp\Support\SiteSettingPolicy;
use PHPUnit\Framework\TestCase;

final class SiteSettingPolicyTest extends TestCase
{
    /** Un réglage ajouté au catalogue doit être classé dans SiteSettingPolicy, dans une seule liste. */
    public function testEverySettingOfTheCatalogIsClassifiedExactlyOnce(): void
    {
        $classified = [
            ...SiteSettingPolicy::WITHOUT_CODE_KEYS,
            ...SiteSettingPolicy::WITH_CODE_KEYS,
            ...array_keys(SiteSettingPolicy::REFUSED_KEYS),
        ];
        $catalog = array_keys(OperationalSettingsCatalog::all());

        self::assertSame([], array_values(array_diff($catalog, $classified)), 'Réglages non classés');
        self::assertSame([], array_values(array_diff($classified, $catalog)), 'Réglages classés mais absents du catalogue');
        self::assertSame(count($classified), count(array_unique($classified)), 'Réglage classé deux fois');
    }

    public function testDangerousGroupsAreRefusedWithAReason(): void
    {
        foreach (OperationalSettingsCatalog::all() as $key => $definition) {
            if ($definition['group'] === OperationalSettingsCatalog::GROUP_SECURITY || preg_match('/^(CLEAN|TIDE|AUTO_MIGRATE|LOG|HMAC)_/', $key) === 1) {
                self::assertSame(SiteSettingPolicy::REFUSED, SiteSettingPolicy::classify($key), $key);
                self::assertNotSame('', SiteSettingPolicy::refusalReason($key));
            }
        }
        self::assertStringContainsString('iot_ota_channel', SiteSettingPolicy::refusalReason('OTA_PAUSED_CHANNELS'));
    }

    public function testUnclassifiedSettingHasNoLevel(): void
    {
        self::assertNull(SiteSettingPolicy::classify('GALLERY_NOUVEAU'));
        self::assertNull(SiteSettingPolicy::classify('FLOOD_NOUVEAU'));
    }
}
