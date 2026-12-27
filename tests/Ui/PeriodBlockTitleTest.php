<?php

declare(strict_types=1);

namespace Tests\Ui;

use App\Display\Catalog\EnergieCatalog;
use App\Display\Catalog\Ffp3Catalog;
use App\Display\Catalog\MspCatalog;
use App\Display\Catalog\N3ppCatalog;
use App\Display\Catalog\RpiCatalog;
use App\Service\TemplateRenderer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Bloc de choix de la période (6.76.1) : même intitulé sur toutes les pages de suivi et dans l'éditeur d'affichage. */
final class PeriodBlockTitleTest extends TestCase
{
    /** @return iterable<string, array{string}> */
    public static function templates(): iterable
    {
        yield 'aquaponie' => ['aquaponie.twig'];
        yield 'aquaponie, vue classique' => ['aquaponie_alt.twig'];
    }

    /**
     * Bloc commun : potager, élevage, énergie, Raspberry (avec formulaire), Poissonglouton (sans).
     *
     * @param array<string, mixed> $context
     */
    private static function sharedBlock(array $context = []): string
    {
        return (new TemplateRenderer(dirname(__DIR__, 2) . '/templates', false))->render('partials/_filter_health_row.twig', $context + [
            'form_id' => 'f', 'data_config' => ['form_action' => '/x'], 'start_date' => '2026-12-26 10:00:00',
            'end_date' => '2026-12-26 16:00:00', 'duration_str' => '6 h', 'measure_count' => 1, 'csrf_field' => '',
        ]);
    }

    public function testSharedBlockIsNamedAfterWhatItDoes(): void
    {
        self::assertBlock(self::sharedBlock());
    }

    /** Sans formulaire, rien à choisir : le titre ne doit pas le laisser croire. */
    public function testReadOnlyBlockDoesNotInviteToChoose(): void
    {
        $html = self::sharedBlock(['show_filter_form' => false]);

        self::assertStringContainsString('<h3>Période affichée</h3>', $html);
        self::assertStringNotContainsString('Choisir la période', $html);
        self::assertStringNotContainsString('<form', $html);
    }

    #[DataProvider('templates')]
    public function testBlockIsNamedAfterWhatItDoes(string $template): void
    {
        self::assertBlock((string) file_get_contents(dirname(__DIR__, 2) . '/templates/' . $template));
    }

    private static function assertBlock(string $html): void
    {
        self::assertMatchesRegularExpression(
            '#<div class="filter-header">\s*<i class="fas fa-calendar-days"></i>\s*<h3>Choisir la période</h3>#',
            $html
        );
        self::assertMatchesRegularExpression('#<div class="custom-filter-title">\s*<i [^>]*></i>\s*Autres dates\s*</div>#', $html);
        self::assertStringNotContainsString('Filtrage des données', $html);
        self::assertStringNotContainsString('Période personnalisée', $html);
    }

    public function testDisplayEditorUsesTheSameWords(): void
    {
        foreach ([new Ffp3Catalog(), new MspCatalog(), new N3ppCatalog(), new EnergieCatalog(), new RpiCatalog()] as $catalog) {
            $blocks = array_values(array_filter($catalog->blocks(), static fn (array $b): bool => in_array($b['id'], ['filtre', 'filtrage'], true)));
            self::assertCount(1, $blocks, $catalog::class);
            self::assertSame('Période et état du système', $blocks[0]['title'], $catalog::class);
            self::assertSame('fa-calendar-days', $blocks[0]['icon'], $catalog::class);
        }
    }
}
