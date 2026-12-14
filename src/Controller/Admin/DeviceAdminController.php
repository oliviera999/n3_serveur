<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Config\TableConfig;
use App\Repository\BoardRepository;
use App\Repository\IotDeviceRepository;
use App\Repository\NavPageRepository;
use App\Security\AuthService;
use App\Service\LogService;
use App\Service\Rpi\RpiDeviceDirectory;
use App\Util\RequestHelper;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

/**
 * CRUD admin du catalogue d'appareils (instances de familles connues).
 */
final class DeviceAdminController
{
    /** Defaults de pages / live par famille (prod). */
    private const FAMILY_DEFAULTS = [
        'ffp3' => [
            'page_key' => 'aquaponie',
            'page_url' => '/aquaponie',
            'live_module_id' => null,
            'live_health_url' => '/api/realtime/system/health',
            'env' => 'prod',
        ],
        'msp1' => [
            'page_key' => 'potager',
            'page_url' => '/meteo',
            'live_module_id' => null,
            'live_health_url' => '/msp1/api/realtime/system/health',
            'env' => 'prod',
        ],
        'n3pp' => [
            'page_key' => 'elevage',
            'page_url' => '/serre',
            'live_module_id' => null,
            'live_health_url' => '/n3pp/api/realtime/system/health',
            'env' => 'prod',
        ],
        'energie' => [
            'page_key' => 'energie',
            'page_url' => '/energie',
            'live_module_id' => null,
            'live_health_url' => '/energie/api/realtime/system/health',
            'env' => 'prod',
        ],
        'rpi' => [
            'page_key' => 'rpi',
            'page_url' => '/rpi',
            'live_module_id' => null,
            'live_health_url' => '/rpi/api/realtime/system/health',
            'env' => 'prod',
        ],
        'pgl' => [
            'page_key' => 'pgl',
            'page_url' => '/pgl',
            'live_module_id' => null,
            'live_health_url' => null,
            'env' => 'prod',
        ],
        'gallery' => [
            'page_key' => 'gallery',
            'page_url' => '/gallery',
            'live_module_id' => null,
            'live_health_url' => null,
            'env' => 'prod',
        ],
    ];

    public function __construct(
        private IotDeviceRepository $deviceRepository,
        private NavPageRepository $navPageRepository,
        private BoardRepository $boardRepository,
        private AuthService $authService,
        private LogService $logger,
    ) {
    }

    public function list(Request $request, Response $response): Response
    {
        return $this->json($response, [
            'success' => true,
            'families' => IotDeviceRepository::FAMILIES,
            'devices' => $this->deviceRepository->findAll(false),
        ]);
    }

