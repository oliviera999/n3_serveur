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
use App\Service\TemplateRenderer;
use App\Util\RealtimeUrlHelper;

/**
 * Page publique du Raspberry Pi + BME280 (`/rpi` en prod, `/rpi-test` en rpi_test) :
 * cartes live, polling temps réel et graphiques Highstock, sur le même schéma que le
 * banc énergie. Affichage décrit par RpiCatalog.
 */
class RpiDataController extends AbstractDataController
{
    public function __construct(
        TemplateRenderer $renderer,
        RpiSensorRepository $sensorRepo,
        CsrfService $csrfService,
        DateRangeExtractor $dateRangeExtractor,
        CsvExportService $csvExportService,
        ChartDataService $chartDataService,
        DisplayPresetService $displayPresets,
    ) {
        parent::__construct($renderer, $sensorRepo, $csrfService, $dateRangeExtractor, $csvExportService, $chartDataService, $displayPresets);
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
        return 'rpi_data';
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
