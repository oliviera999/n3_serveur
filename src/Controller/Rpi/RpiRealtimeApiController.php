<?php

declare(strict_types=1);

namespace App\Controller\Rpi;

use App\Controller\AbstractRealtimeApiController;
use App\Security\AuthService;
use App\Service\Realtime\RpiRealtimeDataProvider;
use App\Service\Rpi\RpiDeviceDirectory;
use App\Util\ResponseHelper;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

/**
 * Contrôleur API temps réel du Raspberry Pi + BME280 (`/rpi[-test]/api/realtime/*`).
 * Famille « mesure seule » : outputs/state et alerts/active renvoient des listes vides.
 *
 * MULTI-APPAREILS (6.67.0) — paramètre `?device=` sur sensors/latest, sensors/since et
 * system/health : identifiant envoyé par le Pi (`raspN3-f873`) ou `_principal` (mesures sans
 * identifiant). Format invalide → 400 `{"error": "device invalide"}`.
 * SANS paramètre : l'appareil PAR DÉFAUT ({@see RpiDeviceDirectory::defaultKeyOf()} — premier
 * appareil déclaré qui a des mesures, sinon le plus récemment reçu). Chaque réponse indique
 * l'appareil servi (`device`, `device_label`) ; la liste complète avec la santé de chaque Pi est
 * sur `GET …/devices`.
 * RÉSERVÉS AUX ADMINS (6.69.0) : un Pi `iotDevices.admin_only` est absent de `…/devices` et du
 * choix par défaut pour les non-admins ; `?device=` le désignant → 404 `{"error": "device inconnu"}`.
 */
class RpiRealtimeApiController extends AbstractRealtimeApiController
{
    public function __construct(
        private RpiRealtimeDataProvider $rpiProvider,
        private RpiDeviceDirectory $directory,
        private AuthService $authService,
    ) {
        parent::__construct($rpiProvider);
    }

    public function getLatestSensors(Request $request, Response $response): Response
    {
        return $this->withDevice($request, $response, function (string $key, RpiRealtimeDataProvider $provider) use ($response): Response {
            return ResponseHelper::json($response, $provider->getLatestReadings() + $this->deviceFields($key));
        });
    }

    public function getSensorsSince(Request $request, Response $response, array $args = []): Response
    {
        $routeArgs = $request->getAttribute('__route__')?->getArguments() ?? $args;
        $timestamp = (int) ($routeArgs['timestamp'] ?? 0);
        if ($timestamp <= 0) {
            return ResponseHelper::json($response, ['error' => 'Timestamp invalide'], 400);
        }

        return $this->withDevice($request, $response, function (string $key, RpiRealtimeDataProvider $provider) use ($response, $timestamp): Response {
            $readings = $provider->getReadingsSince(self::boundSince($timestamp));

            return ResponseHelper::json($response, [
                'count' => count($readings),
                'readings' => $readings,
            ] + $this->deviceFields($key));
        });
    }

    public function getSystemHealth(Request $request, Response $response): Response
    {
        return $this->withDevice($request, $response, function (string $key, RpiRealtimeDataProvider $provider) use ($response): Response {
            return ResponseHelper::json($response, $provider->getSystemHealth() + $this->deviceFields($key));
        });
    }

    /**
     * `GET …/devices` : tous les appareils de l'environnement (déclarés et observés) avec la
     * santé de chacun, et l'appareil servi par défaut sans `?device=`.
     */
    public function getDevices(Request $request, Response $response): Response
    {
        try {
            $isAdmin = $this->authService->isAdmin();
            $devices = [];
            foreach ($this->directory->visibleEntries($isAdmin) as $entry) {
                $devices[] = self::publicEntry($entry) + [
                    'health' => $this->rpiProvider->forDevice($entry['key'])->getSystemHealth(),
                ];
            }

            return ResponseHelper::json($response, [
                'timestamp' => time(),
                'default_device' => $this->directory->defaultKeyFor($isAdmin),
                'count' => count($devices),
                'devices' => $devices,
            ]);
        } catch (\Throwable $e) {
            error_log('[realtime] ' . $e->getMessage());

            return ResponseHelper::json($response, ['error' => 'Erreur serveur'], 500);
        }
    }

    /**
     * @param callable(string, RpiRealtimeDataProvider): Response $handler
     */
    private function withDevice(Request $request, Response $response, callable $handler): Response
    {
        $requested = $request->getQueryParams()['device'] ?? null;
        $requested = is_scalar($requested) ? trim((string) $requested) : null;
        if ($requested !== null && $requested !== '' && !RpiDeviceDirectory::isValidKey($requested)) {
            return ResponseHelper::json($response, ['error' => 'device invalide'], 400);
        }

        try {
            $isAdmin = $this->authService->isAdmin();
            if ($requested !== null && $requested !== '' && !$this->directory->isAccessible($requested, $isAdmin)) {
                return ResponseHelper::json($response, ['error' => 'device inconnu'], 404);
            }
            $key = $requested !== null && $requested !== ''
                ? $this->directory->canonicalKey($requested)
                : $this->directory->defaultKeyFor($isAdmin);

            return $handler($key, $this->rpiProvider->forDevice($key));
        } catch (\Throwable $e) {
            error_log('[realtime] ' . $e->getMessage());

            return ResponseHelper::json($response, ['error' => 'Erreur serveur'], 500);
        }
    }

    /**
     * @return array{device: string, device_label: string, device_declared: bool}
     */
    private function deviceFields(string $key): array
    {
        $entry = $this->directory->entry($key);

        return ['device' => $key, 'device_label' => $entry['label'], 'device_declared' => $entry['declared']];
    }

    /**
     * @param array{key: string, device: string|null, label: string, location: string|null, declared: bool, device_id: string|null, last_reading: string|null, last_received: string|null, readings_24h: int} $entry
     * @return array<string, mixed>
     */
    private static function publicEntry(array $entry): array
    {
        return [
            'device' => $entry['key'],
            'label' => $entry['label'],
            'location' => $entry['location'],
            'declared' => $entry['declared'],
            'device_id' => $entry['device_id'],
            'last_reading' => $entry['last_reading'],
            'last_received' => $entry['last_received'],
            'readings_24h' => $entry['readings_24h'],
        ];
    }
}
