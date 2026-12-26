<?php

declare(strict_types=1);

namespace Tests\Controller;

use App\Controller\NotFoundController;
use App\Service\TemplateRenderer;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Slim\Exception\HttpNotFoundException;
use Slim\Psr7\Factory\ServerRequestFactory;

/**
 * Page 404 (6.73.0) : page du site pour un navigateur, texte court pour les cartes et les robots.
 */
final class NotFoundControllerTest extends TestCase
{
    private string $previousLog = '';

    protected function setUp(): void
    {
        $this->previousLog = (string) ini_set('error_log', '/dev/null');
    }

    protected function tearDown(): void
    {
        ini_set('error_log', $this->previousLog);
    }

    private function call(string $method, ?string $accept): ResponseInterface
    {
        $request = (new ServerRequestFactory())->createServerRequest($method, 'https://example.test/inexistante');
        if ($accept !== null) {
            $request = $request->withHeader('Accept', $accept);
        }
        $controller = new NotFoundController(new TemplateRenderer(dirname(__DIR__, 2) . '/templates', false));

        return $controller($request, new HttpNotFoundException($request));
    }

    public function testBrowserGetsTheSitePageWithAWayBack(): void
    {
        $response = $this->call('GET', 'text/html,application/xhtml+xml,*/*;q=0.8');
        $body = (string) $response->getBody();

        self::assertSame(404, $response->getStatusCode());
        self::assertStringStartsWith('text/html', $response->getHeaderLine('Content-Type'));
        self::assertStringContainsString('Page introuvable', $body);
        self::assertStringContainsString("Retour à l'accueil", $body);
    }

    public function testDevicesKeepTheShortPlainText(): void
    {
        foreach ([['POST', 'text/html'], ['GET', null], ['GET', '*/*']] as [$method, $accept]) {
            $response = $this->call($method, $accept);
            self::assertSame(404, $response->getStatusCode());
            self::assertStringStartsWith('text/plain', $response->getHeaderLine('Content-Type'));
            self::assertSame('Not found.', (string) $response->getBody());
        }
    }
}
