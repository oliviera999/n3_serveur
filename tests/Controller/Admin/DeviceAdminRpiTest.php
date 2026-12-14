<?php

declare(strict_types=1);

namespace Tests\Controller\Admin;

use App\Controller\Admin\DeviceAdminController;
use App\Repository\BoardRepository;
use App\Repository\IotDeviceRepository;
use App\Repository\NavPageRepository;
use App\Security\AuthService;
use App\Service\LogService;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Slim\Psr7\Factory\ResponseFactory;
use Slim\Psr7\Factory\ServerRequestFactory;

/**
 * Déclaration d'un Raspberry depuis la supervision (multi-appareils, 6.67.0) : Board = valeur
 * `device` du Pi (format validé), page / carte Live propres à l'appareil (`?device=`).
 */
final class DeviceAdminRpiTest extends TestCase
{
    /** @var list<array<string, mixed>> */
    private array $upserts = [];

    /** @var list<string> */
    private array $navKeys = [];

    private function controller(): DeviceAdminController
    {
        $devices = $this->createMock(IotDeviceRepository::class);
        $devices->method('findByDeviceId')->willReturnCallback(
            fn (string $id): ?array => $this->upserts === [] ? null : ['device_id' => $id] + $this->upserts[0]
        );
        $devices->method('upsert')->willReturnCallback(function (array $data): void {
            $this->upserts[] = $data;
        });
        $auth = $this->createMock(AuthService::class);
        $auth->method('isAdmin')->willReturn(true);
        $auth->method('getCurrentUser')->willReturn('admin');

        $nav = $this->createMock(NavPageRepository::class);
        $nav->method('setActive')->willReturnCallback(function (string $key): void {
            $this->navKeys[] = $key;
        });

        return new DeviceAdminController(
            $devices,
            $nav,
            $this->createMock(BoardRepository::class),
            $auth,
            $this->createMock(LogService::class),
        );
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function create(array $payload): ResponseInterface
    {
        $request = (new ServerRequestFactory())->createServerRequest('POST', '/admin/api/devices')
            ->withHeader('Content-Type', 'application/json');
        $request->getBody()->write((string) json_encode($payload));
        $request->getBody()->rewind();

        return $this->controller()->create($request, (new ResponseFactory())->createResponse());
    }

    public function testRaspberryDeclarationUsesPerDeviceUrls(): void
    {
        $response = $this->create([
            'family' => 'rpi', 'device_id' => 'n3-rpi-raspn3-f873', 'label' => 'Salle n³',
            'board' => 'raspN3-f873', 'env' => 'rpi_test', 'notes' => 'Labo', 'show_in_nav' => false,
        ]);

        self::assertSame(201, $response->getStatusCode(), (string) $response->getBody());
        self::assertCount(1, $this->upserts);
        self::assertSame('raspN3-f873', $this->upserts[0]['board']);
        self::assertSame('Labo', $this->upserts[0]['notes']);
        self::assertSame('/rpi-test?device=raspN3-f873', $this->upserts[0]['page_url']);
        self::assertSame('/rpi-test/api/realtime/system/health?device=raspN3-f873', $this->upserts[0]['live_health_url']);
        self::assertSame('rpi-test-raspn3-f873', $this->upserts[0]['page_key']);
    }

    public function testRaspberryWithInvalidBoardIsRefused(): void
    {
        $response = $this->create(['family' => 'rpi', 'device_id' => 'n3-rpi-x', 'label' => 'X', 'board' => 'rasp_01']);

        self::assertSame(400, $response->getStatusCode());
        self::assertSame([], $this->upserts);
    }

    public function testPrincipalRaspberryHasNoDeviceParameter(): void
    {
        $response = $this->create(['family' => 'rpi', 'device_id' => 'n3-rpi-principal', 'label' => 'Raspberry principal', 'show_in_nav' => false]);

        self::assertSame(201, $response->getStatusCode(), (string) $response->getBody());
        self::assertNull($this->upserts[0]['board']);
        self::assertSame('/rpi', $this->upserts[0]['page_url']);
        self::assertSame('/rpi/api/realtime/system/health', $this->upserts[0]['live_health_url']);
    }

    public function testRaspberryDeclarationAddsNoPerDeviceMenuEntry(): void
    {
        $response = $this->create(['family' => 'rpi', 'device_id' => 'n3-rpi-raspn3-a1b2', 'label' => 'Raspberry CDI', 'board' => 'raspN3-a1b2', 'env' => 'prod', 'show_in_nav' => true]);

        self::assertSame(201, $response->getStatusCode(), (string) $response->getBody());
        self::assertSame([], $this->navKeys, 'une seule entrée « Raspberry » (page avec sélecteur), pas une par Pi');
    }
}