    public function create(Request $request, Response $response): Response
    {
        if (!$this->authService->isAdmin()) {
            return $this->json($response, [
                'success' => false,
                'error' => 'Action réservée aux administrateurs.',
            ], 403);
        }

        $params = RequestHelper::extractParams($request);
        $deviceId = strtolower(trim((string) ($params['device_id'] ?? '')));
        $family = strtolower(trim((string) ($params['family'] ?? '')));
        $label = trim((string) ($params['label'] ?? ''));
        $board = trim((string) ($params['board'] ?? ''));
        $env = trim((string) ($params['env'] ?? ''));
        $showInNav = $this->toBool($params['show_in_nav'] ?? true);
        $notes = trim((string) ($params['notes'] ?? ''));

        if (!preg_match('/^n3-[a-z0-9-]{2,48}$/', $deviceId)) {
            return $this->json($response, [
                'success' => false,
                'error' => 'Identifiant invalide (attendu n3-…, lettres/chiffres/tirets).',
            ], 400);
        }
        if (!in_array($family, IotDeviceRepository::FAMILIES, true)) {
            return $this->json($response, [
                'success' => false,
                'error' => 'Famille inconnue. Autorisées : ' . implode(', ', IotDeviceRepository::FAMILIES),
            ], 400);
        }
        if ($label === '' || mb_strlen($label) > 128) {
            return $this->json($response, [
                'success' => false,
                'error' => 'Libellé requis (max 128 caractères).',
            ], 400);
        }
        if ($family === 'rpi' && $board !== '' && !RpiDeviceDirectory::isValidDevice($board)) {
            return $this->json($response, [
                'success' => false,
                'error' => 'Raspberry : le champ Board doit reprendre la valeur « device » envoyée par le Pi '
                    . '(1 à 30 caractères : lettres, chiffres, tirets) ; vide = Raspberry principal sans identifiant.',
            ], 400);
        }
        if ($this->deviceRepository->findByDeviceId($deviceId) !== null) {
            return $this->json($response, [
                'success' => false,
                'error' => 'Cet identifiant existe déjà.',
            ], 409);
        }

        $defaults = self::FAMILY_DEFAULTS[$family];
        if ($env === '') {
            $env = $defaults['env'];
        }
        if ($family === 'rpi') {
            $defaults = self::rpiDefaults($env, $board);
        }
        // FAMILY_DEFAULTS fournit toujours page_key / page_url (non vides) ; live_health_url
        // peut être null (familles sans API live) : `?:` ne laisse donc jamais de chaîne vide.
        $pageKey = trim((string) ($params['page_key'] ?? '')) ?: $defaults['page_key'];
        $pageUrl = trim((string) ($params['page_url'] ?? '')) ?: $defaults['page_url'];
        $liveUrl = trim((string) ($params['live_health_url'] ?? '')) ?: $defaults['live_health_url'];
        $liveId = trim((string) ($params['live_module_id'] ?? ''));
        if ($liveId === '' && $liveUrl !== null) {
            $liveId = $deviceId;
        }

        $user = $this->authService->getCurrentUser();

        try {
            $this->deviceRepository->upsert([
                'device_id' => $deviceId,
                'family' => $family,
                'board' => $board !== '' ? $board : null,
                'label' => $label,
                'env' => $env,
                'page_key' => $pageKey,
                'page_url' => $pageUrl,
                'live_module_id' => $liveId !== '' ? $liveId : null,
                'live_health_url' => $liveUrl,
                'active' => true,
                'sort_order' => 1000,
                'notes' => $notes !== '' ? $notes : null,
                'updated_by' => $user,
            ]);

            // Raspberry : une seule entrée de menu (page /rpi avec sélecteur), jamais une par Pi.
            if ($showInNav && !($family === 'rpi' && self::isRpiDevicePageKey($pageKey))) {
                $this->navPageRepository->setActive($pageKey, $label, $pageUrl, true, $user);
            }

            // Board FFP3 / outputs legacy : enregistrer dans Boards si board numérique
            if ($board !== '' && ctype_digit($board) && !$this->boardRepository->exists($board)) {
                $this->boardRepository->create($board);
            }

            $this->logger->info('Appareil IoT ajouté depuis supervision', [
                'device_id' => $deviceId,
                'family' => $family,
                'who' => $user ?? 'n/a',
            ]);
        } catch (\Throwable $e) {
            $this->logger->error('Échec création appareil IoT', ['error' => $e->getMessage()]);

            return $this->json($response, [
                'success' => false,
                'error' => 'Enregistrement impossible.',
            ], 500);
        }

        return $this->json($response, [
            'success' => true,
            'device' => $this->deviceRepository->findByDeviceId($deviceId),
        ], 201);
    }

    /**
     * Valeurs par défaut d'un Raspberry (multi-appareils, 6.67.0) : page, entrée de menu et carte
     * Live propres à l'appareil (`?device=<board>`), sur le préfixe de son environnement.
     *
     * @return array{page_key: string, page_url: string, live_module_id: null, live_health_url: string, env: string}
     */
    private static function rpiDefaults(string $env, string $board): array
    {
        $prefix = $env === 'rpi_test' ? '/rpi-test' : '/rpi';
        $key = $env === 'rpi_test' ? 'rpi-test' : 'rpi';
        $query = '';
        if ($board !== '') {
            $query = '?device=' . rawurlencode($board);
            $key .= '-' . strtolower($board);
        }

        return [
            'page_key' => $key,
            'page_url' => $prefix . $query,
            'live_module_id' => null,
            'live_health_url' => $prefix . '/api/realtime/system/health' . $query,
            'env' => $env,
        ];
    }

