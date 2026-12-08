<?php

declare(strict_types=1);

namespace App\Controller\Rpi;

use App\Controller\AbstractHmacPostDataController;
use App\Domain\RpiSensorData;
use App\Repository\RpiSensorRepository;
use App\Service\ContactRecorder;
use App\Service\HmacAuditLogger;
use App\Service\HmacPolicyService;
use App\Service\LogService;
use App\Service\OperationalSettingsService;
use App\Service\Rpi\RpiDeviceDirectory;
use App\Util\ResponseHelper;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

/**
 * Réception des mesures POST du Raspberry Pi + BME280 (script `rpi`),
 * routes `/rpi/post-data` (prod) et `/rpi-test/post-data` (rpi_test).
 *
 * Même contrat d'authentification que les firmwares ESP32 (AbstractHmacPostDataController +
 * HmacAuthTrait) : en-têtes `X-Sig-*` (body-signing), sinon `timestamp`+`signature`
 * dans le corps, sinon repli `api_key` — secrets partagés `API_KEY` / `API_SIG_SECRET`.
 *
 * Champs optionnels multi-appareils (6.67.0, noms alignés sur n3_firmwires) :
 *   - `device` : identifiant du Pi (1-30 caractères `[A-Za-z0-9-]`), sinon 400 « device invalide » ;
 *     absent ou vide → appareil principal (colonne NULL), comme le client 1.0.0 ;
 *   - `measured_at` : heure de MESURE (epoch, secondes) d'une mesure rejouée depuis la file locale.
 *     Retenue comme `reading_time` si elle tombe dans [maintenant − 24 h ; maintenant + 5 min],
 *     sinon ignorée (heure de réception) et journalisée. La réception reste tracée (`received_at`).
 *
 * Les dépendances optionnelles (audit HMAC, politique HMAC BDD, réglages opérationnels,
 * journal des contacts) sont câblées explicitement dans config/dependencies.php :
 * PHP-DI ne les autowire pas. Contrat : docs/API_RPI.md.
 */
class RpiPostDataController extends AbstractHmacPostDataController
{
    public function __construct(
        LogService $logger,
        ?HmacAuditLogger $hmacAuditLogger,
        ?HmacPolicyService $hmacPolicyService,
        ?OperationalSettingsService $operationalSettings,
        private RpiSensorRepository $sensorRepo,
        ?ContactRecorder $contactRecorder = null,
    ) {
        parent::__construct($logger, $hmacAuditLogger, $hmacPolicyService, $operationalSettings, $contactRecorder);
    }

    /** Ancienneté maximale admise d'une mesure rejouée (`measured_at`), en secondes. */
    public const MEASURED_AT_MAX_AGE_SECONDS = 86400;

    /** Avance maximale admise de `measured_at` sur l'horloge du serveur, en secondes. */
    public const MEASURED_AT_MAX_AHEAD_SECONDS = 300;

    protected function componentName(): string
    {
        return 'RpiPostData';
    }

    /**
     * Rejette un `device` mal formé (400 « device invalide ») AVANT toute insertion.
     * Absent ou vide : accepté (appareil principal, rétrocompatibilité client 1.0.0).
     */
    protected function afterValidatedParams(Request $request, Response $response, array $params): ?Response
    {
        $device = self::rawDevice($params);
        if ($device === null || RpiDeviceDirectory::isValidDevice($device)) {
            return null;
        }

        $this->logger->warning('RpiPostData: rejet device invalide code=400', [
            'ip' => $_SERVER['REMOTE_ADDR'] ?? 'n/a',
            'device_len' => strlen($device),
            'version' => trim((string) ($params['version'] ?? '')),
        ]);

        return ResponseHelper::text($response, 'device invalide', 400);
    }

    protected function buildSensorData(array $params, \Closure $sanitize, \Closure $toFloat, \Closure $toInt): object
    {
        return new RpiSensorData(
            sensor: substr($sanitize('sensor') ?? '', 0, 30),
            version: substr($sanitize('version') ?? '', 0, 30),
            tempAir: $toFloat('TempAir'),
            humidite: $toFloat('Humidite'),
            pression: $toFloat('Pression'),
            tempCpu: $toFloat('TempCpu'),
            chargeCpu: $toFloat('ChargeCpu'),
            rssi: $toInt('Rssi'),
            i2cErreurs: $toInt('I2cErreurs'),
            uptime: $toInt('Uptime'),
            device: self::nonEmpty($sanitize('device')),
            readingTime: $this->measuredReadingTime($params, $sanitize),
        );
    }

    private static function nonEmpty(?string $value): ?string
    {
        return $value !== null && $value !== '' ? $value : null;
    }

    /**
     * Valeur brute (trimée) du champ `device`, null si absent ou vide.
     *
     * @param array<string, mixed> $params
     */
    private static function rawDevice(array $params): ?string
    {
        if (!isset($params['device']) || !is_scalar($params['device'])) {
            return null;
        }
        $device = trim((string) $params['device']);

        return $device !== '' ? $device : null;
    }

    /**
     * `reading_time` d'une mesure rejouée (`measured_at`, epoch secondes) dans la fenêtre admise,
     * formatée dans le fuseau du serveur (APP_TIMEZONE) ; null = heure de réception.
     * Une valeur hors fenêtre ou illisible est ignorée et journalisée (mesure quand même enregistrée).
     *
     * @param array<string, mixed> $params
     */
    private function measuredReadingTime(array $params, \Closure $sanitize): ?string
    {
        $raw = $sanitize('measured_at');
        if ($raw === null || $raw === '') {
            return null;
        }

        $now = time();
        if (preg_match('/^\d{1,12}$/', $raw) !== 1) {
            $this->logger->warning('RpiPostData: measured_at illisible ignore (heure de reception retenue)', [
                'measured_at_len' => strlen($raw),
                'device' => self::rawDevice($params),
            ]);

            return null;
        }

        $measuredAt = (int) $raw;
        $delta = $measuredAt - $now;
        if ($delta < -self::MEASURED_AT_MAX_AGE_SECONDS || $delta > self::MEASURED_AT_MAX_AHEAD_SECONDS) {
            $this->logger->warning('RpiPostData: measured_at hors fenetre ignore (heure de reception retenue)', [
                'measured_at' => $measuredAt,
                'server_ts' => $now,
                'delta_s' => $delta,
                'device' => self::rawDevice($params),
            ]);

            return null;
        }

        return date('Y-m-d H:i:s', $measuredAt);
    }

    protected function insertData(object $data): void
    {
        if (!$data instanceof RpiSensorData) {
            throw new \InvalidArgumentException('RpiSensorData attendu, ' . $data::class . ' reçu');
        }
        if ($data->device !== null && !$this->sensorRepo->hasDeviceColumns()) {
            // Migration 2026_12_rpi_tables_devices.sql pas encore appliquée (CRON AutoMigrate) :
            // la mesure est enregistrée sans identifiant plutôt que perdue.
            $this->logger->warning('RpiPostData: colonne device absente (migration en attente), device non enregistre', [
                'device' => $data->device,
            ]);
        }
        $this->sensorRepo->insert($data);
    }
}
