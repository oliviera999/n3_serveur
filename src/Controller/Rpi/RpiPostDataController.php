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

/**
 * Réception des mesures POST du Raspberry Pi + BME280 (script `rpi`),
 * routes `/rpi/post-data` (prod) et `/rpi-test/post-data` (rpi_test).
 *
 * Même contrat d'authentification que les firmwares ESP32 (AbstractHmacPostDataController +
 * HmacAuthTrait) : en-têtes `X-Sig-*` (body-signing), sinon `timestamp`+`signature`
 * dans le corps, sinon repli `api_key` — secrets partagés `API_KEY` / `API_SIG_SECRET`.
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

    protected function componentName(): string
    {
        return 'RpiPostData';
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
        );
    }

    protected function insertData(object $data): void
    {
        if (!$data instanceof RpiSensorData) {
            throw new \InvalidArgumentException('RpiSensorData attendu, ' . $data::class . ' reçu');
        }
        $this->sensorRepo->insert($data);
    }
}
