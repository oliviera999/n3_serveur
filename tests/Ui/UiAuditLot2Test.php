<?php

declare(strict_types=1);

namespace Tests\Ui;

use App\Display\Catalog\Ffp3Catalog;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Lot 2 de l'audit UI/UX (6.74.0) : sécurité des commandes, contrastes, clavier, noms accessibles
 * et sens de lecture des niveaux d'eau — docs/AUDIT_UI_UX_2026-12.md.
 */
final class UiAuditLot2Test extends TestCase
{
    private const DATA_TEMPLATES = [
        'templates/partials/_filter_health_row.twig',
    ];

    private static function source(string $path): string
    {
        $content = file_get_contents(dirname(__DIR__, 2) . '/' . $path);
        self::assertIsString($content, $path . ' illisible');

        return $content;
    }

    /** Le compteur de repas est cumulatif : renvoyer la commande après une réponse perdue donne un repas de plus. */
    public function testManualFeedIsNeverSentTwiceForOnePress(): void
    {
        $js = self::source('public/assets/js/control-actions.js');
        self::assertSame(1, preg_match('/async sendManualFeed\(.*?\n    \}\n/s', $js, $m));
        self::assertStringContainsString('{ retries: 1 }', $m[0]);
        self::assertStringContainsString('readFeedCounter(gpio)', $m[0], 'une réponse perdue doit être vérifiée sur le compteur');
    }

    public function testStoppingTheAquariumPumpAsksForConfirmation(): void
    {
        $template = self::source('templates/control.twig');
        self::assertMatchesRegularExpression('/output\.gpio == 16 %\} data-confirm-off="[^"]+"/', $template);
        self::assertMatchesRegularExpression('/<select class="pump-force-select"[^>]* data-confirm-off="[^"]+"/', $template);

        $js = self::source('public/assets/js/control-actions.js');
        foreach (['toggleOutput(element)', 'setPumpForceMode(element)'] as $method) {
            self::assertSame(1, preg_match('/^    ' . preg_quote($method, '/') . ' \{.*?\n    \}\n/ms', $js, $m), $method);
            self::assertStringContainsString('message: element.dataset.confirmOff', $m[0], $method);
        }
    }

    /** @return iterable<string, array{string, string, string, float}> */
    public static function contrastPairs(): iterable
    {
        foreach (['light', 'dark'] as $theme) {
            foreach (['--text-primary', '--text-secondary', '--text-muted', '--accent-primary', '--accent-secondary', '--footer-color'] as $text) {
                foreach (['--bg-card', '--bg-secondary'] as $background) {
                    yield "$theme : $text sur $background" => [$theme, $text, $background, 4.5];
                }
            }
            yield "$theme : texte blanc sur --accent-solid" => [$theme, '#ffffff', '--accent-solid', 4.5];
        }
    }

    /** WCAG 2.1, critère 1.4.3 (https://www.w3.org/TR/WCAG21/#contrast-minimum). */
    #[DataProvider('contrastPairs')]
    public function testThemeColoursAreReadable(string $theme, string $text, string $background, float $minimum): void
    {
        $a = self::luminance(self::colour($theme, $text));
        $b = self::luminance(self::colour($theme, $background));

        self::assertGreaterThanOrEqual($minimum, (max($a, $b) + 0.05) / (min($a, $b) + 0.05));
    }

    /** Une couleur écrite en dur échappe au thème sombre et aux contrastes vérifiés ci-dessus. */
    public function testBrandColoursOfTextsComeFromTheTheme(): void
    {
        $hardcoded = [];
        foreach (glob(dirname(__DIR__, 2) . '/public/assets/css/*.css') ?: [] as $file) {
            if (preg_match_all('/(?<![\w-])color:\s*#(?:008B74|FF6300)\b/i', (string) file_get_contents($file), $m) > 0) {
                $hardcoded[basename($file)] = count($m[0]);
            }
        }

        self::assertSame([], $hardcoded);
    }

    /** L'interrupteur dessiné est un <span> : la case, elle, est invisible et son contour aussi. */
    public function testKeyboardFocusIsVisibleOnSwitchesAndFields(): void
    {
        $css = self::source('public/assets/css/theme-variables.css');
        foreach ([
            '.modern-switch input:focus-visible + .modern-switch-slider',
            '.live-toggle-switch input:focus-visible + .live-toggle-slider',
            '.page-nav-toggle input:focus-visible + .page-nav-slider',
            '#wrapper select:focus-visible',
        ] as $selector) {
            self::assertStringContainsString($selector, $css);
        }
    }

