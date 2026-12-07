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
    private function app(): App
    {
        $pdo = $this->pdo;
        $builder = new ContainerBuilder();
        $builder->useAutowiring(true);
        $builder->addDefinitions(__DIR__ . '/../../config/dependencies.php');
        $builder->addDefinitions([PDO::class => static fn (): PDO => $pdo]);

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
}
