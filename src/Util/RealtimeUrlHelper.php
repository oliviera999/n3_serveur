<?php

declare(strict_types=1);

namespace App\Util;

/**
 * Helper pour les URLs de l'API temps réel et contrôle (tous modules).
 */
final class RealtimeUrlHelper
{
    /**
     * Retourne le préfixe de base pour l'API realtime FFP3 selon l'environnement.
     */
    public static function getRealtimeApiBase(string $environment): string
    {
        return match ($environment) {
            'test' => '/api/realtime-test',
            'test3' => '/api/realtime3-test',
            's3' => '/api/realtime3',
            default => '/api/realtime',
        };
    }

    /**
     * Retourne le préfixe de base pour l'API outputs FFP3 selon l'environnement.
     */
    public static function getOutputsApiBase(string $environment): string
    {
        return match ($environment) {
            'test' => '/api/outputs-test',
            'test3' => '/api/outputs3-test',
            's3' => '/api/outputs3',
            default => '/api/outputs',
        };
    }

    /**
     * Retourne le préfixe de base pour l'API realtime MSP1 selon l'environnement.
     */
    public static function getMspRealtimeApiBase(string $environment): string
    {
        return match ($environment) {
            'msp_test' => '/msp1-test/api/realtime',
            default => '/msp1/api/realtime',
        };
    }

    /**
     * Retourne le préfixe de base pour l'API realtime N3PP selon l'environnement.
     */
    public static function getN3ppRealtimeApiBase(string $environment): string
    {
        return match ($environment) {
            'n3pp_test' => '/n3pp-test/api/realtime',
            default => '/n3pp/api/realtime',
        };
    }

    /**
     * Retourne le préfixe de base pour l'API realtime du banc énergie (INA226) selon l'environnement.
     */
    public static function getEnergieRealtimeApiBase(string $environment): string
    {
        return match ($environment) {
            'energie_test' => '/energie-test/api/realtime',
            default => '/energie/api/realtime',
        };
    }

    /**
     * Retourne le préfixe de base pour l'API realtime du Raspberry Pi + BME280 selon l'environnement.
     */
    public static function getRpiRealtimeApiBase(string $environment): string
    {
        return match ($environment) {
            'rpi_test' => '/rpi-test/api/realtime',
            default => '/rpi/api/realtime',
        };
    }

    /**
     * Retourne le préfixe de base pour l'API realtime d'un module donné.
     *
     * @param string $module 'ffp3', 'msp1', 'n3pp', 'energie' ou 'rpi'
     */
    public static function getModuleRealtimeApiBase(string $module, string $environment): string
    {
        return match ($module) {
            'msp1' => self::getMspRealtimeApiBase($environment),
            'n3pp' => self::getN3ppRealtimeApiBase($environment),
            'energie' => self::getEnergieRealtimeApiBase($environment),
            'rpi' => self::getRpiRealtimeApiBase($environment),
            default => self::getRealtimeApiBase($environment),
        };
    }
}
