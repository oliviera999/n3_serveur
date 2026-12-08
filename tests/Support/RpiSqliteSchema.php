<?php

declare(strict_types=1);

namespace Tests\Support;

/**
 * Schéma SQLite équivalent à migrations/2026_12_rpi_tables.sql + 2026_12_rpi_tables_devices.sql
 * (tests unitaires du Raspberry Pi + BME280 : contrôleur POST, routes, fournisseur temps réel).
 *
 * `$withDevices = false` reproduit une base où la migration multi-appareils n'est pas
 * encore appliquée (colonnes `device` / `received_at` absentes) : rétrocompatibilité.
 */
final class RpiSqliteSchema
{
    /** Colonnes DOUBLE en MySQL. */
    public const REAL_COLUMNS = ['TempAir', 'Humidite', 'Pression', 'TempCpu', 'ChargeCpu'];

    /** Colonnes INT / BIGINT en MySQL. */
    public const INT_COLUMNS = ['Rssi', 'I2cErreurs', 'Uptime'];

    public static function createTableSql(string $table, bool $withDevices = true): string
    {
        $cols = ['id INTEGER PRIMARY KEY AUTOINCREMENT', 'sensor TEXT', 'version TEXT'];
        if ($withDevices) {
            $cols[] = 'device TEXT NULL';
        }
        foreach (self::REAL_COLUMNS as $c) {
            $cols[] = "{$c} REAL";
        }
        foreach (self::INT_COLUMNS as $c) {
            $cols[] = "{$c} INTEGER";
        }
        $cols[] = 'reading_time TEXT NOT NULL';
        if ($withDevices) {
            $cols[] = 'received_at TEXT NULL';
        }

        return "CREATE TABLE {$table} (" . implode(', ', $cols) . ')';
    }

    public static function create(\PDO $pdo, bool $withDevices = true): void
    {
        foreach (['rpiData', 'rpiDataTest'] as $table) {
            $pdo->exec(self::createTableSql($table, $withDevices));
        }
    }
}
