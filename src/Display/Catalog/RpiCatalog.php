<?php

declare(strict_types=1);

namespace App\Display\Catalog;

use App\Display\PageCatalog;

/**
 * Catalogue d'affichage de la page de suivi des Raspberry Pi (capteur d'ambiance BME280 ou BMP280).
 * Les cartes et séries d'une mesure jamais reçue du Pi affiché sont masquées par
 * RpiDataController::unavailableColumns() (6.69.0) : humidité absente d'un BMP280, WiFi d'un Pi en Ethernet…
 */
final class RpiCatalog extends PageCatalog
{
    private const TEMP = '#e74c3c';
    private const HUMID = '#3498db';
    private const PRESS = '#8e44ad';
    private const CPU = '#c0392b';

    public function pageKey(): string
    {
        return 'rpi';
    }

    public function label(): string
    {
        return 'Raspberry Pi (capteurs d\'ambiance)';
    }

    /**
     * Ordre = ordre des séries des graphiques. TempAir en tête : colonne de
     * référence du sous-échantillonnage.
     */
    public function chartColumns(): array
    {
        return ['TempAir', 'Humidite', 'Pression', 'TempCpu', 'ChargeCpu'];
    }

    public function statsColumns(): array
    {
        return ['TempAir', 'Humidite', 'Pression', 'TempCpu', 'ChargeCpu', 'Rssi', 'I2cErreurs'];
    }

    public function pageConfig(string $environment): array
    {
        $isTest = $environment === 'rpi_test';

        return [
            'hero_title' => 'Raspberry Pi — capteurs d\'ambiance',
            'hero_icon' => 'fa-temperature-half',
            'hero_subtitle' => 'Température, pression atmosphérique et, quand le capteur le permet, humidité de l\'air : '
                . 'chaque Raspberry Pi lit un petit capteur d\'ambiance (BME280 ou BMP280) relié en I²C et envoie ses '
                . 'mesures au serveur toutes les minutes. Choisissez un Raspberry : seules les mesures qu\'il envoie '
                . 'vraiment sont affichées.',
            'form_action' => $isTest ? '/rpi-test' : '/rpi',
            'form_id' => 'rpiFilterForm',
            'test_env' => 'rpi_test',
            'table_label' => $isTest ? 'rpiDataTest' : 'rpiData',
            'footer_text' => 'Raspberry Pi (capteurs d\'ambiance)',
            'uptime_label' => 'Uptime (24 h)',
        ];
    }

    public function monitoringUrl(string $environment): string
    {
        return $environment === 'rpi_test' ? '/rpi-test' : '/rpi';
    }

    protected function defineBlocks(): array
    {
        return [
            [
                'id' => 'ambiance',
                'title' => 'Température et humidité',
                'icon' => 'fa-thermometer-half',
                'cards' => [
                    ['key' => 'TempAir', 'label' => 'Température air', 'icon' => 'fa-thermometer-half', 'color' => self::TEMP, 'unit' => '°C', 'decimals' => 1, 'stuck_check' => true],
                    ['key' => 'Humidite', 'label' => 'Humidité relative', 'icon' => 'fa-tint', 'color' => self::HUMID, 'unit' => '%', 'decimals' => 1, 'stuck_check' => true],
                ],
                'chart' => [
                    'id' => 'chart-ambiance',
                    'yAxis' => [
                        ['title' => ['text' => 'Température (°C)'], 'opposite' => false],
                        ['title' => ['text' => 'Humidité (%)'], 'opposite' => true, 'min' => 0, 'max' => 100],
                    ],
                    'series' => [
                        ['column' => 'TempAir', 'name' => 'Température', 'type' => 'areaspline', 'color' => self::TEMP, 'fill' => [231, 76, 60, 0.20, 0.03], 'tooltip' => ['valueDecimals' => 1, 'valueSuffix' => ' °C']],
                        ['column' => 'Humidite', 'name' => 'Humidité', 'color' => self::HUMID, 'yAxis' => 1, 'tooltip' => ['valueDecimals' => 1, 'valueSuffix' => ' %']],
                    ],
                ],
            ],
            [
                'id' => 'pression',
                'title' => 'Pression atmosphérique',
                'icon' => 'fa-tachometer-alt',
                'cards' => [
                    ['key' => 'Pression', 'label' => 'Pression (au capteur)', 'icon' => 'fa-tachometer-alt', 'color' => self::PRESS, 'unit' => 'hPa', 'decimals' => 1, 'stuck_check' => true],
                ],
                'chart' => [
                    'id' => 'chart-pression',
                    'yAxis' => [['title' => ['text' => 'Pression (hPa)'], 'opposite' => false]],
                    'tooltip' => ['valueDecimals' => 1, 'valueSuffix' => ' hPa'],
                    'series' => [
                        ['column' => 'Pression', 'name' => 'Pression', 'type' => 'spline', 'color' => self::PRESS],
                    ],
                ],
            ],
            [
                'id' => 'systeme',
                'title' => 'Raspberry Pi',
                'icon' => 'fa-microchip',
                'simple' => false,
                'cards' => [
                    ['key' => 'TempCpu', 'label' => 'Température CPU', 'icon' => 'fa-microchip', 'color' => self::CPU, 'unit' => '°C', 'decimals' => 1],
                    ['key' => 'ChargeCpu', 'label' => 'Charge CPU (1 min)', 'icon' => 'fa-gauge-high', 'color' => '#d35400', 'decimals' => 2],
                    ['key' => 'Rssi', 'label' => 'Signal WiFi', 'icon' => 'fa-wifi', 'color' => '#2c3e50', 'unit' => 'dBm', 'if_present' => true],
                    ['key' => 'I2cErreurs', 'label' => 'Lectures du capteur en échec', 'icon' => 'fa-triangle-exclamation', 'color' => '#7f8c8d'],
                ],
                'chart' => [
                    'id' => 'chart-systeme',
                    'yAxis' => [
                        ['title' => ['text' => 'Température CPU (°C)'], 'opposite' => false],
                        ['title' => ['text' => 'Charge CPU'], 'opposite' => true, 'min' => 0],
                    ],
                    'series' => [
                        ['column' => 'TempCpu', 'name' => 'Temp. CPU', 'color' => self::CPU, 'tooltip' => ['valueDecimals' => 1, 'valueSuffix' => ' °C']],
                        ['column' => 'ChargeCpu', 'name' => 'Charge CPU', 'color' => '#d35400', 'lineWidth' => 1, 'yAxis' => 1, 'tooltip' => ['valueDecimals' => 2]],
                    ],
                ],
            ],
            [
                'id' => 'capteur',
                'type' => self::BLOCK_CUSTOM,
                'title' => 'Capteur et script',
                'icon' => 'fa-microchip',
                'simple' => false,
                'options' => ['template' => 'partials/blocks/custom/_rpi_caption.twig'],
            ],
            [
                'id' => 'filtrage',
                'type' => self::BLOCK_FILTER_HEALTH,
                'title' => 'Filtrage et état du système',
                'icon' => 'fa-filter',
            ],
        ];
    }
}
