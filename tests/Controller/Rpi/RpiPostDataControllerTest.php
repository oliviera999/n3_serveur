<?php

declare(strict_types=1);

namespace Tests\Controller\Rpi;

use App\Config\TableConfig;
use App\Controller\Rpi\RpiPostDataController;
use App\Middleware\RawPostBodyMiddleware;
use App\Repository\RpiSensorRepository;
use App\Security\SignatureValidator;
use App\Service\LogService;
use PDO;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Slim\Psr7\Factory\ResponseFactory;
use Slim\Psr7\Factory\ServerRequestFactory;
use Tests\Support\RpiSqliteSchema;

/**
 * Contrat POST du Raspberry Pi + BME280 (`/rpi[-test]/post-data`) : auth HMAC / api_key
 * (même schéma que les firmwares ESP32), validation sensor/version, champs numériques
 * optionnels (NULL si absents ou non numériques) et routage prod / rpi_test
 * vers la bonne table — sur SQLite en mémoire avec le VRAI repository.
 * Multi-appareils (6.67.0) : champ `device` (validé, NULL si absent), `measured_at`
 * (fenêtre [−24 h ; +5 min]) et `received_at`, y compris sans la migration appliquée.
 */
final class RpiPostDataControllerTest extends TestCase
{
    private const API_KEY = 'rpi-test-key';
    private const SIG_SECRET = 'rpi-hmac-secret';

    /** @var array<string, string|null> */
    private array $previousEnv = [];
    private PDO $pdo;

    protected function setUp(): void
    {
        parent::setUp();
        if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
            $this->markTestSkipped('PDO sqlite driver not available');
        }

        foreach (['API_KEY', 'API_SIG_SECRET', 'HMAC_STRICT_MODE', 'HMAC_NONCE_REQUIRED', 'SIG_VALID_WINDOW', 'FIRMWARE_RATE_LIMIT_MAX'] as $key) {
            $this->previousEnv[$key] = isset($_ENV[$key]) ? (string) $_ENV[$key] : null;
            unset($_ENV[$key]);
        }
        $_ENV['API_KEY'] = self::API_KEY;
        $_ENV['HMAC_STRICT_MODE'] = 'false';
        $_ENV['HMAC_NONCE_REQUIRED'] = 'false';

        $this->pdo = new PDO('sqlite::memory:');
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        RpiSqliteSchema::create($this->pdo);

