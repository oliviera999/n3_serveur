<?php

declare(strict_types=1);

namespace App\Controller;

use App\Config\TableConfig;
use App\Service\TemplateRenderer;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Slim\Psr7\Response as SlimResponse;
use Throwable;

/**
 * Gestionnaire 404 de Slim : page du site pour un navigateur (GET acceptant explicitement text/html),
 * texte court pour les cartes ESP32, les scripts et les robots.
 */
class NotFoundController
{
    public function __construct(private TemplateRenderer $renderer)
    {
    }

    public function __invoke(Request $request, Throwable $exception): Response
    {
        error_log(sprintf('[%s] [n3-iot 404] %s %s', date('Y-m-d H:i:s'), $request->getMethod(), (string) $request->getUri()));

        $response = (new SlimResponse())->withStatus(404);
        if ($request->getMethod() === 'GET' && str_contains($request->getHeaderLine('Accept'), 'text/html')) {
            try {
                $html = $this->renderer->render('error_page.twig', [
                    'page_title' => 'Page introuvable - n3 iot',
                    'heading' => 'Page introuvable',
                    'message' => 'La page demandée n\'existe pas ou a été déplacée.',
                    'nav_active' => 'none', // vide → layout.twig retomberait sur « Accueil »
                    'environment' => TableConfig::getDefaultEnvironment(),
                ]);
                $response->getBody()->write($html);

                return $response->withHeader('Content-Type', 'text/html; charset=utf-8');
            } catch (Throwable $e) {
                error_log('[n3-iot 404] page non rendue : ' . $e->getMessage());
            }
        }

        $response->getBody()->write('Not found.');

        return $response->withHeader('Content-Type', 'text/plain; charset=utf-8');
    }
}
