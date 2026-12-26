<?php

declare(strict_types=1);

namespace Tests\Ui;

use App\Service\TemplateRenderer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Lot 1 de l'audit UI/UX (6.73.0) : non-régression des défauts bloquants — docs/AUDIT_UI_UX_2026-12.md.
 */
final class UiAuditLot1Test extends TestCase
{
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

    /** @return iterable<string, array{string, string, array<string, mixed>}> */
    public static function adminPages(): iterable
    {
        yield 'journal HMAC' => ['admin/hmac_audit.twig', 'Journal audit', [
            'audit_enabled' => false,
            'log_path' => 'hmac.log',
            'entry_count' => 0,
            'hmac_policy' => [
                'strict' => false, 'strict_source' => 'env', 'env_strict' => false,
                'nonce_required' => false, 'nonce_source' => 'env', 'env_nonce_required' => false,
            ],
        ]];
        yield 'cache' => ['admin/cache_admin.twig', 'Vider le cache', []];
        yield 'script de déploiement' => ['admin/deploy_script.twig', 'Script de déploiement', [
            'missing' => true, 'expected_path' => 'DEPLOY_NOW.sh', 'script_content' => '',
        ]];
    }

    /**
     * `layout_base.twig` appelait block('nav_active'), qu'aucun modèle ne définit → erreur 500.
     *
     * @param array<string, mixed> $context
     */
    #[DataProvider('adminPages')]
    public function testAdminPageRenders(string $template, string $expected, array $context): void
    {
        $renderer = new TemplateRenderer(self::root() . '/templates', false);
        $html = $renderer->render($template, $context + ['nav_active' => 'supervision']);

        self::assertStringContainsString($expected, $html);
        self::assertStringContainsString('id="nav"', $html);
    }

    /** `const` à la racine d'un script ne crée pas window.toastManager, que testent les pages de contrôle. */
    public function testToastManagerIsExposedOnWindow(): void
    {
        self::assertStringContainsString(
            'window.toastManager = toastManager;',
            self::source('public/assets/js/toast-notifications.js')
        );
    }

    /** Hors de .control-main, l'éditeur passait avant les commandes (ordre 0 de la grille). */
    public function testDisplayEditorComesAfterTheCommandsOnAquaponieControl(): void
    {
        self::assertMatchesRegularExpression(
            '#_display_presets_editor\.twig\' %}\s*</section>\s*<section class="quick-actions panel">#',
            self::source('templates/control.twig')
        );
        self::assertMatchesRegularExpression(
            '/^\.quick-actions \{ order: 3; \}/m',
            self::source('public/assets/css/control-styles.css')
        );
    }

    public function testSyncBadgeLeavesRoomForTheMobileMenuButton(): void
    {
        self::assertMatchesRegularExpression(
            '/@media screen and \(max-width: 980px\) \{\s*#control-sync-badge \{[^}]*right: var\(--nav-sandwich-clearance/',
            self::source('public/assets/css/control-styles.css')
        );
        // Aucune règle ultérieure ne doit ramener le badge sur le bouton.
        self::assertStringNotContainsString('right: 10px;', self::source('public/assets/css/control-styles.css'));
    }

    public function testLoginButtonShowsItsPendingLabel(): void
    {
        self::assertStringContainsString("classList.remove('is-hidden')", self::source('templates/login.twig'));
    }

    /** @return iterable<string, array{list<string>}> */
    public static function stylesUsingThemeVariables(): iterable
    {
        yield 'utilisateurs' => [['public/assets/css/admin-users.css']];
        yield 'journal HMAC' => [['templates/admin/hmac_audit.twig']];
        yield 'cache' => [['templates/admin/cache_admin.twig']];
        yield 'script de déploiement' => [['templates/admin/deploy_script.twig']];
        yield 'timelapse' => [['templates/gallery_timelapse.twig', 'public/assets/css/timelapse-styles.css']];
    }

    /**
     * Une variable CSS inexistante rend la couleur de repli (claire en thème sombre) ou rien du tout.
     *
     * @param list<string> $files
     */
    #[DataProvider('stylesUsingThemeVariables')]
    public function testEveryCssVariableIsDefined(array $files): void
    {
        $used = implode("\n", array_map(self::source(...), $files));
        preg_match_all('/(--[a-z0-9-]+)\s*:/', $used . self::source('public/assets/css/theme-variables.css'), $defined);
        preg_match_all('/var\((--[a-z0-9-]+)/', $used, $uses);

        self::assertNotEmpty($uses[1]);
        self::assertSame([], array_values(array_diff(array_unique($uses[1]), $defined[1])));
    }

    /** CSS et JS sont gardés un mois par le navigateur : sans version dans l'URL, un correctif n'arrive pas. */
    public function testEveryLocalStylesheetAndScriptUrlIsVersioned(): void
    {
        $unversioned = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(
            self::root() . '/templates',
            \FilesystemIterator::SKIP_DOTS
        ));
        foreach ($files as $file) {
            if (!$file instanceof \SplFileInfo || $file->getExtension() !== 'twig') {
                continue;
            }
            preg_match_all('#(?:href|src)="[^"]*/assets/(?:css|js)/([^"]+)"#', (string) file_get_contents($file->getPathname()), $m);
            foreach ($m[1] as $url) {
                if (!str_ends_with($url, "?v={{ version|default('')|url_encode }}")) {
                    $unversioned[] = $file->getFilename() . ' → ' . $url;
                }
            }
        }

        self::assertSame([], $unversioned);
    }

    /** Les fichiers préchargés le sont sans version : le repli hors ligne doit l'ignorer. */
    public function testServiceWorkerFallbackIgnoresTheVersion(): void
    {
        self::assertStringContainsString('ignoreSearch: true', self::source('public/service-worker.js'));
    }

    /**
     * Les interrupteurs hors menu (HMAC, réglages) reprenaient la position absolue de ceux du menu :
     * neuf interrupteurs empilés au même point, toujours gris même activés.
     */
    public function testSwitchesOutsideTheMenuAreInlineAndShowTheirState(): void
    {
        foreach (['templates/supervision.twig', 'templates/admin/hmac_audit.twig'] as $template) {
            preg_match_all('/<label class="(page-nav-toggle[^"]*)"[^>]*>\s*<input type="checkbox"([^>]*)/', self::source($template), $m, PREG_SET_ORDER);
            self::assertNotEmpty($m);
            foreach ($m as [, $class, $input]) {
                if (!str_contains($input, 'page-nav-cb')) {
                    self::assertStringContainsString('page-nav-toggle--inline', $class, $template . ' : ' . $input);
                }
            }
        }
        $css = self::source('public/assets/css/supervision-styles.css');
        self::assertMatchesRegularExpression('/\.page-nav-toggle--inline \{\s*position: relative;/', $css);
        self::assertStringContainsString('.page-nav-toggle input:checked + .page-nav-slider {', $css);
        self::assertStringContainsString('supervision-styles.css', self::source('templates/admin/hmac_audit.twig'));
    }

    /** Sur fond d'accent, la règle générale des liens en thème sombre donnait accent sur accent. */
    public function testActivePillStaysReadableInDarkTheme(): void
    {
        self::assertMatchesRegularExpression(
            '/\[data-theme="dark"\] #wrapper:not\(\.control-wrapper\) a\.preset-pill\.is-active[^{]*\{\s*color: var\(--text-inverse\) !important;/',
            self::source('public/assets/css/display-presets.css')
        );
    }
}
