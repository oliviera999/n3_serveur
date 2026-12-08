<?php

declare(strict_types=1);

namespace App\Service\Realtime;

use App\Repository\RpiSensorRepository;

/**
 * Fournisseur temps réel du Raspberry Pi + BME280 (température / humidité / pression).
 *
 * Famille « mesure seule » : ni sorties (GPIO) ni alertes — getOutputsState() et
 * getActiveAlerts() renvoient des listes vides. Les lectures suivent le même format
 * que {@see AbstractSensorRealtimeDataProvider} (timestamp, reading_time, sensors{col: valeur}).
 *
 * Santé : le script du Raspberry poste toutes les 60 s ; le module est « en ligne »
 * si la dernière mesure date de moins de 300 s (4 envois manqués tolérés). L'uptime
 * est calculé sur 1 jour avec 86400 / 60 = 1440 lectures attendues.
 *
 * Multi-appareils (6.67.0) : {@see self::forDevice()} renvoie un fournisseur limité à un Pi
 * (clé {@see \App\Service\Rpi\RpiDeviceDirectory}) — lectures, santé et uptime PAR appareil.
 * La santé se calcule sur l'heure de RÉCEPTION (`received_at`) : une mesure rejouée
 * (`measured_at` ancien) ne fait pas passer un Pi muet pour « en ligne » à tort, et une file
 * vidée d'un coup compte au moment où elle arrive.
 */
class RpiRealtimeDataProvider implements RealtimeDataProviderInterface
{
    use RealtimeHealthTrait;

    /** Cadence d'envoi du script Raspberry (POST toutes les 60 s, cf. docs/API_RPI.md). */
    public const POST_INTERVAL_SECONDS = 60;
    /** Au-delà, le module est considéré hors ligne. */
    public const ONLINE_THRESHOLD_SECONDS = 300;
    /** Fenêtre de calcul de l'uptime (jours). */
    public const UPTIME_DAYS = 1;

    public function __construct(
        private RpiSensorRepository $sensorRepo,
    ) {
    }

    /**
     * Copie limitée à un appareil (null = toute la table, comportement historique).
     */
    public function forDevice(?string $deviceKey): self
    {
        return new self($this->sensorRepo->forDevice($deviceKey));
    }

    public function getDeviceKey(): ?string
    {
        return $this->sensorRepo->getDeviceKey();
    }

    public function getLatestReadings(): array
    {
        $row = $this->sensorRepo->getLatest();
        if ($row === null) {
            return ['timestamp' => time(), 'reading_time' => null, 'sensors' => []];
        }

        $readingTime = (string) $row['reading_time'];
        $ts = strtotime($readingTime);

        return [
            'timestamp' => $ts !== false ? $ts : time(),
            'reading_time' => $readingTime,
            'sensors' => $this->rowToSensors($row),
        ];
    }

    public function getReadingsSince(int $sinceTimestamp): array
    {
        $sinceDate = date('Y-m-d H:i:s', $sinceTimestamp);
        $rows = $this->sensorRepo->fetchBetween($sinceDate, date('Y-m-d H:i:s'));

        $result = [];
        foreach ($rows as $row) {
            $readingTime = (string) $row['reading_time'];
            $ts = strtotime($readingTime);
            if ($ts === false) {
                continue;
            }
            $result[] = [
                'timestamp' => $ts,
                'reading_time' => $readingTime,
                'sensors' => $this->rowToSensors($row),
            ];
        }

        return $result;
    }

    public function getSystemHealth(): array
    {
        // Dernière RÉCEPTION (et non dernière heure de mesure) : voir l'en-tête de classe.
        $lastReadingDate = $this->sensorRepo->getLastReceivedDate();
        if ($lastReadingDate === null) {
            return $this->emptySystemHealth(null);
        }

        $lastTs = strtotime($lastReadingDate);
        $secondsAgo = $lastTs !== false ? time() - $lastTs : null;
        $isOnline = $secondsAgo !== null && $secondsAgo < self::ONLINE_THRESHOLD_SECONDS;

        return $this->assembleSystemHealth(
            $isOnline,
            $lastReadingDate,
            $lastTs !== false ? $lastTs : null,
            $secondsAgo,
            $this->calculateUptime(),
            $this->sensorRepo->countReadingsToday(),
            null,
            $this->moduleUptimeSecondsFromDate($this->sensorRepo->getFirstReadingDate()),
        );
    }

    public function getOutputsState(): array
    {
        return [];
    }

    public function getActiveAlerts(): array
    {
        return [];
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function rowToSensors(array $row): array
    {
        $sensors = [];
        foreach ($this->sensorRepo->getSensorColumns() as $col) {
            $sensors[$col] = $row[$col] ?? null;
        }

        return $sensors;
    }

    /**
     * Uptime (%) sur {@see self::UPTIME_DAYS} jour(s) : lectures REÇUES / lectures attendues
     * (une toutes les {@see self::POST_INTERVAL_SECONDS} s), plafonné à 100 %.
     */
    private function calculateUptime(): float
    {
        $windowSeconds = self::UPTIME_DAYS * 86400;
        $start = date('Y-m-d H:i:s', time() - $windowSeconds);
        $end = date('Y-m-d H:i:s');
        $actual = $this->sensorRepo->countReceivedBetween($start, $end);
        $expected = $windowSeconds / self::POST_INTERVAL_SECONDS;

        return $this->uptimePercentage((float) $actual, (float) $expected);
    }
}