    public function update(Request $request, Response $response, array $args): Response
    {
        if (!$this->authService->isAdmin()) {
            return $this->json($response, [
                'success' => false,
                'error' => 'Action réservée aux administrateurs.',
            ], 403);
        }

        $deviceId = (string) ($args['id'] ?? '');
        $existing = $this->deviceRepository->findByDeviceId($deviceId);
        if ($existing === null) {
            return $this->json($response, [
                'success' => false,
                'error' => 'Appareil inconnu.',
            ], 404);
        }

        $params = RequestHelper::extractParams($request);
        $user = $this->authService->getCurrentUser();

        if (array_key_exists('active', $params)) {
            $this->deviceRepository->setActive($deviceId, $this->toBool($params['active']), $user);
        }

        $label = array_key_exists('label', $params)
            ? trim((string) $params['label'])
            : (string) $existing['label'];
        $board = array_key_exists('board', $params)
            ? trim((string) $params['board'])
            : (string) ($existing['board'] ?? '');
        $notes = array_key_exists('notes', $params)
            ? trim((string) $params['notes'])
            : (string) ($existing['notes'] ?? '');

        if ($label === '' || mb_strlen($label) > 128) {
            return $this->json($response, [
                'success' => false,
                'error' => 'Libellé requis (max 128 caractères).',
            ], 400);
        }
        if (mb_strlen($notes) > 255) {
            return $this->json($response, [
                'success' => false,
                'error' => 'Lieu / notes : 255 caractères au plus.',
            ], 400);
        }
        $family = (string) $existing['family'];
        if ($family === 'rpi' && $board !== '' && !RpiDeviceDirectory::isValidDevice($board)) {
            return $this->json($response, [
                'success' => false,
                'error' => 'Raspberry : Board = valeur « device » envoyée par le Pi (1 à 30 caractères : lettres, chiffres, tirets).',
            ], 400);
        }

        $currentEnv = (string) ($existing['env'] ?? 'prod');
        $env = array_key_exists('env', $params) ? trim((string) $params['env']) : $currentEnv;
        if ($env === '') {
            $env = $currentEnv;
        }
        if (!in_array($env, TableConfig::environments(), true)) {
            return $this->json($response, [
                'success' => false,
                'error' => 'Environnement inconnu. Autorisés : ' . implode(', ', TableConfig::environments()),
            ], 400);
        }
        $active = array_key_exists('active', $params)
            ? $this->toBool($params['active'])
            : ((int) ($existing['active'] ?? 1) === 1);
        $pageKey = isset($existing['page_key']) ? (string) $existing['page_key'] : null;
        $pageUrl = isset($existing['page_url']) ? (string) $existing['page_url'] : null;
        $liveUrl = isset($existing['live_health_url']) ? (string) $existing['live_health_url'] : null;
        $oldPageKey = $pageKey;
        if ($family === 'rpi' && ($board !== (string) ($existing['board'] ?? '') || $env !== $currentEnv)) {
            // Pi renommé ou changé d'environnement : page, carte Live et entrée de menu suivent
            // la valeur `device` et le préfixe (/rpi ou /rpi-test).
            $defaults = self::rpiDefaults($env, $board);
            $pageKey = $defaults['page_key'];
            $pageUrl = $defaults['page_url'];
            $liveUrl = $defaults['live_health_url'];
        }

        try {
            $this->deviceRepository->upsert([
                'device_id' => $deviceId,
                'family' => $family,
                'board' => $board !== '' ? $board : null,
                'label' => $label,
                'env' => $env,
                'page_key' => $pageKey,
                'page_url' => $pageUrl,
                'live_module_id' => $existing['live_module_id'] ?? null,
                'live_health_url' => $liveUrl,
                'active' => $active,
                'sort_order' => (int) ($existing['sort_order'] ?? 1000),
                'notes' => $notes !== '' ? $notes : null,
                'updated_by' => $user,
            ]);
            if ($family === 'rpi') {
                $this->syncRpiNavPage($oldPageKey, $pageKey, $label, (string) $pageUrl, $active, $user);
            }
        } catch (\Throwable $e) {
            $this->logger->error('Échec mise à jour appareil IoT', ['error' => $e->getMessage()]);

            return $this->json($response, [
                'success' => false,
                'error' => 'Mise à jour impossible.',
            ], 500);
        }

        return $this->json($response, [
            'success' => true,
            'device' => $this->deviceRepository->findByDeviceId($deviceId),
        ]);
    }

