<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * DTO des mesures du Raspberry Pi + BME280 (famille `rpi`, « mesure seule »).
 *
 * BME280 (I²C) : `tempAir` (°C), `humidite` (% HR), `pression` (hPa, pression ABSOLUE
 * au capteur, non ramenée au niveau de la mer). Diagnostic du Raspberry : `tempCpu`
 * (°C, SoC), `chargeCpu` (load average 1 min), `rssi` (dBm, WiFi — absent en Ethernet),
 * `i2cErreurs` (lectures BME280 en échec depuis le démarrage du script), `uptime` (s).
 *
 * Tous les champs numériques sont optionnels : absent ou non numérique → null (NULL en BDD).
 *
 * Multi-appareils (6.67.0) : `device` = identifiant envoyé par le Pi (null = client sans
 * identifiant → « Raspberry principal ») ; `readingTime` = heure de MESURE déjà validée
 * (champ `measured_at` dans la fenêtre admise), null = heure de réception.
 * Voir docs/API_RPI.md.
 */
class RpiSensorData
{
    public function __construct(
        public readonly string $sensor,
        public readonly string $version,
        public readonly ?float $tempAir = null,
        public readonly ?float $humidite = null,
        public readonly ?float $pression = null,
        public readonly ?float $tempCpu = null,
        public readonly ?float $chargeCpu = null,
        public readonly ?int $rssi = null,
        public readonly ?int $i2cErreurs = null,
        public readonly ?int $uptime = null,
        public readonly ?string $device = null,
        public readonly ?string $readingTime = null,
    ) {
    }
}
