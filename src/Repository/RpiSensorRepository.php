<?php

declare(strict_types=1);

namespace App\Repository;

use App\Config\TableConfig;
use App\Domain\RpiSensorData;

/**
 * Repository des mesures du Raspberry Pi + BME280.
 * Hérite des lectures communes d'AbstractSensorRepository (getLatest, fetchBetween…).
 *
 * Table selon l'environnement : `rpiData` (prod) / `rpiDataTest` (rpi_test),
 * toujours résolue via TableConfig. Famille « mesure seule » : pas d'outputs ni de heartbeat.
 */
class RpiSensorRepository extends AbstractSensorRepository
{
    /**
     * Colonnes numériques (nom de colonne BDD = nom du champ POST)
     * => propriété correspondante du DTO {@see RpiSensorData}.
     * Liste fermée : les noms de colonnes ne proviennent jamais de l'entrée utilisateur.
     *
     * @var array<string, string>
     */
    private const NUMERIC_COLUMNS = [
        'TempAir' => 'tempAir',
        'Humidite' => 'humidite',
        'Pression' => 'pression',
        'TempCpu' => 'tempCpu',
        'ChargeCpu' => 'chargeCpu',
        'Rssi' => 'rssi',
        'I2cErreurs' => 'i2cErreurs',
        'Uptime' => 'uptime',
    ];

    protected function getTableName(): string
    {
        return TableConfig::getRpiDataTable();
    }

    /** @return string[] */
    public function getSensorColumns(): array
    {
        return array_keys(self::NUMERIC_COLUMNS);
    }

    public function insert(RpiSensorData $data): void
    {
        $columns = ['sensor', 'version'];
        $placeholders = [':sensor', ':version'];
        $params = [
            ':sensor' => $data->sensor,
            ':version' => $data->version,
        ];

        foreach (self::NUMERIC_COLUMNS as $column => $property) {
            $columns[] = $column;
            $placeholders[] = ':' . $column;
            $params[':' . $column] = $data->{$property};
        }

        $columns[] = 'reading_time';
        $placeholders[] = ':reading_time';
        $params[':reading_time'] = date('Y-m-d H:i:s');

        $sql = 'INSERT INTO `' . $this->getTableName() . '` (' . implode(', ', $columns) . ')'
            . ' VALUES (' . implode(', ', $placeholders) . ')';

        $this->execute($sql, $params);
    }
}