    /**
     * `POST /admin/api/devices/{id}/visibility` (`admin_only` = 0|1) : réserve l'appareil aux
     * administrateurs (6.69.0). 409 tant que la migration 2026_12_iot_devices_admin_only.sql
     * n'est pas appliquée.
     */
    public function setVisibility(Request $request, Response $response, array $args): Response
    {
        if (!$this->authService->isAdmin()) {
            return $this->json($response, ['success' => false, 'error' => 'Action réservée aux administrateurs.'], 403);
        }
        $deviceId = (string) ($args['id'] ?? '');
        if ($this->deviceRepository->findByDeviceId($deviceId) === null) {
            return $this->json($response, ['success' => false, 'error' => 'Appareil inconnu.'], 404);
        }
        $params = RequestHelper::extractParams($request);
        if (!array_key_exists('admin_only', $params)) {
            return $this->json($response, ['success' => false, 'error' => 'Paramètre admin_only requis (0 ou 1).'], 400);
        }
        $adminOnly = $this->toBool($params['admin_only']);
        try {
            $this->deviceRepository->setAdminOnly($deviceId, $adminOnly, $this->authService->getCurrentUser());
        } catch (\App\Repository\MissingColumnException) {
            return $this->json($response, [
                'success' => false,
                'error' => 'Réglage indisponible : migration 2026_12_iot_devices_admin_only.sql pas encore appliquée (CRON ou iot_migrate).',
            ], 409);
        }
        $this->logger->info('Visibilité appareil IoT modifiée', [
            'device_id' => $deviceId,
            'admin_only' => $adminOnly,
            'who' => $this->authService->getCurrentUser() ?? 'n/a',
        ]);

        return $this->json($response, ['success' => true, 'device_id' => $deviceId, 'admin_only' => $adminOnly]);
    }

    public function delete(Request $request, Response $response, array $args): Response
    {
        if (!$this->authService->isAdmin()) {
            return $this->json($response, [
                'success' => false,
                'error' => 'Action réservée aux administrateurs.',
            ], 403);
        }

        $deviceId = (string) ($args['id'] ?? '');
        $existing = $this->deviceRepository->findByDeviceId($deviceId);
        if ($existing === null) {
            return $this->json($response, [
                'success' => false,
                'error' => 'Appareil inconnu.',
            ], 404);
        }

        $this->deviceRepository->delete($deviceId, $this->authService->getCurrentUser());
        $pageKey = isset($existing['page_key']) ? (string) $existing['page_key'] : null;
        if ((string) $existing['family'] === 'rpi' && self::isRpiDevicePageKey($pageKey)) {
            // Entrée de menu propre à ce Pi : retirée avec la fiche (les mesures restent en base).
            $this->navPageRepository->setActive((string) $pageKey, (string) $existing['label'], (string) ($existing['page_url'] ?? ''), false, $this->authService->getCurrentUser());
        }
        $this->logger->info('Appareil IoT supprimé', [
            'device_id' => $deviceId,
            'who' => $this->authService->getCurrentUser() ?? 'n/a',
        ]);

        return $this->json($response, ['success' => true]);
    }

    /**
     * Entrée de menu d'un Raspberry après modification de sa fiche. Seules les clés PROPRES à un
     * appareil (`rpi-<device>`, `rpi-test-<device>`) sont touchées : les entrées partagées `rpi` /
     * `rpi-test` (pilotées par les interrupteurs de la supervision) ne changent jamais ici.
     * Une entrée active suit le libellé, l'URL et la clé (Pi renommé) ; elle disparaît si la fiche
     * est désactivée. Une entrée jamais activée n'est pas créée.
     */
    private function syncRpiNavPage(?string $oldKey, ?string $newKey, string $label, string $url, bool $active, ?string $user): void
    {
        $states = $this->navPageRepository->getAllStates();
        $wasShown = self::isRpiDevicePageKey($oldKey) && ($states[(string) $oldKey] ?? false);
        if (!$wasShown) {
            return;
        }
        if ($oldKey !== $newKey) {
            $this->navPageRepository->setActive((string) $oldKey, $label, $url, false, $user);
        }
        if (self::isRpiDevicePageKey($newKey)) {
            $this->navPageRepository->setActive((string) $newKey, $label, $url, $active, $user);
        }
    }

    private static function isRpiDevicePageKey(?string $key): bool
    {
        return $key !== null && $key !== '' && $key !== 'rpi' && $key !== 'rpi-test';
    }

    private function toBool(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }
        if (is_string($value)) {
            return in_array(strtolower(trim($value)), ['1', 'true', 'on', 'yes'], true);
        }

        return (bool) $value;
    }

    /**
     * @param array<string, mixed> $data
     */
    private function json(Response $response, array $data, int $status = 200): Response
    {
        $response->getBody()->write((string) json_encode($data, JSON_UNESCAPED_UNICODE));

        return $response
            ->withStatus($status)
            ->withHeader('Content-Type', 'application/json; charset=utf-8');
    }
}
