<?php

declare(strict_types=1);

namespace Tests\Ui;

use App\Service\TemplateRenderer;
use PHPUnit\Framework\TestCase;

/**
 * Lot 3 de l'audit UI/UX (6.75.0) : première mesure visible plus tôt, choix de la période au-dessus
 * des graphiques, filtre de période lisible — docs/AUDIT_UI_UX_2026-12.md.
 */
final class UiAuditLot3Test extends TestCase
{
    private static function source(string $path): string
    {
        $content = file_get_contents(dirname(__DIR__, 2) . '/' . $path);
        self::assertIsString($content, $path . ' illisible');

        return $content;
    }

    /**
     * @param array<string, mixed> $nav
     * @param array<string, mixed> $context
     */
    private static function periodBar(array $nav = [], array $context = []): string
    {
        $renderer = new TemplateRenderer(dirname(__DIR__, 2) . '/templates', false);

        return $renderer->render('partials/_period_nav.twig', $context + [
            'period_nav' => $nav + [
                'mode' => 'default', 'window' => null, 'offset' => 0, 'has_prev' => true, 'has_next' => false,
                'prev_offset' => null, 'next_offset' => null, 'width_seconds' => 21600,
            ],
            'request_method' => 'GET',
            'start_date' => new \DateTimeImmutable('2026-12-26 08:00:00'),
            'end_date' => new \DateTimeImmutable('2026-12-26 14:00:00'),
            'measure_count' => 12,
            'layout' => ['blocks' => [['type' => 'filter_health']]],
        ]);
    }

    public function testPeriodBarOffersEveryWindowAsAPlainLink(): void
    {
        $html = self::periodBar();
        foreach (['1h', '3h', '6h', '12h', '1d', '7d', '30d'] as $window) {
            self::assertStringContainsString('href="?window=' . $window . '"', $html);
        }
    }

    /** La fenêtre par défaut (6 h ou 24 h selon la page) est signalée et permet de reculer dans le temps. */
    public function testDefaultPeriodIsHighlightedAndNavigable(): void
    {
        $html = self::periodBar();
        self::assertSame(1, preg_match_all('/aria-current="true"/', $html));
        self::assertMatchesRegularExpression('/href="\?window=6h"[^>]*aria-current="true"/', $html);
        self::assertStringContainsString('href="?window=6h&amp;offset=1"', $html);
        self::assertStringNotContainsString('href="#"', $html);
        self::assertStringNotContainsString('Revenir', $html);
    }

    public function testOlderWindowLinksBothWays(): void
    {
        $html = self::periodBar([
            'mode' => 'window', 'window' => '1d', 'offset' => 2, 'has_next' => true,
            'prev_offset' => 3, 'next_offset' => 1, 'width_seconds' => 86400,
        ]);
        self::assertStringContainsString('href="?window=1d&amp;offset=3"', $html);
        self::assertStringContainsString('href="?window=1d&amp;offset=1"', $html);
        self::assertStringContainsString('Revenir', $html);
    }

    /** Dates choisies à la main (POST) : aucune durée n'est cochée, même si la largeur correspond. */
    public function testCustomDatesDoNotHighlightAWindow(): void
    {
        $html = self::periodBar([], ['request_method' => 'POST']);
        self::assertStringNotContainsString('aria-current', $html);
        self::assertStringNotContainsString('offset=', $html);
        self::assertStringContainsString('Revenir', $html);
    }

    public function testPeriodLinksKeepPresetAndDevice(): void
    {
        $html = self::periodBar([], ['requested_preset' => 'simple', 'rpi_device' => ['key' => 'pi salle']]);
        self::assertStringContainsString('href="?window=1h&amp;preset=simple&amp;device=pi%20salle"', $html);
        self::assertStringContainsString('href="?window=6h&amp;offset=1&amp;preset=simple&amp;device=pi%20salle"', $html);
    }

    public function testCustomDatesLinkOnlyWhenTheFormIsOnThePage(): void
    {
        self::assertStringContainsString('href="#periode"', self::periodBar());
        self::assertStringNotContainsString('href="#periode"', self::periodBar([], ['layout' => ['blocks' => [['type' => 'chart']]]]));
        self::assertStringContainsString('id="periode"', self::source('templates/partials/_filter_health_row.twig'));
    }

    public function testEmptyPeriodIsAnnounced(): void
    {
        self::assertStringContainsString('Aucune mesure', self::periodBar([], ['measure_count' => 0]));
        self::assertStringNotContainsString('Aucune mesure', self::periodBar());
    }

    public function testPeriodBarComesBeforeTheCharts(): void
    {
        $page = self::source('templates/monitoring_page.twig');
        $bar = strpos($page, 'partials/_period_nav.twig');
        self::assertIsInt($bar);
        self::assertLessThan(strpos($page, 'layout.blocks'), $bar);
        self::assertStringNotContainsString('setPeriod', self::source('templates/partials/_filter_health_row.twig'));

        $tides = self::source('templates/tide_stats.twig');
        self::assertLessThan(strpos($tides, '<h3>Résultats principaux</h3>'), strpos($tides, 'class="quick-filters"'));
    }

    /** Une mesure reçue en direct ne doit pas s'ajouter au graphique d'une période passée. */
    public function testLiveReadingsStayOutOfPastPeriods(): void
    {
        $page = self::source('templates/monitoring_page.twig');
        self::assertStringContainsString("{% set shows_latest = period_nav.offset|default(0) == 0 and period_nav.mode|default('default') != 'explicit' and request_method|default('GET') != 'POST' %}", $page);
        self::assertMatchesRegularExpression('/\{% if shows_latest and [^%]*%\}\s*\{% include \'partials\/_chart_init_js\.twig\'/', $page);
    }

    public function testPoissongloutonShowsItsCountersFirst(): void
    {
        $page = self::source('templates/pgl_stats.twig');
        self::assertLessThan(strpos($page, 'partials/_filter_health_row.twig'), strpos($page, 'partials/_stat_cards.twig'));
    }

    public function testDataPagesUseTheCompactHeader(): void
    {
        foreach (['monitoring_page', 'pgl_stats', 'tide_stats'] as $page) {
            self::assertStringContainsString('{% block wrapper_class %} data-page{% endblock %}', self::source("templates/$page.twig"));
        }
        self::assertStringContainsString('.data-page #header', self::source('public/assets/css/common-data.css'));
    }

    public function testFilterFormFitsItsCard(): void
    {
        $common = self::source('public/assets/css/common-data.css');
        self::assertDoesNotMatchRegularExpression('/\.datetime-grid \{ grid-template-columns: repeat\(2/', $common);
        self::assertDoesNotMatchRegularExpression('/\.datetime-grid|\.action-buttons/', self::source('public/assets/css/aquaponie.css'), 'copie locale des règles communes');
        $live = self::source('public/assets/css/realtime-styles.css');
        self::assertMatchesRegularExpression('/^\.action-buttons \{[^}]*flex-wrap: wrap;/m', $live);
        self::assertMatchesRegularExpression('/^\.live-control-label \{[^}]*white-space: nowrap;/m', $live);
    }

    /** main.css impose sa couleur aux boutons : texte foncé sur dégradé vert (2,6:1), oublié au lot 2. */
    public function testLoginButtonTextIsWhite(): void
    {
        self::assertMatchesRegularExpression('/^\.btn-login \{[^}]*color: #fff !important;/m', self::source('public/assets/css/login-styles.css'));
    }
}
