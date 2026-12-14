<?php

declare(strict_types=1);

namespace App\Controller\Rpi;

use App\Controller\AbstractDataController;
use App\Display\Catalog\RpiCatalog;
use App\Display\PageCatalog;
use App\Repository\RpiSensorRepository;
use App\Security\AuthService;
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
 * clé invalide : appareil par défaut, {@see RpiDeviceDirectory::defaultKeyOf()}). Un Raspberry
 * réservé aux admins (6.69.0, `iotDevices.admin_only`) n'est ni listé ni ouvrable par les autres. Toute la page
 * est limitée à cet appareil — cartes, graphiques, alerte « capteur figé », export CSV (le
 * formulaire de période garde `?device=`) et polling temps réel (`?device=` ajouté aux appels).
 */
class RpiDataController extends AbstractDataController
{
    /** Clé de l'appareil affiché (fixée sur la copie de rendu, cf. show()). */
    private ?string $deviceKey = null;

    /** Visiteur administrateur (voit aussi les Raspberry réservés aux admins). */
    private bool $isAdmin = false;

    /** @var array<string, string>|null colonne => libellé des mesures non reçues (calculé une fois) */
    private ?array $unmeasured = null;

    /** Fenêtre (jours avant la dernière mesure) pour décider qu'une mesure est « reçue ». */
    public const MEASURED_WINDOW_DAYS = 7;

    public function __construct(
        TemplateRenderer $renderer,
        private RpiSensorRepository $rpiRepo,
        CsrfService $csrfService,
        DateRangeExtractor $dateRangeExtractor,
        CsvExportService $csvExportService,
        ChartDataService $chartDataService,
        DisplayPresetService $displayPresets,
        private RpiDeviceDirectory $directory,
        private AuthService $authService,
    ) {
        parent::__construct($renderer, $rpiRepo, $csrfService, $dateRangeExtractor, $csvExportService, $chartDataService, $displayPresets);
    }

    public function show(Request $request, Response $response): Response
    {
        $requested = $request->getQueryParams()['device'] ?? null;
        $requested = is_scalar($requested) ? trim((string) $requested) : '';
        $isAdmin = $this->authService->isAdmin();
        // Raspberry réservé aux admins demandé par un non-admin : traité comme une clé invalide
        // (appareil par défaut, sans rien révéler de l'appareil demandé).
        $key = RpiDeviceDirectory::isValidKey($requested) && $this->directory->isAccessible($requested, $isAdmin)
            ? $this->directory->canonicalKey($requested)
            : $this->directory->defaultKeyFor($isAdmin);

        // Copie de rendu : le contrôleur (partagé par le container) n'est jamais modifié.
        $scoped = clone $this;
        $scoped->deviceKey = $key;
        $scoped->isAdmin = $isAdmin;
        $scoped->sensorRepo = $this->rpiRepo->forDevice($key);

        return $scoped->renderScoped($request, $response);
    }

    private function renderScoped(Request $request, Response $response): Response
    {
        return parent::show($request, $response);
    }

    /**
     * N'afficher que ce que le Raspberry affiché mesure vraiment : une colonne sans aucune valeur
     * sur les 7 jours précédant sa dernière mesure (humidité d'un BMP280, WiFi d'un Pi en
     * Ethernet…) disparaît des cartes et des graphiques, quel que soit le preset.
     */
    protected function unavailableColumns(PageCatalog $catalog): array
    {
        return array_keys($this->unmeasured($catalog));
    }

    /**
     * @return array<string, string> colonne => libellé (ordre du catalogue)
     */
    private function unmeasured(PageCatalog $catalog): array
    {
        if ($this->unmeasured !== null) {
            return $this->unmeasured;
        }
        $labels = [];
        foreach ($catalog->blocks() as $block) {
            foreach ($block['cards'] as $card) {
                $labels[$card['key']] ??= $card['label'];
            }
            foreach ($block['chart']['series'] ?? [] as $series) {
                if ($series['column'] !== null) {
                    $labels[$series['column']] ??= $series['name'];
                }
            }
        }
        $present = array_flip($this->rpiRepo->forDevice($this->deviceKey)->columnsWithData(array_keys($labels), self::MEASURED_WINDOW_DAYS));

        return $this->unmeasured = array_diff_key($labels, $present);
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
        foreach ($this->directory->visibleEntries($this->isAdmin) as $entry) {
            $devices[] = $entry + ['online' => self::isOnline($entry['last_received'], $now)];
        }
        $current = $this->directory->entry($key);

        return $context + [
            'realtime_api_query' => $query,
            'rpi_devices' => $devices,
            'rpi_device' => $current + ['online' => self::isOnline($current['last_received'], $now)],
            'rpi_unmeasured' => array_values($this->unmeasured($this->catalog())),
            'rpi_unmeasured_keys' => array_keys($this->unmeasured($this->catalog())),
            'rpi_measured_window_days' => self::MEASURED_WINDOW_DAYS,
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
        return 'Raspberry Pi — capteurs d\'ambiance' . $testSuffix;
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
        return 'Aucune donnée pour le moment : aucun Raspberry Pi n\'a encore envoyé de mesures (température, '
            . 'pression et, selon le capteur, humidité). Cette page se remplira d\'elle-même dès leurs '
            . 'premiers envois.';
    }
}
