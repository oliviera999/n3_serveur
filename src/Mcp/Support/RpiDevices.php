<?php

declare(strict_types=1);

namespace App\Mcp\Support;

use App\Config\TableConfig;
use App\Repository\IotDeviceRepository;
use App\Repository\McpReadRepository;
use App\Service\Rpi\RpiDeviceDirectory;

/**
 * Raspberry Pi de la famille `rpi` vus par le connecteur MCP (multi-appareils, 6.67.0).
 *
 * Même fusion « déclarés (iotDevices) + observés (table de mesures) » que la page et l'API
 * ({@see RpiDeviceDirectory::merge()}), mais lue sur la connexion LECTURE SEULE du MCP.
 * Les outils (iot_overview, iot_health_report, iot_latest, iot_series, iot_sensor_health)
 * s'en servent pour présenter chaque Pi séparément ; {@see self::perDevice()} applique la
 * portée appareil de {@see McpReadRepository::withRpiDevice()}.
 */
final class RpiDevices
{
    public function __construct(
        private McpReadRepository $repo,
        private ?IotDeviceRepository $catalog = null,
    ) {
    }

    /**
     * @return list<array{key: string, device: string|null, label: string, location: string|null, declared: bool, device_id: string|null, last_reading: string|null, last_received: string|null, readings_24h: int}>
     */
    public function entries(): array
    {
        $declared = [];
        if ($this->catalog !== null) {
            try {
                $declared = $this->catalog->findAll(true);
            } catch (\Throwable) {
                $declared = [];
            }
        }

        return RpiDeviceDirectory::merge($declared, $this->repo->rpiObservedDevices(), TableConfig::getEnvironment());
    }

    /**
     * Exécute `$read` pour un appareil (si `$deviceKey` est fourni) ou pour CHAQUE appareil.
     *
     * Réponse : avec `$deviceKey`, ou s'il n'existe qu'un appareil, le résultat de `$read`
     * complété de `device` / `device_label` / `device_declared` ; sinon
     * `{family: rpi, devices_count, per_device: [{device, device_label, …résultat}]}`.
     * Aucun appareil (table vide) : `$read` sans portée, comme avant le multi-appareils.
     *
     * @param callable(): array<string, mixed> $read
     * @return array<string, mixed>
     */
    public function perDevice(?string $deviceKey, callable $read): array
    {
        if ($deviceKey !== null) {
            if (!RpiDeviceDirectory::isValidKey($deviceKey)) {
                throw new \InvalidArgumentException('device invalide : identifiant envoyé par le Pi (lettres, chiffres, tirets, 30 max) ou « _principal ».');
            }
            $entry = $this->find($deviceKey) ?? RpiDeviceDirectory::blankEntry($deviceKey);

            return self::deviceFields($entry) + $this->repo->withRpiDevice($deviceKey, $read);
        }

        $entries = $this->entries();
        if ($entries === []) {
            return $read();
        }
        if (count($entries) === 1) {
            return self::deviceFields($entries[0]) + $this->repo->withRpiDevice($entries[0]['key'], $read);
        }

        $perDevice = [];
        foreach ($entries as $entry) {
            $perDevice[] = self::deviceFields($entry) + $this->repo->withRpiDevice($entry['key'], $read);
        }

        return [
            'family' => 'rpi',
            'devices_count' => count($entries),
            'note' => 'Plusieurs Raspberry Pi : résultat présenté appareil par appareil (paramètre « device » pour n\'en lire qu\'un).',
            'per_device' => $perDevice,
        ];
    }

    /**
     * @return array{key: string, device: string|null, label: string, location: string|null, declared: bool, device_id: string|null, last_reading: string|null, last_received: string|null, readings_24h: int}|null
     */
    private function find(string $key): ?array
    {
        foreach ($this->entries() as $entry) {
            if (RpiDeviceDirectory::sameKey($entry['key'], $key)) {
                return $entry;
            }
        }

        return null;
    }

    /**
     * @param array{key: string, label: string, location: string|null, declared: bool} $entry
     * @return array{device: string, device_label: string, device_location: string|null, device_declared: bool}
     */
    public static function deviceFields(array $entry): array
    {
        return [
            'device' => $entry['key'],
            'device_label' => $entry['label'],
            'device_location' => $entry['location'],
            'device_declared' => $entry['declared'],
        ];
    }

    /**
     * Schéma JSON du paramètre `device` des outils (ignoré hors famille rpi).
     *
     * @return array<string, string>
     */
    public static function inputProperty(): array
    {
        return [
            'type' => 'string',
            'pattern' => '^([A-Za-z0-9-]{1,30}|_principal)$',
            'description' => 'Famille rpi uniquement : identifiant « device » envoyé par le Raspberry (ex. raspN3-f873), '
                . 'ou « _principal » pour les mesures sans identifiant. Omis : chaque Raspberry est présenté séparément.',
        ];
    }
}
