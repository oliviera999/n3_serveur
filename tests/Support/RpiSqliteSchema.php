<?php

declare(strict_types=1);

namespace Tests\Support;

/**
 * Schéma SQLite équivalent à migrations/2026_12_rpi_tables.sql (tests unitaires
 * du Raspberry Pi + BME280 : contrôleur POST, routes, fournisseur temps réel).
 */
final class RpiSqliteSchema
{
    /** Colonnes DOUBLE en MySQL. */
    public const REAL_COLUMNS = ['TempAir', 'Humidite', 'Pression', 'TempCpu', 'ChargeCpu'];

    /** Colonnes INT / BIGINT en MySQL. */
    public const INT_COLUMNS = ['Rssi', 'I2cErreurs', 'Uptime'];

    public static function createTableSql(string $table): string
    {
        $cols = ['id INTEGER PRIMARY KEY AUTOINCREMENT', 'sensor TEXT', 'version TEXT'];
        foreach (self::REAL_COLUMNS as $c) {
            $cols[] = "{$c} REAL";
        }
        foreach (self::INT_COLUMNS as $c) {
            $cols[] = "{$c} INTEGER";
        }
        $cols[] = 'reading_time TEXT NOT NULL';

        return "CREATE TABLE {$table} (" . implode(', ', $cols) . ')';
    }

    public static function create(\PDO $pdo): void
    {
        foreach (['rpiData', 'rpiDataTest'] as $table) {
            $pdo->exec(self::createTableSql($table));
        }
    }
}
