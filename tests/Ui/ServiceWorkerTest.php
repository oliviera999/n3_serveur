<?php

declare(strict_types=1);

namespace Tests\Ui;

use PHPUnit\Framework\TestCase;

/**
 * Service worker de l'application installée (6.72.1). Incident du 26/12/2026 : téléphone sans accès
 * au serveur → une page d'accueil enregistrée des semaines plus tôt s'affichait comme si elle était
 * à jour, avec le statut « Erreur ».
 */
final class ServiceWorkerTest extends TestCase
{
    private function source(): string
    {
        return (string) file_get_contents(dirname(__DIR__, 2) . '/public/service-worker.js');
    }

    public function testNoHtmlPageIsPrecached(): void
    {
        self::assertSame(1, preg_match('/const STATIC_ASSETS = \[(.*?)\];/s', $this->source(), $m));
        preg_match_all("/'([^']+)'/", $m[1], $urls);

        self::assertNotEmpty($urls[1]);
        foreach ($urls[1] as $url) {
            self::assertMatchesRegularExpression('#^/(assets/|manifest\.json$)#', $url, 'page HTML pré-cachée : ' . $url);
        }
    }

    public function testUnreachableServerShowsAnExplicitPage(): void
    {
        $source = $this->source();
        self::assertStringContainsString('Serveur injoignable', $source);
        self::assertStringNotContainsString("caches.match('/')", $source, 'pas de repli sur une ancienne page');
    }

    /** La CSP du worker (`connect-src 'self'`) refuse ses fetch vers d'autres domaines (Google Fonts). */
    public function testCrossOriginRequestsAreLeftToTheBrowser(): void
    {
        self::assertStringContainsString('url.origin !== self.location.origin', $this->source());
    }
}