    public function testLiveControlsHaveAnAccessibleName(): void
    {
        foreach (self::DATA_TEMPLATES as $template) {
            $html = self::source($template);
            foreach (['live-mode-toggle', 'auto-scroll-toggle', 'update-interval-selector'] as $id) {
                self::assertMatchesRegularExpression('/id="' . $id . '"[^>]*aria-label="[^"]+"/', $html, "$template : $id");
            }
        }
        self::assertMatchesRegularExpression('/id="scrubber"[^>]*aria-label="[^"]+"/', self::source('templates/gallery_timelapse.twig'));
    }

    public function testSupervisionFieldsHaveAnAccessibleName(): void
    {
        $html = self::source('templates/supervision.twig');
        preg_match_all('/<input type="checkbox" (?:class="page-nav-cb"|id="hmac)[^>]*>/', $html, $m);
        self::assertNotEmpty($m[0]);
        foreach ($m[0] as $input) {
            self::assertStringContainsString('aria-label="', $input);
        }
        self::assertStringContainsString('<label class="op-label" for="', $html, 'réglages rendus en JavaScript');
    }

    /** La mesure est une DISTANCE capteur → eau : axe inversé pour que la courbe monte avec l'eau. */
    public function testWaterCurveRisesWhenTheWaterRises(): void
    {
        $axis = null;
        $cards = [];
        foreach ((new Ffp3Catalog())->blocks() as $block) {
            if ($block['id'] === 'niveaux') {
                $axis = $block['chart']['yAxis'][0];
                $cards = $block['cards'];
            }
        }
        self::assertIsArray($axis);
        self::assertTrue($axis['reversed'] ?? false);
        self::assertStringContainsString('Distance capteur → eau', $axis['title']['text']);
        foreach ($cards as $card) {
            self::assertStringContainsString('distance capteur → eau', $card['hint'] ?? '', $card['key']);
        }
    }

    /** Texte blanc sur bandeaux, en-têtes de tableau et boutons en dégradé : 4,5:1 sur chaque couleur du dégradé. */
    public function testWhiteTextStaysReadableOnGradients(): void
    {
        $gradients = [
            'common-data.css' => ['.info-banner', '.modern-table th'],
            'control-styles.css' => ['.feed-trigger-btn', '.trigger-ota-btn.is-success', '.trigger-ota-btn.is-error',
                '#control-sync-badge.connecting', '#control-sync-badge.online', '#control-sync-badge.offline', '#control-sync-badge.error',
                '#control-sync-badge.warning', '#control-sync-badge.paused'],
        ];
        foreach ($gradients as $file => $selectors) {
            $css = self::source("public/assets/css/$file");
            foreach ($selectors as $selector) {
                self::assertSame(1, preg_match('/^' . preg_quote($selector, '/') . ' \{[^}]*linear-gradient\(([^;]+)\)/m', $css, $m), $selector);
                preg_match_all('/#[0-9a-f]{6}/i', $m[1], $stops);
                self::assertNotEmpty($stops[0], $selector);
                foreach ($stops[0] as $stop) {
                    self::assertGreaterThanOrEqual(4.5, 1.05 / (self::luminance($stop) + 0.05), "$selector $stop");
                }
            }
            self::assertDoesNotMatchRegularExpression('/\[data-theme="dark"\] \.info-banner \{[^}]*--accent-primary/', $css);
        }
    }

    private static function colour(string $theme, string $value): string
    {
        if ($value[0] === '#') {
            return $value;
        }
        $css = self::source('public/assets/css/theme-variables.css');
        [$light, $dark] = explode('[data-theme="dark"] {', $css, 2);
        $scopes = $theme === 'dark' ? [explode('}', $dark, 2)[0], $light] : [$light];
        foreach ($scopes as $scope) {
            if (preg_match('/' . $value . ':\s*(#[0-9a-f]{6});/i', $scope, $m) === 1) {
                return $m[1];
            }
        }
        self::fail("$value introuvable ($theme)");
    }

    private static function luminance(string $hex): float
    {
        $channels = array_map(static function (string $pair): float {
            $c = hexdec($pair) / 255;

            return $c <= 0.04045 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        }, str_split(ltrim($hex, '#'), 2));

        return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
    }
}
