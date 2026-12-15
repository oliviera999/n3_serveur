<?php

declare(strict_types=1);

namespace Tests\Ui;

use App\Service\TemplateRenderer;
use PHPUnit\Framework\TestCase;

/**
 * Page d'accueil (6.70.0) : carte « Capteurs d'ambiance » (Raspberry Pi), visible comme les autres
 * tuiles selon l'interrupteur de menu `rpi`, statut live agrégé sur la liste PUBLIQUE des Pi
 * (`/rpi/api/realtime/devices`, sans les Pi réservés aux admins).
 */
final class HomeRaspberryCardTest extends TestCase
{
    /**
     * @param array<string, bool> $navStates
     */
    private function render(array $navStates): string
    {
        $renderer = new TemplateRenderer(dirname(__DIR__, 2) . '/templates', false);

        return $renderer->render('home.twig', [
            'page_title' => 'n3 iot datas - olution',
            'nav_active' => 'home',
            'environment' => 'prod',
            'nav_states' => $navStates,
        ]);
    }

    public function testRaspberryCardFollowsTheMenuSwitch(): void
    {
        $html = $this->render(['rpi' => true]);
        self::assertStringContainsString('data-module="rpi-prod"', $html);
        self::assertStringContainsString("Capteurs d'ambiance", $html);
        self::assertStringContainsString('/rpi" class="project-link"', $html);
        self::assertStringContainsString('/rpi/api/realtime/devices', $html, 'statut sur la liste publique des Pi');

        self::assertStringNotContainsString('data-module="rpi-prod"', $this->render(['rpi' => false]));
    }
}
