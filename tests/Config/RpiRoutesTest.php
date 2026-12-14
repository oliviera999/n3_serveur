<?php

declare(strict_types=1);

namespace Tests\Config;

use App\Config\Env;
use App\Config\TableConfig;
use DI\ContainerBuilder;
use PDO;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Slim\App;
use Slim\Factory\AppFactory;
use Slim\Psr7\Factory\ServerRequestFactory;
use Tests\Support\RpiSqliteSchema;

/**
 * Bout en bout des routes `config/routes_rpi.php` : vraie application Slim,
 * vrai container (config/dependencies.php, PDO remplacé par SQLite en mémoire),
 * EnvironmentMiddleware par préfixe — POST firmware, API temps réel et page.
 */
final class RpiRoutesTest extends TestCase
{
    private PDO $pdo;
    private string $apiKey = 'rpi-routes-key';
    /** @var array<string, string|null> */
    private array $previousEnv = [];

    protected function setUp(): void
    {
        parent::setUp();
        if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
            $this->markTestSkipped('PDO sqlite driver not available');
        }
        foreach (['API_KEY', 'API_SIG_SECRET', 'HMAC_STRICT_MODE', 'FIRMWARE_RATE_LIMIT_MAX'] as $key) {
            $this->previousEnv[$key] = isset($_ENV[$key]) ? (string) $_ENV[$key] : (getenv($key) !== false ? (string) getenv($key) : null);
        }
        // Aligner la clé POST sur celle que AbstractPostDataController verra dans $_ENV
        // après Env::load() (Dotenv peut réécrire $_ENV sans synchroniser putenv).
        $ref = new \ReflectionClass(Env::class);
        $loaded = $ref->getProperty('loaded');
        $loaded->setAccessible(true);
        $loaded->setValue(null, false);
        Env::load();
        $existing = trim((string) ($_ENV['API_KEY'] ?? ''));
        if ($existing !== '') {
            $this->apiKey = $existing;
        } else {
            // Sans .env (CI) : poser la clé de test, sinon le POST répond 500 « Configuration
            // serveur manquante » (régression 6.41.0 qui avait retiré cette affectation).
            $_ENV['API_KEY'] = $this->apiKey;
            $_SERVER['API_KEY'] = $this->apiKey;
            putenv('API_KEY=' . $this->apiKey);
        }
        $_ENV['HMAC_STRICT_MODE'] = '0';
        $_SERVER['HMAC_STRICT_MODE'] = '0';
        putenv('HMAC_STRICT_MODE=0');