        TableConfig::setEnvironment('rpi_test');
    }

    protected function tearDown(): void
    {
        TableConfig::resetRequestEnvironment();
        foreach ($this->previousEnv as $key => $value) {
            if ($value === null) {
                unset($_ENV[$key]);
            } else {
                $_ENV[$key] = $value;
            }
        }
        parent::tearDown();
    }

    private function controller(?PDO $pdo = null, ?LogService $logger = null): RpiPostDataController
    {
        return new RpiPostDataController(
            $logger ?? $this->createMock(LogService::class),
            null,
            null,
            null,
            new RpiSensorRepository($pdo ?? $this->pdo),
        );
    }

    /**
     * @param array<string, string> $body
     */
    private function post(array $body, string $path = '/rpi-test/post-data'): ServerRequestInterface
    {
        return (new ServerRequestFactory())
            ->createServerRequest('POST', $path)
            ->withHeader('Content-Type', 'application/x-www-form-urlencoded')
            ->withParsedBody($body);
    }

    private function handle(ServerRequestInterface $request): ResponseInterface
    {
        return $this->controller()->handle($request, (new ResponseFactory())->createResponse());
    }

    /**
     * @return array<string, string>
     */
    private function validPayload(): array
    {
        return [
            'api_key' => self::API_KEY,
            'sensor' => 'rpi',
            'version' => '1.0.0',
            'TempAir' => '22.37',
            'Humidite' => '47.9',
            'Pression' => '1012.84',
            'TempCpu' => '48.7',
            'ChargeCpu' => '0.12',
            'Rssi' => '-58',
            'I2cErreurs' => '0',
            'Uptime' => '86400',
        ];
    }

    private function countRows(string $table): int
    {
        return (int) $this->pdo->query("SELECT COUNT(*) FROM {$table}")->fetchColumn();
    }

    /**
     * @return array<string, mixed>
     */
    private function lastRow(string $table): array
    {
        $row = $this->pdo->query("SELECT * FROM {$table} ORDER BY id DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
        $this->assertIsArray($row);

        return $row;
    }

    public function testValidApiKeyInsertsRowInTestTable(): void
    {
        $response = $this->handle($this->post($this->validPayload()));

        $this->assertSame(200, $response->getStatusCode());
        $this->assertStringContainsString('Donnees enregistrees', (string) $response->getBody());
        $this->assertSame(1, $this->countRows('rpiDataTest'));
        $this->assertSame(0, $this->countRows('rpiData'));

        $row = $this->lastRow('rpiDataTest');
        $this->assertSame('rpi', $row['sensor']);
        $this->assertSame('1.0.0', $row['version']);
        $this->assertEqualsWithDelta(22.37, (float) $row['TempAir'], 1e-9);
        $this->assertEqualsWithDelta(47.9, (float) $row['Humidite'], 1e-9);
        $this->assertEqualsWithDelta(1012.84, (float) $row['Pression'], 1e-9);
        $this->assertEqualsWithDelta(48.7, (float) $row['TempCpu'], 1e-9);
        $this->assertEqualsWithDelta(0.12, (float) $row['ChargeCpu'], 1e-9);
        $this->assertSame(-58, (int) $row['Rssi']);
        $this->assertSame(0, (int) $row['I2cErreurs']);
        $this->assertSame(86400, (int) $row['Uptime']);
        $this->assertNotEmpty($row['reading_time']);
    }

    public function testProdEnvironmentWritesProdTable(): void
    {
        TableConfig::setEnvironment('prod');

        $response = $this->handle($this->post($this->validPayload(), '/rpi/post-data'));

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame(1, $this->countRows('rpiData'));
        $this->assertSame(0, $this->countRows('rpiDataTest'));
    }

    public function testInvalidApiKeyIsRejected(): void
    {
        $payload = $this->validPayload();
        $payload['api_key'] = 'wrong';

        $response = $this->handle($this->post($payload));

        $this->assertSame(401, $response->getStatusCode());
        $this->assertSame(0, $this->countRows('rpiDataTest'));
    }

    public function testMissingApiKeyAndSignatureIsRejected(): void
    {
        $payload = $this->validPayload();
        unset($payload['api_key']);

        $this->assertSame(401, $this->handle($this->post($payload))->getStatusCode());
        $this->assertSame(0, $this->countRows('rpiDataTest'));
    }

    public function testValidLegacyHmacAuthenticatesEvenWithWrongApiKey(): void
    {
        $_ENV['API_SIG_SECRET'] = self::SIG_SECRET;
        $ts = time();
        $payload = $this->validPayload();
        $payload['api_key'] = 'wrong';
        $payload['timestamp'] = (string) $ts;
        $payload['signature'] = SignatureValidator::createSignature($ts, self::SIG_SECRET);

        $this->assertSame(200, $this->handle($this->post($payload))->getStatusCode());
        $this->assertSame(1, $this->countRows('rpiDataTest'));
    }

    public function testInvalidLegacyHmacIsRejected(): void
    {
        $_ENV['API_SIG_SECRET'] = self::SIG_SECRET;
        $payload = $this->validPayload();
        $payload['timestamp'] = (string) time();
        $payload['signature'] = str_repeat('0', 64);

        $this->assertSame(401, $this->handle($this->post($payload))->getStatusCode());
        $this->assertSame(0, $this->countRows('rpiDataTest'));
    }

    public function testIncompleteLegacyHmacIsRejected(): void
    {
        $_ENV['API_SIG_SECRET'] = self::SIG_SECRET;
        $payload = $this->validPayload();
        $payload['timestamp'] = (string) time();

        $this->assertSame(401, $this->handle($this->post($payload))->getStatusCode());
    }

    public function testValidXSigHeadersAuthenticateEvenWithWrongApiKey(): void
    {
        $_ENV['API_SIG_SECRET'] = self::SIG_SECRET;
        $payload = $this->validPayload();
        $payload['api_key'] = 'wrong';
        $rawBody = http_build_query($payload);
        $ts = time();
        $nonce = $ts . '-42';
        $signature = SignatureValidator::createSignatureForBody($ts, $nonce, $rawBody, self::SIG_SECRET);

        $request = $this->post($payload)
            ->withAttribute(RawPostBodyMiddleware::ATTRIBUTE, $rawBody)
            ->withHeader('X-Sig-Timestamp', (string) $ts)
            ->withHeader('X-Sig-Nonce', $nonce)
            ->withHeader('X-Sig-Hmac', $signature);

        $this->assertSame(200, $this->handle($request)->getStatusCode());
        $this->assertSame(1, $this->countRows('rpiDataTest'));
    }

    public function testInvalidXSigHeadersFallBackToApiKeyAndRejectWrongKey(): void
    {
        $_ENV['API_SIG_SECRET'] = self::SIG_SECRET;
        $payload = $this->validPayload();
        $payload['api_key'] = 'wrong';
        $rawBody = http_build_query($payload);

        $request = $this->post($payload)
            ->withAttribute(RawPostBodyMiddleware::ATTRIBUTE, $rawBody)
            ->withHeader('X-Sig-Timestamp', (string) time())
            ->withHeader('X-Sig-Nonce', 'n-1')
            ->withHeader('X-Sig-Hmac', str_repeat('a', 64));

        // Repli non strict (comme MSP1/N3PP) : signature X-Sig invalide → api_key, ici fausse → 401.
        $this->assertSame(401, $this->handle($request)->getStatusCode());
        $this->assertSame(0, $this->countRows('rpiDataTest'));
    }

    public function testInvalidXSigHeadersFallBackToValidApiKey(): void
    {
        $_ENV['API_SIG_SECRET'] = self::SIG_SECRET;
        $payload = $this->validPayload();
        $rawBody = http_build_query($payload);

        $request = $this->post($payload)
            ->withAttribute(RawPostBodyMiddleware::ATTRIBUTE, $rawBody)
            ->withHeader('X-Sig-Timestamp', (string) time())
            ->withHeader('X-Sig-Nonce', 'n-1')
            ->withHeader('X-Sig-Hmac', str_repeat('a', 64));

        $this->assertSame(200, $this->handle($request)->getStatusCode());
        $this->assertSame(1, $this->countRows('rpiDataTest'));
    }

    public function testInvalidXSigHeadersRejectedInStrictMode(): void
    {
        $_ENV['API_SIG_SECRET'] = self::SIG_SECRET;
        $_ENV['HMAC_STRICT_MODE'] = 'true';
        $payload = $this->validPayload();
        $rawBody = http_build_query($payload);

        $request = $this->post($payload)
            ->withAttribute(RawPostBodyMiddleware::ATTRIBUTE, $rawBody)
            ->withHeader('X-Sig-Timestamp', (string) time())
            ->withHeader('X-Sig-Nonce', 'n-1')
            ->withHeader('X-Sig-Hmac', str_repeat('a', 64));

        $this->assertSame(401, $this->handle($request)->getStatusCode());
        $this->assertSame(0, $this->countRows('rpiDataTest'));
    }

    public function testSignatureSentWithoutServerSecretReturns500(): void
    {
        $payload = $this->validPayload();
        $payload['timestamp'] = (string) time();
        $payload['signature'] = str_repeat('a', 64);

        $this->assertSame(500, $this->handle($this->post($payload))->getStatusCode());
    }

    public function testMissingSensorIsRejected(): void
    {
        $payload = $this->validPayload();
        unset($payload['sensor']);

        $response = $this->handle($this->post($payload));

        $this->assertSame(400, $response->getStatusCode());
        $this->assertSame(0, $this->countRows('rpiDataTest'));
    }

    public function testMissingVersionIsRejected(): void
    {
        $payload = $this->validPayload();
        $payload['version'] = '   ';

        $this->assertSame(400, $this->handle($this->post($payload))->getStatusCode());
        $this->assertSame(0, $this->countRows('rpiDataTest'));
    }

    public function testEmptyBodyIsRejected(): void
    {
        $this->assertSame(400, $this->handle($this->post([]))->getStatusCode());
    }

    public function testGetIsRejected(): void
    {
        $request = (new ServerRequestFactory())->createServerRequest('GET', '/rpi-test/post-data');

        $this->assertSame(405, $this->handle($request)->getStatusCode());
    }

    public function testNonNumericAndAbsentFieldsAreStoredAsNull(): void
    {
        $payload = [
            'api_key' => self::API_KEY,
            'sensor' => str_repeat('s', 40),
            'version' => '1.0.0',
            'TempAir' => 'nan-ish',
            'Humidite' => '',
            'Pression' => 'abc',
            'I2cErreurs' => 'x7',
            'TempCpu' => '51.2',
        ];

        $this->assertSame(200, $this->handle($this->post($payload))->getStatusCode());

        $row = $this->lastRow('rpiDataTest');
        $this->assertSame(30, strlen((string) $row['sensor']), 'sensor tronqué à 30 caractères (VARCHAR(30))');
        $this->assertNull($row['TempAir']);
        $this->assertNull($row['Humidite']);
        $this->assertNull($row['Pression']);
        $this->assertNull($row['I2cErreurs']);
        $this->assertNull($row['Rssi'], 'champ absent (Raspberry en Ethernet) → NULL');
        $this->assertNull($row['Uptime'], 'champ absent → NULL');
        $this->assertEqualsWithDelta(51.2, (float) $row['TempCpu'], 1e-9);
    }

    // ── Multi-appareils (6.67.0) ─────────────────────────────────────────────────────────────

    public function testClient100WithoutDeviceStoresNullDeviceAndReceptionTimes(): void
    {
        $before = time();
        $this->assertSame(200, $this->handle($this->post($this->validPayload()))->getStatusCode());

        $row = $this->lastRow('rpiDataTest');
        $this->assertNull($row['device'], 'client 1.0.0 : appareil principal (NULL)');
        $this->assertNotNull($row['received_at']);
        $this->assertSame($row['received_at'], $row['reading_time'], 'sans measured_at, mesure = réception');
        $this->assertGreaterThanOrEqual($before, (int) strtotime((string) $row['received_at']));
    }

    public function testDeviceIsStored(): void
    {
        $payload = $this->validPayload() + ['device' => 'raspN3-f873'];

        $this->assertSame(200, $this->handle($this->post($payload))->getStatusCode());
        $this->assertSame('raspN3-f873', $this->lastRow('rpiDataTest')['device']);
    }

    public function testEmptyDeviceIsTreatedAsAbsent(): void
    {
        $payload = $this->validPayload() + ['device' => '  '];

        $this->assertSame(200, $this->handle($this->post($payload))->getStatusCode());
        $this->assertNull($this->lastRow('rpiDataTest')['device']);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidDeviceProvider(): iterable
    {
        yield 'trop long (31)' => [str_repeat('a', 31)];
        yield 'souligné' => ['rasp_n3'];
        yield 'espace interne' => ['rasp n3'];
        yield 'accent' => ['raspé'];
        yield 'injection' => ["x' OR '1'='1"];
        yield 'clé réservée' => ['_principal'];
    }

    /**
     * @dataProvider invalidDeviceProvider
     */
    public function testInvalidDeviceIsRejectedWithoutInsert(string $device): void
    {
        $payload = $this->validPayload() + ['device' => $device];

        $response = $this->handle($this->post($payload));

        $this->assertSame(400, $response->getStatusCode());
        $this->assertSame('device invalide', (string) $response->getBody());
        $this->assertSame(0, $this->countRows('rpiDataTest'));
    }

    public function testDeviceOfThirtyCharactersIsAccepted(): void
    {
        $payload = $this->validPayload() + ['device' => str_repeat('A', 29) . '9'];

        $this->assertSame(200, $this->handle($this->post($payload))->getStatusCode());
        $this->assertSame(30, strlen((string) $this->lastRow('rpiDataTest')['device']));
    }

    public function testMeasuredAtInsideWindowBecomesReadingTime(): void
    {
        $measuredAt = time() - 3600;
        $payload = $this->validPayload() + ['device' => 'raspN3-f873', 'measured_at' => (string) $measuredAt];

        $this->assertSame(200, $this->handle($this->post($payload))->getStatusCode());

        $row = $this->lastRow('rpiDataTest');
        $this->assertSame(date('Y-m-d H:i:s', $measuredAt), $row['reading_time'], 'heure de mesure, fuseau APP_TIMEZONE');
        $this->assertGreaterThanOrEqual(time() - 5, (int) strtotime((string) $row['received_at']), 'réception = maintenant');
    }

    public function testMeasuredAtSlightlyInTheFutureIsAccepted(): void
    {
        $measuredAt = time() + 200;
        $payload = $this->validPayload() + ['measured_at' => (string) $measuredAt];

        $this->assertSame(200, $this->handle($this->post($payload))->getStatusCode());
        $this->assertSame(date('Y-m-d H:i:s', $measuredAt), $this->lastRow('rpiDataTest')['reading_time']);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function rejectedMeasuredAtProvider(): iterable
    {
        yield 'plus de 24 h' => [(string) (time() - 86400 - 120)];
        yield 'plus de 5 min dans le futur' => [(string) (time() + 600)];
        yield 'illisible' => ['hier'];
        yield 'décimal' => ['1765000000.5'];
        yield 'négatif' => ['-5'];
    }

    /**
     * @dataProvider rejectedMeasuredAtProvider
     */
    public function testMeasuredAtOutsideWindowIsIgnoredAndLogged(string $measuredAt): void
    {
        $logger = $this->createMock(LogService::class);
        $logger->expects($this->atLeastOnce())
            ->method('warning')
            ->with($this->stringContains('measured_at'));
        $payload = $this->validPayload() + ['measured_at' => $measuredAt];

        $response = $this->controller(null, $logger)->handle($this->post($payload), (new ResponseFactory())->createResponse());

        $this->assertSame(200, $response->getStatusCode(), 'la mesure est enregistrée quand même');
        $row = $this->lastRow('rpiDataTest');
        $this->assertSame($row['received_at'], $row['reading_time'], 'heure de réception retenue');
    }

    public function testMeasuredAtIsCoveredByXSigBodySigning(): void
    {
        $_ENV['API_SIG_SECRET'] = self::SIG_SECRET;
        $measuredAt = time() - 600;
        $body = 'api_key=wrong&sensor=rpi&version=1.1.0&device=raspN3-f873&measured_at=' . $measuredAt;
        $ts = (string) time();
        $nonce = 'n0nce-rpi';
        $hmac = hash_hmac('sha256', $ts . "\n" . $nonce . "\n" . $body, self::SIG_SECRET);
        parse_str($body, $parsed);
        $request = (new ServerRequestFactory())
            ->createServerRequest('POST', '/rpi-test/post-data')
            ->withHeader('Content-Type', 'application/x-www-form-urlencoded')
            ->withHeader('X-Sig-Timestamp', $ts)
            ->withHeader('X-Sig-Nonce', $nonce)
            ->withHeader('X-Sig-Hmac', $hmac)
            ->withAttribute(RawPostBodyMiddleware::ATTRIBUTE, $body)
            ->withParsedBody($parsed);

        $this->assertSame(200, $this->handle($request)->getStatusCode());
        $row = $this->lastRow('rpiDataTest');
        $this->assertSame('raspN3-f873', $row['device']);
        $this->assertSame(date('Y-m-d H:i:s', $measuredAt), $row['reading_time']);

        // Corps altéré (measured_at modifié après signature) : la signature ne vaut plus,
        // repli sur api_key (fausse) → 401.
        $tampered = str_replace((string) $measuredAt, (string) ($measuredAt - 3000), $body);
        parse_str($tampered, $parsedTampered);
        $this->assertSame(401, $this->handle($request
            ->withAttribute(RawPostBodyMiddleware::ATTRIBUTE, $tampered)
            ->withParsedBody($parsedTampered))->getStatusCode());
    }

    public function testWithoutMigrationColumnsTheMeasureIsStillStored(): void
    {
        $legacy = new PDO('sqlite::memory:');
        $legacy->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        RpiSqliteSchema::create($legacy, false);
        $logger = $this->createMock(LogService::class);
        $logger->expects($this->once())->method('warning')->with($this->stringContains('migration en attente'));
        $payload = $this->validPayload() + ['device' => 'raspN3-f873'];

        $response = $this->controller($legacy, $logger)->handle($this->post($payload), (new ResponseFactory())->createResponse());

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame(1, (int) $legacy->query('SELECT COUNT(*) FROM rpiDataTest')->fetchColumn());

        // Client 1.0.0 sur base non migrée : strictement l'ancien comportement.
        $this->assertSame(200, $this->controller($legacy)->handle($this->post($this->validPayload()), (new ResponseFactory())->createResponse())->getStatusCode());
        $this->assertSame(2, (int) $legacy->query('SELECT COUNT(*) FROM rpiDataTest')->fetchColumn());
    }
}
