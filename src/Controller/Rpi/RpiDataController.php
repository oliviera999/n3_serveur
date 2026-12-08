<?php

declare(strict_types=1);

namespace App\Controller\Rpi;

use App\Controller\AbstractDataController;
use App\Display\Catalog\RpiCatalog;
use App\Display\PageCatalog;
use App\Repository\RpiSensorRepository;
use App\Security\CsrfService;
use App\Service\ChartDataService;
use App\Service\CsvExportService;
use App\Service\DateRangeExtractor;
use App\Service\DisplayPresetService;
use App\Service\Realtime\RpiRealtimeDataProvider;
use App\Service\Rpi\RpiDeviceDirectory;
use App\Service\TemplateRenderer;
use App\Util\RealtimeUrlHelper;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

/**
 * Page publique du Raspberry Pi + BME280 (`/rpi` en prod, `/rpi-test` en rpi_test) :
 * cartes live, polling temps réel et graphiques Highstock, sur le même schéma que le
 * banc énergie. Affichage décrit par RpiCatalog.
 *
 * MULTI-APPAREILS (6.67.0) : `?device=<clé>` choisit le Raspberry affiché (sans paramètre ou
 * clé invalide : appareil par défaut, {@see RpiDeviceDirectory::defaultKeyOf()}). Toute la page
 * est limitée à cet appareil — cartes, graphiques, alerte « capteur figé », export CSV (le
 * formulaire de période garde `?device=`) et polling temps réel (`?device=` ajouté aux appels).
 */
class RpiDataController extends AbstractDataController
{
    /** Clé de l'appareil affiché (fixée sur la copie de rendu, cf. show()). */
    private ?string $deviceKey = null;

    public function __construct(
        TemplateRenderer $renderer,
        private RpiSensorRepository $rpiRepo,
        CsrfService $csrfService,
        DateRangeExtractor $dateRangeExtractor,
        CsvExportService $csvExportService,
        ChartDataService $chartDataService,
        DisplayPresetService $displayPresets,
        private RpiDeviceDirectory $directory,
    ) {
        parent::__construct($renderer, $rpiRepo, $csrfService, $dateRangeExtractor, $csvExportService, $chartDataService, $displayPresets);
    }

    public function show(Request $request, Response $response): Response
    {
        $requested = $request->getQueryParams()['device'] ?? null;
        $requested = is_scalar($requested) ? trim((string) $requested) : '';
        $key = RpiDeviceDirectory::isValidKey($requested) ? $requested : $this->directory->defaultKey();

        // Copie de rendu : le contrôleur (partagé par le container) n'est jamais modifié.
        $scoped = clone $this;
        $scoped->deviceKey = $key;
        $scoped->sensorRepo = $this->rpiRepo->forDevice($key);

        return $scoped->renderScoped($request, $response);
    }

    private function renderScoped(Request $request, Response $response): Response
    {
        return parent::show($request, $response);
    }

    protected function decorateContext(array $context, Request $request): array
    {
        $key = $this->deviceKey ?? RpiDeviceDirectory::PRINCIPAL;
        $query = '?device=' . rawurlencode($key);

        // Formulaire de période / export CSV : garder l'appareil (et le preset éventuel).
        if (isset($context['data_config']) && is_array($context['data_config']) && isset($context['data_config']['form_action'])) {
            $action = (string) $context['data_config']['form_action'];
            $context['data_config']['form_action'] = $action . (str_contains($action, '?') ? '&' : '?') . 'device=' . rawurlencode($key);
        }

        $now = time();
        $devices = [];
        foreach ($this->directory->all() as $entry) {
            $devices[] = $entry + ['online' => self::isOnline($entry['last_received'], $now)];
        }
        $current = $this->directory->entry($key);

        return $context + [
            'realtime_api_query' => $query,
            'rpi_devices' => $devices,
            'rpi_device' => $current + ['online' => self::isOnline($current['last_received'], $now)],
        ];
    }

    /** En ligne si la dernière réception date de moins de 300 s (même seuil que l'API). */
    private static function isOnline(?string $lastReceived, int $now): bool
    {
        $ts = $lastReceived !== null ? strtotime($lastReceived) : false;

        return $ts !== false && ($now - $ts) < RpiRealtimeDataProvider::ONLINE_THRESHOLD_SECONDS;
    }

    protected function catalog(): PageCatalog
    {
        return new RpiCatalog();
    }

    protected function getTemplateName(): string
    {
        return 'rpi_data.twig';
    }

    protected function getPageTitle(string $testSuffix): string
    {
        return 'Raspberry Pi — BME280' . $testSuffix;
    }

    protected function getNavActive(): string
    {
        return 'rpi';
    }

    protected function getCsvPrefix(): string
    {
        $key = $this->deviceKey;
        if ($key === null) {
            return 'rpi_data';
        }

        return 'rpi_data_' . ($key === RpiDeviceDirectory::PRINCIPAL ? 'principal' : $key);
    }

    protected function getRealtimeApiBase(string $environment): string
    {
        return RealtimeUrlHelper::getRpiRealtimeApiBase($environment);
    }

    protected function getTestEnvironmentName(): string
    {
        return 'rpi_test';
    }

    protected function getUnavailableHeading(): string
    {
        return 'Capteur Raspberry pas encore installé';
    }

    protected function getUnavailableMessage(): string
    {
        return 'Aucune donnée pour le moment : le Raspberry Pi et son capteur BME280 (température, '
            . 'humidité, pression) n\'envoient pas encore de mesures. Cette page se remplira '
            . 'd\'elle-même dès leurs premiers envois.';
    }
}