        $this->pdo = new PDO('sqlite::memory:');
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        RpiSqliteSchema::create($this->pdo);
        // Catalogue d'appareils présent (comme en prod) : illisible, il rendrait tout privé (6.69.0).
        $this->pdo->exec('CREATE TABLE iotDevices (device_id TEXT PRIMARY KEY, family TEXT, board TEXT, label TEXT, env TEXT,
            page_key TEXT, page_url TEXT, live_module_id TEXT, live_health_url TEXT, active INTEGER DEFAULT 1,
            admin_only INTEGER NOT NULL DEFAULT 0, sort_order INTEGER DEFAULT 1000, notes TEXT, updated_by TEXT)');
    }

    protected function tearDown(): void
    {
        TableConfig::resetRequestEnvironment();
        foreach ($this->previousEnv as $key => $value) {
            if ($value === null) {
                unset($_ENV[$key], $_SERVER[$key]);
                putenv($key);
            } else {
                $_ENV[$key] = $value;
                $_SERVER[$key] = $value;
                putenv($key . '=' . $value);
            }
        }
        parent::tearDown();
    }

    /**
     * @return App<\Psr\Container\ContainerInterface|null>
     */
    private function app(?bool $admin = null): App
    {
        $pdo = $this->pdo;
        $builder = new ContainerBuilder();
        $builder->useAutowiring(true);
        $builder->addDefinitions(__DIR__ . '/../../config/dependencies.php');
        $builder->addDefinitions([PDO::class => static fn (): PDO => $pdo]);
        if ($admin !== null) {
            $auth = $this->createMock(\App\Security\AuthService::class);
            $auth->method('isAdmin')->willReturn($admin);
            $auth->method('isAuthenticated')->willReturn(true);
            $auth->method('canAccessControl')->willReturn(true);
            $builder->addDefinitions([\App\Security\AuthService::class => $auth]);
        }

        AppFactory::setContainer($builder->build());
        $app = AppFactory::create();
        require __DIR__ . '/../../config/routes_rpi.php';
        $app->addRoutingMiddleware();

        return $app;
    }

    /**
     * @param array<string, string>|null $body
     */
    private function request(App $app, string $method, string $path, ?array $body = null): ResponseInterface
    {
        // Remplace la clé « bonne » de test, laisse passer les clés volontairement fausses.
        if ($body !== null && ($body['api_key'] ?? null) === 'rpi-routes-key') {
            $body['api_key'] = $this->apiKey;
        }
        $request = (new ServerRequestFactory())->createServerRequest($method, $path);
        if ($body !== null) {
            $request = $request
                ->withHeader('Content-Type', 'application/x-www-form-urlencoded')
                ->withParsedBody($body);
        }
        $response = $app->handle($request);
        TableConfig::resetRequestEnvironment();

        return $response;
    }

    /**
     * @return array<string, mixed>
     */
    private function json(ResponseInterface $response): array
    {
        $data = json_decode((string) $response->getBody(), true);
        $this->assertIsArray($data, (string) $response->getBody());

        return $data;
    }

    public function testFirmwarePostThenRealtimeApiOnTestPrefix(): void
    {
        $app = $this->app();

        $post = $this->request($app, 'POST', '/rpi-test/post-data', [
            'api_key' => $this->apiKey,
            'sensor' => 'rpi',
            'version' => '1.0.0',
            'TempAir' => '21.5',
            'Humidite' => '48.2',
            'Pression' => '1013.4',
        ]);
        $this->assertSame(200, $post->getStatusCode(), (string) $post->getBody());
        $this->assertSame(1, (int) $this->pdo->query('SELECT COUNT(*) FROM rpiDataTest')->fetchColumn());
        $this->assertSame(0, (int) $this->pdo->query('SELECT COUNT(*) FROM rpiData')->fetchColumn());

        $latest = $this->json($this->request($app, 'GET', '/rpi-test/api/realtime/sensors/latest'));
        $this->assertEqualsWithDelta(21.5, (float) $latest['sensors']['TempAir'], 1e-9);
        $this->assertEqualsWithDelta(48.2, (float) $latest['sensors']['Humidite'], 1e-9);
        $this->assertArrayHasKey('Uptime', $latest['sensors']);

        $since = $this->json($this->request($app, 'GET', '/rpi-test/api/realtime/sensors/since/' . (time() - 60)));
        $this->assertSame(1, $since['count']);

        $health = $this->json($this->request($app, 'GET', '/rpi-test/api/realtime/system/health'));
        $this->assertTrue($health['online']);
        $this->assertSame(1, $health['readings_today']);

        $outputs = $this->json($this->request($app, 'GET', '/rpi-test/api/realtime/outputs/state'));
        $this->assertSame([], $outputs['outputs']);

        $alerts = $this->json($this->request($app, 'GET', '/rpi-test/api/realtime/alerts/active'));
        $this->assertSame(0, $alerts['count']);

        // Le préfixe prod lit sa propre table (vide).
        $prodLatest = $this->json($this->request($app, 'GET', '/rpi/api/realtime/sensors/latest'));
        $this->assertSame([], $prodLatest['sensors']);
    }

    public function testProdPrefixWritesProdTableAndRejectsBadKey(): void
    {
        $app = $this->app();

        $bad = $this->request($app, 'POST', '/rpi/post-data', [
            'api_key' => 'wrong', 'sensor' => 'rpi', 'version' => '1.0.0',
        ]);
        $this->assertSame(401, $bad->getStatusCode());

        $ok = $this->request($app, 'POST', '/rpi/post-data', [
            'api_key' => $this->apiKey, 'sensor' => 'rpi', 'version' => '1.0.0', 'Pression' => '1009.8',
        ]);
        $this->assertSame(200, $ok->getStatusCode());
        $this->assertSame(1, (int) $this->pdo->query('SELECT COUNT(*) FROM rpiData')->fetchColumn());
        $this->assertSame(0, (int) $this->pdo->query('SELECT COUNT(*) FROM rpiDataTest')->fetchColumn());
    }

    public function testDataPageRendersOnBothPrefixes(): void
    {
        $app = $this->app();
        $this->request($app, 'POST', '/rpi-test/post-data', [
            'api_key' => $this->apiKey, 'sensor' => 'rpi', 'version' => '1.0.0', 'TempAir' => '19.5',
        ]);

        $test = $this->request($app, 'GET', '/rpi-test');
        $this->assertSame(200, $test->getStatusCode());
        $html = (string) $test->getBody();
        $this->assertStringContainsString('Raspberry Pi', $html);
        $this->assertStringContainsString('data-sensor="TempAir"', $html);
        $this->assertStringContainsString('rpiDataTest', $html);

        $prod = $this->request($app, 'GET', '/rpi');
        $this->assertSame(200, $prod->getStatusCode());
        $this->assertStringContainsString('Aucune donnée enregistrée', (string) $prod->getBody());
    }

    // ── Multi-appareils (6.67.0) ─────────────────────────────────────────────────────────────

    private function postDevice(App $app, ?string $device, string $temp): void
    {
        $body = ['api_key' => $this->apiKey, 'sensor' => 'rpi', 'version' => '1.1.0', 'TempAir' => $temp];
        if ($device !== null) {
            $body['device'] = $device;
        }
        $response = $this->request($app, 'POST', '/rpi-test/post-data', $body);
        $this->assertSame(200, $response->getStatusCode(), (string) $response->getBody());
    }

    public function testRealtimeApiIsScopedByDeviceParameter(): void
    {
        $app = $this->app();
        $this->postDevice($app, null, '10.5');            // client 1.0.0
        $this->postDevice($app, 'raspN3-f873', '21.5');
        $this->postDevice($app, 'salle-12', '18.0');

        $a = $this->json($this->request($app, 'GET', '/rpi-test/api/realtime/sensors/latest?device=raspN3-f873'));
        $this->assertEqualsWithDelta(21.5, (float) $a['sensors']['TempAir'], 1e-9);
        $this->assertSame('raspN3-f873', $a['device']);
        $this->assertFalse($a['device_declared']);
        $this->assertSame('raspN3-f873 (appareil non déclaré)', $a['device_label']);

        $principal = $this->json($this->request($app, 'GET', '/rpi-test/api/realtime/sensors/latest?device=_principal'));
        $this->assertEqualsWithDelta(10.5, (float) $principal['sensors']['TempAir'], 1e-9);

        $since = $this->json($this->request($app, 'GET', '/rpi-test/api/realtime/sensors/since/' . (time() - 60) . '?device=salle-12'));
        $this->assertSame(1, $since['count']);
        $this->assertEqualsWithDelta(18.0, (float) $since['readings'][0]['sensors']['TempAir'], 1e-9);

        $health = $this->json($this->request($app, 'GET', '/rpi-test/api/realtime/system/health?device=raspN3-f873'));
        $this->assertTrue($health['online']);
        $this->assertSame(1, $health['readings_today'], 'santé PAR appareil');
        $this->assertSame('raspN3-f873', $health['device']);

        $unknown = $this->json($this->request($app, 'GET', '/rpi-test/api/realtime/system/health?device=inconnu'));
        $this->assertFalse($unknown['online']);
        $this->assertSame(0, $unknown['readings_today']);

        $bad = $this->request($app, 'GET', '/rpi-test/api/realtime/sensors/latest?device=a%20b');
        $this->assertSame(400, $bad->getStatusCode());
        $this->assertSame('device invalide', $this->json($bad)['error']);
    }

    public function testWithoutDeviceParameterTheDefaultDeviceIsServed(): void
    {
        $app = $this->app();
        // Client 1.0.0 seul : comportement historique, l'appareil principal.
        $this->postDevice($app, null, '10.5');
        $legacy = $this->json($this->request($app, 'GET', '/rpi-test/api/realtime/sensors/latest'));
        $this->assertSame('_principal', $legacy['device']);
        $this->assertEqualsWithDelta(10.5, (float) $legacy['sensors']['TempAir'], 1e-9);

        // Un Pi nommé poste ensuite : aucun Pi déclaré → le plus récemment reçu.
        $this->pdo->exec("UPDATE rpiDataTest SET received_at = '" . date('Y-m-d H:i:s', time() - 120) . "'");
        $this->postDevice($app, 'raspN3-f873', '21.5');
        // Nouveau container, comme une nouvelle requête HTTP en production (annuaire relu).
        $latest = $this->json($this->request($this->app(), 'GET', '/rpi-test/api/realtime/sensors/latest'));
        $this->assertSame('raspN3-f873', $latest['device']);
    }

    public function testDevicesEndpointListsEachRaspberryWithItsHealth(): void
    {
        $app = $this->app();
        $this->postDevice($app, 'raspN3-f873', '21.5');
        $this->postDevice($app, 'raspN3-f873', '21.6');
        $this->postDevice($app, 'salle-12', '18.0');

        $list = $this->json($this->request($app, 'GET', '/rpi-test/api/realtime/devices'));

        $this->assertSame(2, $list['count']);
        $byKey = array_column($list['devices'], null, 'device');
        $this->assertSame(2, $byKey['raspN3-f873']['readings_24h']);
        $this->assertSame(2, $byKey['raspN3-f873']['health']['readings_today']);
        $this->assertSame(1, $byKey['salle-12']['health']['readings_today']);
        $this->assertTrue($byKey['salle-12']['health']['online']);
        $this->assertFalse($byKey['salle-12']['declared']);
        $this->assertContains($list['default_device'], ['raspN3-f873', 'salle-12']);

        // Le préfixe prod ne voit pas les Pi de test.
        $this->assertSame(0, $this->json($this->request($app, 'GET', '/rpi/api/realtime/devices'))['count']);
    }

    public function testDataPageShowsDeviceSelectorAndKeepsDeviceInFormAndPolling(): void
    {
        $app = $this->app();
        $this->postDevice($app, 'raspN3-f873', '21.5');
        $this->postDevice($app, 'salle-12', '18.25');

        $page = $this->request($app, 'GET', '/rpi-test?device=salle-12');
        $this->assertSame(200, $page->getStatusCode());
        $html = (string) $page->getBody();
        $this->assertStringContainsString('rpi-device-selector', $html);
        $this->assertStringContainsString('data-device="raspN3-f873"', $html);
        $this->assertMatchesRegularExpression('/data-device="salle-12"[^>]*aria-current="page"/s', $html);
        $this->assertStringContainsString('device=salle-12', $html, 'formulaire de période / export CSV limité à l\'appareil');
        $this->assertStringContainsString('"?device=salle-12"', $html, 'polling temps réel avec ?device=');
        $this->assertStringContainsString('data-sensor="TempAir" data-decimals="1">18,3<', $html, 'cartes de l\'appareil choisi');
    }

    public function testDataPageHidesMeasuresTheDeviceNeverSends(): void
    {
        $app = $this->app();
        // Pi sans humidité (type BMP280) : seulement température / pression.
        $this->postDevice($app, 'salle-12', '18.25');

        $html = (string) $this->request($app, 'GET', '/rpi-test?device=salle-12')->getBody();
        $this->assertStringContainsString('data-sensor="TempAir"', $html);
        $this->assertStringNotContainsString('data-sensor="Humidite"', $html, 'humidité jamais reçue : carte masquée');
        $this->assertStringContainsString("Non mesuré par ce Raspberry", $html);
        $this->assertStringContainsString('Non mesuré par ce Raspberry : Humidité relative', $html);
        $this->assertStringContainsString('sans mesure d\'humidité (type BMP280)', $html);
    }

    // ── Raspberry réservés aux administrateurs (6.69.0) ──────────────────────────────────────

    private function declareDevices(): void
    {
        $this->pdo->exec("INSERT INTO iotDevices (device_id, family, board, label, env, active, admin_only, sort_order)
            VALUES ('n3-rpi-maison', 'rpi', 'raspN3-dddd', 'Maison', 'rpi_test', 1, 1, 1),
                   ('n3-rpi-salle12', 'rpi', 'salle-12', 'Salle 12', 'rpi_test', 1, 0, 2)");
    }

    public function testAdminOnlyRaspberryIsInvisibleAndBlockedForOthers(): void
    {
        $this->declareDevices();
        $app = $this->app(false);
        $this->postDevice($app, 'raspN3-dddd', '21.5');
        $this->postDevice($app, 'salle-12', '18.25');

        $blocked = $this->request($app, 'GET', '/rpi-test/api/realtime/sensors/latest?device=raspN3-dddd');
        $this->assertSame(404, $blocked->getStatusCode());
        $this->assertSame(['error' => 'device inconnu'], $this->json($blocked));
        $this->assertSame(404, $this->request($app, 'GET', '/rpi-test/api/realtime/system/health?device=raspN3-dddd')->getStatusCode());
        $this->assertSame(404, $this->request($app, 'GET', '/rpi-test/api/realtime/sensors/latest?device=RASPN3-DDDD')->getStatusCode(), 'casse modifiée : toujours bloqué');

        $list = $this->json($this->request($app, 'GET', '/rpi-test/api/realtime/devices'));
        $this->assertSame(['salle-12'], array_column($list['devices'], 'device'));
        $this->assertSame('salle-12', $list['default_device']);
        $this->assertSame('salle-12', $this->json($this->request($app, 'GET', '/rpi-test/api/realtime/sensors/latest'))['device']);

        $html = (string) $this->request($app, 'GET', '/rpi-test?device=raspN3-dddd')->getBody();
        $this->assertStringNotContainsString('raspN3-dddd', $html, 'ni lien, ni identifiant du Pi réservé');
        $this->assertStringNotContainsString('Maison', $html);
        $this->assertStringContainsString('"?device=salle-12"', $html, 'Pi par défaut visible servi à la place');
    }

    public function testAdminSeesAdminOnlyRaspberry(): void
    {
        $this->declareDevices();
        $app = $this->app(true);
        $this->postDevice($app, 'raspN3-dddd', '21.5');

        $this->assertSame(200, $this->request($app, 'GET', '/rpi-test/api/realtime/sensors/latest?device=raspN3-dddd')->getStatusCode());
        $list = $this->json($this->request($app, 'GET', '/rpi-test/api/realtime/devices'));
        $this->assertContains('raspN3-dddd', array_column($list['devices'], 'device'));
        $this->assertStringContainsString('data-sensor="TempAir" data-decimals="1">21,5<', (string) $this->request($app, 'GET', '/rpi-test?device=raspN3-dddd')->getBody());
    }

    // ── Page de contrôle (6.69.0) ────────────────────────────────────────────────────────────

    public function testControlPageRequiresLogin(): void
    {
        $response = $this->request($this->app(), 'GET', '/rpi-control');

        $this->assertSame(302, $response->getStatusCode());
        $this->assertStringStartsWith('/login?redirect=', $response->getHeaderLine('Location'));
    }

    public function testControlPageListsDevicesMeasuresAndAdminToggle(): void
    {
        $this->declareDevices();
        $app = $this->app(true);
        $this->postDevice($app, 'raspN3-dddd', '21.5');
        $this->postDevice($app, 'salle-12', '18.25');

        $response = $this->request($app, 'GET', '/rpi-control-test');
        $this->assertSame(200, $response->getStatusCode());
        $html = (string) $response->getBody();
        $this->assertStringContainsString('Contrôle — Raspberry Pi', $html);
        $this->assertStringContainsString('data-device-key="salle-12"', $html);
        $this->assertStringContainsString('data-device-key="raspN3-dddd"', $html, 'admin : Pi réservé listé');
        $this->assertMatchesRegularExpression('/data-device-id="n3-rpi-maison" checked/', $html);
        $this->assertStringContainsString('/rpi-test?device=salle-12', $html);
        $this->assertStringContainsString('Humidité relative', $html, 'mesure non reçue listée');
        $this->assertStringContainsString('/api/display-presets/rpi', $html);
    }

    public function testControlPageHidesAdminOnlyDevicesFromOperators(): void
    {
        $this->declareDevices();
        $app = $this->app(false);
        $this->postDevice($app, 'raspN3-dddd', '21.5');

        $html = (string) $this->request($app, 'GET', '/rpi-control-test')->getBody();
        $this->assertStringNotContainsString('raspN3-dddd', $html);
        $this->assertStringNotContainsString('rpi-admin-only-cb', $html, 'bascule réservée aux admins');
        $this->assertStringContainsString('data-device-key="salle-12"', $html);
    }
}
