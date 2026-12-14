<?php

declare(strict_types=1);

namespace App\Controller\Rpi;

use App\Config\TableConfig;
use App\Config\Version;
use App\Display\Catalog\RpiCatalog;
use App\Repository\RpiSensorRepository;
use App\Security\AuthService;
use App\Service\DisplayPresetService;
use App\Service\Realtime\RpiRealtimeDataProvider;
use App\Service\Rpi\RpiDeviceDirectory;
use App\Service\TemplateRenderer;
use App\Util\ResponseHelper;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

/**
 * Page de contrôle des Raspberry Pi (`/rpi-control` en prod, `/rpi-control-test` en rpi_test),
 * sur le modèle d'`/energie-control` (famille « mesure seule », pas de GPIO) — 6.69.0.
 *
 *  - tableau des Raspberry que la personne peut voir : état, dernière réception, mesures
 *    reçues / non reçues sur les 7 jours précédant la dernière mesure (ce que la page de suivi
 *    affiche), lien vers sa page ;
 *  - bascule « Réservé aux admins » (administrateurs uniquement, Pi déclarés) ;
 *  - éditeur des presets d'affichage `rpi` (communs à tous les Raspberry).
 *
 * Accès : opérateur et plus (session ou token), comme /energie-control.
 */
class RpiControlController
{
    public function __construct(
        private DisplayPresetService $displayPresets,
        private AuthService $authService,
        private TemplateRenderer $renderer,
        private RpiDeviceDirectory $directory,
        private RpiSensorRepository $rpiRepo,
    ) {
    }

    public function show(Request $request, Response $response): Response
    {
        if (!$this->authService->isAuthenticated()
            && !$this->authService->isAuthenticatedByToken($request->getQueryParams())) {
            $redirect = '/login?redirect=' . urlencode($request->getUri()->getPath());

            return $response->withHeader('Location', $redirect)->withStatus(302);
        }
        if (!$this->authService->canAccessControl()) {
            return ResponseHelper::text($response, 'Accès réservé aux opérateurs.', 403);
        }

        $catalog = $this->displayPresets->catalog('rpi') ?? new RpiCatalog();
        $environment = TableConfig::getEnvironment();
        $isAdmin = $this->authService->isAdmin();
        $pagePath = $catalog->monitoringUrl($environment);

        $html = $this->renderer->render('rpi_control.twig', [
            'page_title' => 'Contrôle — Raspberry Pi' . ($environment === 'rpi_test' ? ' (TEST)' : ''),
            'nav_active' => 'rpi_control',
            'environment' => $environment,
            'version' => Version::getWithPrefix(),
            'rpi_is_admin' => $isAdmin,
            'rpi_page_path' => $pagePath,
            'rpi_devices' => $this->deviceRows($catalog, $isAdmin),
            'measured_window_days' => RpiDataController::MEASURED_WINDOW_DAYS,
            'display_presets' => $this->displayPresets->editorData($catalog, $environment),
            'display_presets_api' => '/api/display-presets/rpi',
        ]);
        $response->getBody()->write($html);

        return $response->withHeader('Content-Type', 'text/html; charset=utf-8');
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function deviceRows(\App\Display\PageCatalog $catalog, bool $isAdmin): array
    {
        $labels = [];
        foreach ($catalog->blocks() as $block) {
            foreach ($block['cards'] as $card) {
                $labels[$card['key']] ??= $card['label'];
            }
        }

        $now = time();
        $rows = [];
        foreach ($this->directory->visibleEntries($isAdmin) as $entry) {
            $present = $entry['last_reading'] !== null
                ? $this->rpiRepo->forDevice($entry['key'])->columnsWithData(array_keys($labels), RpiDataController::MEASURED_WINDOW_DAYS)
                : [];
            $ts = $entry['last_received'] !== null ? strtotime((string) $entry['last_received']) : false;
            $rows[] = $entry + [
                'online' => $ts !== false && ($now - $ts) < RpiRealtimeDataProvider::ONLINE_THRESHOLD_SECONDS,
                'measured' => array_values(array_intersect_key($labels, array_flip($present))),
                'unmeasured' => $entry['last_reading'] !== null
                    ? array_values(array_diff_key($labels, array_flip($present)))
                    : [],
            ];
        }

        return $rows;
    }
}
