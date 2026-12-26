<?php

declare(strict_types=1);

namespace Tests\Ui;

use App\Service\TemplateRenderer;
use PHPUnit\Framework\TestCase;

/**
 * Page d'accueil (6.72.1) : texte valable quelles que soient les cartes masquées, heures de Casablanca.
 */
final class HomePageTest extends TestCase
{
    private function render(): string
    {
        $renderer = new TemplateRenderer(dirname(__DIR__, 2) . '/templates', false);

        return $renderer->render('home.twig', [
            'page_title' => 'n3 iot datas - olution',
            'nav_active' => 'home',
            'environment' => 'prod',
            'nav_states' => ['potager' => false, 'elevage' => false, 'pgl' => false],
        ]);
    }

    public function testIntroDoesNotAnnounceHiddenProjectsNorAnUnusedStatus(): void
    {
        $html = $this->render();
        self::assertStringNotContainsStringIgnoringCase('trois écosystèmes', $html);
        self::assertStringNotContainsString('🟠', $html);
        self::assertStringContainsString('mailto:oarnould@lyceelyautey.org', $html);
    }

    public function testStatusTimeUsesTheServerEpochInCasablancaTime(): void
    {
        $html = $this->render();
        self::assertStringContainsString("timeZone: 'Africa/Casablanca'", $html);
        self::assertStringContainsString('last_reading_ts', $html);
    }
}
