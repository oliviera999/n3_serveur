<?php

declare(strict_types=1);

namespace App\Repository;

use App\Config\TableConfig;
use App\Domain\RpiSensorData;
use App\Service\Rpi\RpiDeviceDirectory;
use App\Util\MissingTable;

/**
 * Repository des mesures du Raspberry Pi + BME280.
 * Hérite des lectures communes d'AbstractSensorRepository (getLatest, fetchBetween…).
 *
 * Table selon l'environnement : `rpiData` (prod) / `rpiDataTest` (rpi_test),
 * toujours résolue via TableConfig. Famille « mesure seule » : pas d'outputs ni de heartbeat.
 *
 * MULTI-APPAREILS (6.67.0) — plusieurs Raspberry Pi partagent la table, distingués par la
 * colonne `device` (NULL = client sans identifiant, clé {@see RpiDeviceDirectory::PRINCIPAL}).
 * {@see self::forDevice()} renvoie une copie dont TOUTES les lectures héritées sont limitées à
 * un appareil ; sans portée (défaut), les lectures couvrent toute la table comme avant.
 *
 * Deux horodatages : `reading_time` = heure de MESURE (réception, ou `measured_at` d'une mesure
 * rejouée), `received_at` = heure de RÉCEPTION, base de la santé ({@see self::getLastReceivedDate()},
 * {@see self::countReceivedBetween()}). Lignes antérieures à la migration : `received_at` NULL →
 * repli sur `reading_time`.
 *
 * Tant que la migration 2026_12_rpi_tables_devices.sql n'est pas appliquée (colonnes absentes),
 * l'insertion reste celle du client 1.0.0 (sans `device` ni `received_at`) et la portée
 * « appareil principal » couvre toute la table.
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

    /** Clé d'appareil de la portée (null = toute la table). */
    private ?string $deviceKey = null;

    /** @var array<string, bool> table => colonnes `device` + `received_at` présentes */
    private array $deviceColumns = [];

    protected function getTableName(): string
    {
        return TableConfig::getRpiDataTable();
    }

    /** @return string[] */
    public function getSensorColumns(): array
    {
        return array_keys(self::NUMERIC_COLUMNS);
    }

    /**
     * Copie limitée à un appareil (clé {@see RpiDeviceDirectory}) ; null = toute la table.
     */
    public function forDevice(?string $deviceKey): static
    {
        $copy = clone $this;
        $copy->deviceKey = $deviceKey;

        return $copy;
    }

    public function getDeviceKey(): ?string
    {
        return $this->deviceKey;
    }

    /**
     * Vrai si la migration multi-appareils est appliquée sur la table courante
     * (colonnes `device` et `received_at`). Table absente → false. Mémorisé par table.
     */
    public function hasDeviceColumns(): bool
    {
        $table = $this->getTableName();
        if (!array_key_exists($table, $this->deviceColumns)) {
            try {
                $this->pdo->query("SELECT device, received_at FROM `{$table}` LIMIT 0");
                $this->deviceColumns[$table] = true;
            } catch (\PDOException $e) {
                if (!MissingTable::is($e) && !self::isUnknownColumn($e)) {
                    throw $e;
                }
                $this->deviceColumns[$table] = false;
            }
        }

        return $this->deviceColumns[$table];
    }

    /**
     * Appareils présents dans la table courante : dernière mesure, dernière RÉCEPTION et
     * nombre de mesures reçues sur les dernières 24 h. Sans la migration : un seul appareil
     * (principal).
     *
     * Requêtes conçues pour les index (la table grossit de 1 440 lignes/jour par Pi) :
     * `GROUP BY device` + MAX(reading_time) parcourt l'index (device, reading_time) par saut
     * (loose index scan), puis une recherche bornée par appareil sur (device, received_at).
     *
     * @return list<array{device: string|null, last_reading: string|null, last_received: string|null, readings_24h: int}>
     */
    public function observedDevices(): array
    {
        $table = $this->getTableName();
        $since = date('Y-m-d H:i:s', time() - 86400);

        if (!$this->hasDeviceColumns()) {
            $row = $this->readOrEmpty(fn (): ?array => $this->fetchOne(
                "SELECT MAX(reading_time) AS last_reading, SUM(CASE WHEN reading_time >= :since THEN 1 ELSE 0 END) AS n FROM `{$table}`",
                [':since' => $since]
            ), null);
            if ($row === null || !isset($row['last_reading'])) {
                return [];
            }

            return [[
                'device' => null,
                'last_reading' => (string) $row['last_reading'],
                'last_received' => (string) $row['last_reading'],
                'readings_24h' => (int) ($row['n'] ?? 0),
            ]];
        }

        $groups = $this->readOrEmpty(
            fn (): array => $this->fetchAll("SELECT device, MAX(reading_time) AS last_reading FROM `{$table}` GROUP BY device"),
            []
        );
        $out = [];
        foreach ($groups as $group) {
            if (!isset($group['last_reading'])) {
                continue;
            }
            $device = isset($group['device']) && $group['device'] !== '' ? (string) $group['device'] : null;
            [$condition, $params] = $device === null ? ['device IS NULL', []] : ['device = :device', [':device' => $device]];
            $lastReceived = $this->fetchOne("SELECT MAX(received_at) AS last_received FROM `{$table}` WHERE {$condition}", $params);
            $recent = $this->fetchOne(
                "SELECT COUNT(*) AS n FROM `{$table}` WHERE {$condition} AND received_at >= :since",
                $params + [':since' => $since]
            );
            $lastReading = (string) $group['last_reading'];
            $out[] = [
                'device' => $device,
                'last_reading' => $lastReading,
                // Lignes d'avant la migration (received_at NULL) : repli sur l'heure de mesure.
                'last_received' => isset($lastReceived['last_received']) ? (string) $lastReceived['last_received'] : $lastReading,
                'readings_24h' => (int) ($recent['n'] ?? 0),
            ];
        }

        return $out;
    }

    public function insert(RpiSensorData $data): void
    {
        $now = date('Y-m-d H:i:s');
        $withDevices = $this->hasDeviceColumns();

        $columns = ['sensor', 'version'];
        $params = [
            ':sensor' => $data->sensor,
            ':version' => $data->version,
        ];
        if ($withDevices) {
            $columns[] = 'device';
            $params[':device'] = $data->device;
        }

        foreach (self::NUMERIC_COLUMNS as $column => $property) {
            $columns[] = $column;
            $params[':' . $column] = $data->{$property};
        }

        $columns[] = 'reading_time';
        $params[':reading_time'] = $data->readingTime ?? $now;
        if ($withDevices) {
            $columns[] = 'received_at';
            $params[':received_at'] = $now;
        }

        $placeholders = array_map(static fn (string $c): string => ':' . $c, $columns);
        $sql = 'INSERT INTO `' . $this->getTableName() . '` (' . implode(', ', $columns) . ')'
            . ' VALUES (' . implode(', ', $placeholders) . ')';

        $this->execute($sql, $params);
    }

    /**
     * Dernière RÉCEPTION (base de la santé « en ligne ») ; repli sur `reading_time` pour les
     * lignes antérieures à la migration. Null si aucune donnée.
     */
    public function getLastReceivedDate(): ?string
    {
        if (!$this->hasDeviceColumns()) {
            return $this->getLastReadingDate();
        }
        $table = $this->getTableName();
        $where = $this->whereSql();
        $row = $this->readOrEmpty(
            fn (): ?array => $this->fetchOne("SELECT MAX(received_at) AS last_received, MAX(reading_time) AS last_reading FROM `{$table}`{$where}"),
            null
        );
        if ($row === null) {
            return null;
        }
        if (isset($row['last_received'])) {
            return (string) $row['last_received'];
        }

        return isset($row['last_reading']) ? (string) $row['last_reading'] : null;
    }

    /**
     * Mesures REÇUES entre deux dates (incluses) — base de l'uptime et de « readings_today ».
     * Une mesure rejouée compte au moment de sa réception, pas de sa mesure.
     */
    public function countReceivedBetween(string $start, string $end): int
    {
        if (!$this->hasDeviceColumns()) {
            return $this->countReadingsBetween($start, $end);
        }
        $table = $this->getTableName();
        $sql = "SELECT COUNT(*) AS cnt FROM `{$table}` WHERE (received_at BETWEEN :start AND :end"
            . ' OR (received_at IS NULL AND reading_time BETWEEN :start2 AND :end2))'
            . $this->andScopeSql();
        $row = $this->readOrEmpty(
            fn (): ?array => $this->fetchOne($sql, [':start' => $start, ':end' => $end, ':start2' => $start, ':end2' => $end]),
            null
        );

        return (int) ($row['cnt'] ?? 0);
    }

    // ── Lectures héritées, limitées à l'appareil de la portée ───────────────────────────────

    /**
     * La portée appareil passe par ce crochet pour fetchBetween(), exportCsv() et
     * countReadingsBetween() (les seules lectures héritées qui l'appliquent).
     */
    protected function qualityFilterSql(): string
    {
        return $this->scopeSql();
    }

    public function getFirmwareVersion(): string
    {
        $table = $this->getTableName();
        $sql = "SELECT version FROM `{$table}`{$this->whereSql()} ORDER BY reading_time DESC LIMIT 1";
        $result = $this->readOrEmpty(fn (): ?array => $this->fetchOne($sql), null);

        return isset($result['version']) ? (string) $result['version'] : 'N/A';
    }

    public function getLatest(): ?array
    {
        $table = $this->getTableName();
        $sql = "SELECT * FROM `{$table}`{$this->whereSql()} ORDER BY reading_time DESC, id DESC LIMIT 1";

        return $this->readOrEmpty(fn (): ?array => $this->fetchOne($sql), null);
    }

    public function getRecentReadingTimes(int $limit = 400): array
    {
        $limit = max(1, min(5000, $limit));
        $table = $this->getTableName();
        $rows = $this->readOrEmpty(
            fn (): array => $this->fetchAll("SELECT reading_time FROM `{$table}`{$this->whereSql()} ORDER BY reading_time DESC, id DESC LIMIT {$limit}"),
            []
        );

        return array_values(array_map(static fn (array $r): string => (string) $r['reading_time'], $rows));
    }

    public function getLastReadingDate(): ?string
    {
        $table = $this->getTableName();
        $result = $this->readOrEmpty(fn (): ?array => $this->fetchOne("SELECT MAX(reading_time) AS last_date FROM `{$table}`{$this->whereSql()}"), null);

        return isset($result['last_date']) ? (string) $result['last_date'] : null;
    }

    public function getLastNonNull(string $column, string $notBefore): ?array
    {
        if (!in_array($column, $this->getSensorColumns(), true)) {
            return null;
        }
        $table = $this->getTableName();
        $sql = "SELECT `{$column}` AS v, reading_time FROM `{$table}`"
            . " WHERE `{$column}` IS NOT NULL AND reading_time >= :since" . $this->andScopeSql()
            . ' ORDER BY reading_time DESC LIMIT 1';
        $row = $this->readOrEmpty(fn (): ?array => $this->fetchOne($sql, [':since' => $notBefore]), null);
        if ($row === null || !is_numeric($row['v'] ?? null)) {
            return null;
        }

        return ['value' => (float) $row['v'], 'reading_time' => (string) $row['reading_time']];
    }

    /**
     * Colonnes (parmi `$columns`, colonnes inconnues écartées) qui ont reçu au moins une valeur
     * non nulle pour l'appareil de la portée, sur les `$days` jours qui précèdent sa DERNIÈRE
     * mesure (un Pi éteint depuis longtemps garde l'affichage de ce qu'il mesurait). Appareil
     * sans aucune mesure : toutes les colonnes connues (rien à masquer à l'aveugle).
     * Sert à n'afficher que ce que le capteur mesure réellement (ex. pas d'humidité sur un BMP280).
     *
     * @param list<string> $columns
     * @return list<string>
     */
    public function columnsWithData(array $columns, int $days = 7): array
    {
        $known = array_values(array_intersect($columns, $this->getSensorColumns()));
        if ($known === []) {
            return [];
        }
        $last = $this->getLastReadingDate();
        if ($last === null) {
            return $known;
        }
        $since = date('Y-m-d H:i:s', (int) strtotime($last . ' -' . max(1, $days) . ' days'));
        $counts = implode(', ', array_map(static fn (string $c): string => "COUNT(`{$c}`) AS `{$c}`", $known));
        $table = $this->getTableName();
        $row = $this->readOrEmpty(
            fn (): ?array => $this->fetchOne("SELECT {$counts} FROM `{$table}` WHERE reading_time >= :since" . $this->andScopeSql(), [':since' => $since]),
            null
        );
        if ($row === null) {
            return $known;
        }

        return array_values(array_filter($known, static fn (string $c): bool => (int) ($row[$c] ?? 0) > 0));
    }

    public function getFirstReadingDate(): ?string
    {
        $table = $this->getTableName();
        $result = $this->readOrEmpty(fn (): ?array => $this->fetchOne("SELECT MIN(reading_time) AS first_date FROM `{$table}`{$this->whereSql()}"), null);

        return isset($result['first_date']) ? (string) $result['first_date'] : null;
    }

    /**
     * Mesures REÇUES aujourd'hui (santé), voir {@see self::countReceivedBetween()}.
     */
    public function countReadingsToday(): int
    {
        return $this->countReceivedBetween(date('Y-m-d 00:00:00'), date('Y-m-d 23:59:59'));
    }

    // ── Portée ───────────────────────────────────────────────────────────────────────────────

    /**
     * Condition SQL de la portée appareil ('' = aucune). La valeur vient d'une clé validée
     * ({@see RpiDeviceDirectory::isValidKey()}) et est de toute façon échappée par PDO::quote().
     */
    private function scopeSql(): string
    {
        if ($this->deviceKey === null) {
            return '';
        }
        if (!$this->hasDeviceColumns()) {
            // Migration non appliquée : toutes les lignes sont celles de l'appareil principal.
            return $this->deviceKey === RpiDeviceDirectory::PRINCIPAL ? '' : '1 = 0';
        }
        if ($this->deviceKey === RpiDeviceDirectory::PRINCIPAL) {
            return 'device IS NULL';
        }

        return 'device = ' . $this->pdo->quote($this->deviceKey);
    }

    private function whereSql(): string
    {
        $scope = $this->scopeSql();

        return $scope !== '' ? " WHERE {$scope}" : '';
    }

    private function andScopeSql(): string
    {
        $scope = $this->scopeSql();

        return $scope !== '' ? " AND {$scope}" : '';
    }

    private static function isUnknownColumn(\PDOException $e): bool
    {
        $message = $e->getMessage();

        return str_contains($message, '42S22') || stripos($message, 'Unknown column') !== false
            || stripos($message, 'no such column') !== false;
    }
}
