<?php

declare(strict_types=1);

namespace Tests\Ui;

use App\Security\AuthService;
use App\Service\TemplateRenderer;
use PHPUnit\Framework\TestCase;

/**
 * Lot 4 de l'audit UI/UX (6.76.0) : administration — docs/AUDIT_UI_UX_2026-12.md.
 */
final class UiAuditLot4Test extends TestCase
{
    private const SECTIONS = ['etat' => 'État', 'appareils' => 'Appareils', 'pages' => 'Pages', 'reglages' => 'Réglages', 'maintenance' => 'Maintenance'];

    private static function root(): string
    {
        return dirname(__DIR__, 2);
    }

    private static function source(string $path): string
    {
        $content = file_get_contents(self::root() . '/' . $path);
        self::assertIsString($content, $path . ' illisible');

        return $content;
    }

    private function supervision(): \DOMXPath
    {
        $auth = $this->createStub(AuthService::class);
        $auth->method('isAuthenticated')->willReturn(true);
        $auth->method('canManageUsers')->willReturn(true);
        $auth->method('canAccessControl')->willReturn(true);
        $html = (new TemplateRenderer(self::root() . '/templates', false, null, $auth))->render('supervision.twig', [
            'nav_active' => 'supervision',
            'iot_devices' => [],
            'iot_live_devices' => [],
            'rpi_devices' => [],
        ]);
        $dom = new \DOMDocument();
        @$dom->loadHTML('<?xml encoding="utf-8"?>' . $html);

        return new \DOMXPath($dom);
    }

    private static function nb(\DOMXPath $x, string $query): int
    {
        $nodes = $x->query($query);
        self::assertInstanceOf(\DOMNodeList::class, $nodes, $query);

        return $nodes->length;
    }

    public function testSupervisionIsSplitIntoSectionsReachableFromASummary(): void
    {
        $x = $this->supervision();
        foreach (self::SECTIONS as $id => $label) {
            self::assertSame(1, self::nb($x, "//nav[contains(@class,'sup-nav')]//a[@href='#$id'][normalize-space()='$label']"), "lien $label");
            self::assertSame(1, self::nb($x, "//section[@id='$id'][contains(@class,'sup-panel')]/h2"), "rubrique $label");
        }
        self::assertSame(5, self::nb($x, "//section[contains(@class,'sup-panel')]"));
        self::assertSame(0, self::nb($x, "//div[contains(@class,'section-header')][not(ancestor::section[contains(@class,'sup-panel')])]"), 'aucun bloc hors rubrique');
    }

    /** Chaque bloc (cible des scripts et des liens d'autres pages) est dans la rubrique attendue. */
    public function testSupervisionBlocksAreInTheExpectedSection(): void
    {
        $x = $this->supervision();
        $expected = [
            'etat' => ['live-status-grid', 'contract-alignment-section'],
            'appareils' => ['iot-devices-section', 'iotDeviceCreateForm', 'rpi-devices-section'],
            'reglages' => ['hmacAuditSupervisionCb', 'hmacPolicyResetBtn', 'opSettingsContent', 'opSettingsSaveBtn'],
            'maintenance' => ['clearAllCacheBtn', 'runGallerySortBtn', 'runGalleryNormalizeBtn', 'purgeGalleryNormalizedBtn'],
        ];
        foreach ($expected as $section => $ids) {
            foreach ($ids as $id) {
                self::assertSame(1, self::nb($x, "//*[@id='$id']"), "$id unique");
                self::assertSame(1, self::nb($x, "//section[@id='$section']//*[@id='$id']"), "$id dans $section");
            }
        }
        self::assertSame(1, self::nb($x, "//section[@id='reglages']//a[@href='/admin/users']"));
        self::assertSame(4, self::nb($x, "//section[@id='maintenance']//a[contains(@href,'trash')]"));
    }

