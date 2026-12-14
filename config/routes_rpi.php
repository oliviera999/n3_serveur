<?php

/**
 * Routes RPI — Raspberry Pi + capteur BME280 (température / humidité / pression).
 * Inclus depuis public/index.php — la variable $app doit être en scope.
 *
 * Famille « mesure seule » (comme le banc énergie) : page publique + ingestion + API
 * temps réel, sans table outputs ni heartbeat. Chaque environnement a son préfixe d'URL :
 *   - prod      → /rpi       (table rpiData)
 *   - rpi_test  → /rpi-test  (table rpiDataTest)
 *
 * Auth : /…/post-data = HMAC (X-Sig-* ou timestamp+signature) avec repli api_key
 * (RpiPostDataController) ; page et API realtime publiques (lecture seule).
 * Multi-appareils (6.67.0) : `?device=` sur la page et l'API (sans paramètre : appareil par
 * défaut) ; `…/api/realtime/devices` liste chaque Raspberry avec sa santé.
 * Page de contrôle (6.69.0) : /rpi-control (prod) et /rpi-control-test (rpi_test), opérateur+ :
 * Raspberry connus, mesures reçues, bascule « réservé aux admins », presets d'affichage.
 * Contrat : docs/API_RPI.md.
 */

use App\Controller\Rpi\RpiControlController;
use App\Controller\Rpi\RpiDataController;
use App\Controller\Rpi\RpiPostDataController;
use App\Controller\Rpi\RpiRealtimeApiController;
use App\Middleware\EnvironmentMiddleware;

// Garde d'inclusion : $app est fourni par le scope appelant (public/index.php, tests).
if (!isset($app) || !$app instanceof \Slim\App) {
    throw new \LogicException('config/routes_rpi.php doit être inclus avec une instance Slim\\App dans $app.');
}

foreach (['prod' => 'rpi', 'rpi_test' => 'rpi-test'] as $rpiEnv => $rpiPrefix) {
    $app->group('', function ($group) use ($rpiPrefix) {
        // Page publique (POST = formulaire de période / export CSV, jeton CSRF vérifié par DateRangeExtractor).
        $group->map(['GET', 'POST'], "/{$rpiPrefix}", [RpiDataController::class, 'show']);
        // Ingestion Raspberry (form-urlencoded).
        $group->post("/{$rpiPrefix}/post-data", [RpiPostDataController::class, 'handle']);
        // API temps réel (polling UI).
        $group->get("/{$rpiPrefix}/api/realtime/sensors/latest", [RpiRealtimeApiController::class, 'getLatestSensors']);
        $group->get("/{$rpiPrefix}/api/realtime/sensors/since/{timestamp}", [RpiRealtimeApiController::class, 'getSensorsSince']);
        $group->get("/{$rpiPrefix}/api/realtime/outputs/state", [RpiRealtimeApiController::class, 'getOutputsState']);
        $group->get("/{$rpiPrefix}/api/realtime/system/health", [RpiRealtimeApiController::class, 'getSystemHealth']);
        $group->get("/{$rpiPrefix}/api/realtime/alerts/active", [RpiRealtimeApiController::class, 'getActiveAlerts']);
        $group->get("/{$rpiPrefix}/api/realtime/devices", [RpiRealtimeApiController::class, 'getDevices']);
    })->add(new EnvironmentMiddleware($rpiEnv));
}

// Page de contrôle (opérateur+, auth session/token) — modèle /energie-control, sans GPIO.
$applyAuthRpi = $applyAuth ?? null;
foreach (['prod' => 'rpi-control', 'rpi_test' => 'rpi-control-test'] as $rpiEnv => $controlPath) {
    $route = $app->get("/{$controlPath}", [RpiControlController::class, 'show'])
        ->add(new EnvironmentMiddleware($rpiEnv));
    if ($applyAuthRpi !== null) {
        $route->add($applyAuthRpi);
    }
}