    /** Les pages de test sont repliées ; aucun lien ni interrupteur de menu n'a disparu. */
    public function testTestPagesAreFoldedAndNoPageIsLost(): void
    {
        $x = $this->supervision();
        $links = "//section[@id='pages']//a[contains(@class,'link-card')]";
        self::assertSame(42, self::nb($x, $links));
        self::assertSame(16, self::nb($x, "//section[@id='pages']//details//a[contains(@class,'link-card')]"));
        self::assertSame(0, self::nb($x, $links . "[contains(@href,'-test')][not(ancestor::details)]"));
        self::assertSame(40, self::nb($x, "//section[@id='pages']//input[contains(@class,'page-nav-cb')]"));
        self::assertSame(42, self::nb($x, "//input[contains(@class,'page-nav-cb')]"));
    }

    public function testSupervisionWrapperKeepsItsClass(): void
    {
        foreach (['supervision', 'gallery_index'] as $template) {
            self::assertStringContainsString('{% block wrapper_class %} supervision-wrapper', self::source("templates/$template.twig"), $template);
        }
    }

    public function testOperationalSettingsAreFoldedByDefault(): void
    {
        $html = self::source('templates/supervision.twig');
        self::assertDoesNotMatchRegularExpression('/<details class="op-group"[^>]*\sopen>/', $html);
        self::assertStringContainsString('details.op-group[open]', $html, 'groupes ouverts conservés après enregistrement');
    }

    /** Un seul système de dialogue : ni confirm(), ni alert() du navigateur. */
    public function testNoNativeDialogIsLeft(): void
    {
        $files = array_merge(
            glob(self::root() . '/public/assets/js/*.js') ?: [],
            iterator_to_array(new \RegexIterator(
                new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::root() . '/templates', \FilesystemIterator::SKIP_DOTS)),
                '/\.twig$/'
            ), false)
        );
        $vendor = '/(\.min|exporting|export-data|accessibility|highstock)\.js$/';
        $found = [];
        foreach ($files as $file) {
            $path = (string) $file;
            if (preg_match($vendor, $path) !== 1 && preg_match('/(?<![\w.$])(window\.)?(confirm|alert)\(/', (string) file_get_contents($path)) === 1) {
                $found[] = basename($path);
            }
        }
        self::assertSame([], $found);
    }

    public function testDialogIsAvailableOnEveryPage(): void
    {
        foreach (['layout', 'layout_base'] as $layout) {
            $html = self::source("templates/$layout.twig");
            self::assertStringContainsString('/assets/js/confirm-modal.js?v=', $html, $layout);
            self::assertStringContainsString('/assets/css/confirm-modal.css?v=', $html, $layout);
        }
        foreach (['control', 'gallery_trash', 'partials/_control_base'] as $template) {
            self::assertStringNotContainsString('confirm-modal.js', self::source("templates/$template.twig"), "$template : déjà chargé par le gabarit");
        }
        /** @var array{asset_js: list<string>, asset_css: list<string>} $config */
        $config = require self::root() . '/config/routes_config.php';
        self::assertContains('supervision-sections.js', $config['asset_js']);
        self::assertContains('confirm-modal.css', $config['asset_css']);
    }

    /** Trois pages d'administration n'avaient aucun menu sous 980 px : le script du menu mobile manquait. */
    public function testAdminPagesHaveTheMobileMenu(): void
    {
        self::assertStringContainsString('/assets/js/main.js?v=', self::source('templates/layout_base.twig'));
    }

    public function testDesktopMenuWrapsInsteadOfBeingCut(): void
    {
        $css = self::source('public/assets/css/main.css');
        self::assertMatchesRegularExpression('/^\s*#nav \{[^}]*min-height: 4rem;/m', $css);
        self::assertDoesNotMatchRegularExpression('/^\s*#nav \{[^}]*[^-]height: 4rem;[^}]*overflow: hidden;/m', $css);
        self::assertMatchesRegularExpression('/#nav ul\.links \{[^}]*flex-wrap: wrap;/', $css);
    }
}
