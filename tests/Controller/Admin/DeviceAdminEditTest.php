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
 * Modification et suppression d'une fiche du catalogue depuis la supervision (6.68.0).
 * Raspberry : un Pi renommé (Board) emporte sa page, sa carte Live et son entrée de menu propre ;
 * les entrées partagées `rpi` / `rpi-test` ne sont jamais touchées.
 */
final class DeviceAdminEditTest extends TestCase
{
    /** @var list<array<string, mixed>> */
    private array $upserts = [];

    /** @var list<array{0: string, 1: string, 2: string, 3: bool}> */
    private array $navCalls = [];

    /** @var list<string> */
    private array $deleted = [];

    /** @var list<array{0: string, 1: bool}> */
    private array $adminOnlyCalls = [];

    private bool $adminOnlyColumnMissing = false;

    /** @var list<string|null> */
    private array $deletedBy = [];

    private const RPI = [
        'device_id' => 'n3-rpi-raspn3-f873', 'family' => 'rpi', 'board' => 'raspN3-f873',
        'label' => 'Salle n³', 'env' => 'prod', 'page_key' => 'rpi-raspn3-f873',
        'page_url' => '/rpi?device=raspN3-f873', 'live_module_id' => 'n3-rpi-raspn3-f873',
        'live_health_url' => '/rpi/api/realtime/system/health?device=raspN3-f873',
        'active' => 1, 'sort_order' => 1000, 'notes' => 'Labo',
    ];

    /**
     * @param array<string, mixed>|null $existing
     * @param array<string, bool> $navStates
     */
    private function controller(?array $existing, array $navStates = [], bool $admin = true): DeviceAdminController
    {
        $devices = $this->createMock(IotDeviceRepository::class);
        $devices->method('findByDeviceId')->willReturnCallback(
            fn (string $id): ?array => $existing !== null && $existing['device_id'] === $id ? $existing : null
        );
        $devices->method('upsert')->willReturnCallback(function (array $data): void {
            $this->upserts[] = $data;
        });
        $devices->method('setAdminOnly')->willReturnCallback(function (string $id, bool $adminOnly): bool {
            if ($this->adminOnlyColumnMissing) {
                throw new \App\Repository\MissingColumnException('migration en attente');
            }
            $this->adminOnlyCalls[] = [$id, $adminOnly];

            return true;
        });
        $devices->method('delete')->willReturnCallback(function (string $id, ?string $user = null): bool {
            $this->deleted[] = $id;
            $this->deletedBy[] = $user;

            return true;
        });
        $nav = $this->createMock(NavPageRepository::class);
        $nav->method('getAllStates')->willReturn($navStates);
        $nav->method('setActive')->willReturnCallback(function (string $key, string $label, string $url, bool $active): void {
            $this->navCalls[] = [$key, $label, $url, $active];
        });
        $auth = $this->createMock(AuthService::class);
        $auth->method('isAdmin')->willReturn($admin);
        $auth->method('getCurrentUser')->willReturn('admin');

        return new DeviceAdminController($devices, $nav, $this->createMock(BoardRepository::class), $auth, $this->createMock(LogService::class));
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function request(string $path, array $payload): \Psr\Http\Message\ServerRequestInterface
    {
        $request = (new ServerRequestFactory())->createServerRequest('POST', $path)
            ->withHeader('Content-Type', 'application/json');
        $request->getBody()->write((string) json_encode($payload));
        $request->getBody()->rewind();

        return $request;
    }

    /**
     * @param array<string, mixed> $payload
     * @param array<string, bool> $navStates
     * @param array<string, mixed>|null $existing
     */
    private function update(array $payload, array $navStates = [], ?array $existing = self::RPI, string $id = 'n3-rpi-raspn3-f873'): ResponseInterface
    {
        return $this->controller($existing, $navStates)->update(
            $this->request('/admin/api/devices/' . $id, $payload),
            (new ResponseFactory())->createResponse(),
            ['id' => $id],
        );
    }

    public function testLabelAndNotesAreUpdatedAndOtherFieldsKept(): void
    {
        $response = $this->update(['label' => 'Raspberry labo', 'notes' => 'Paillasse 2']);

        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        self::assertCount(1, $this->upserts);
        self::assertSame('Raspberry labo', $this->upserts[0]['label']);
        self::assertSame('Paillasse 2', $this->upserts[0]['notes']);
        self::assertSame('raspN3-f873', $this->upserts[0]['board']);
        self::assertSame('/rpi?device=raspN3-f873', $this->upserts[0]['page_url']);
        self::assertSame('prod', $this->upserts[0]['env']);
        self::assertSame([], $this->navCalls, 'entrée de menu jamais activée : rien à créer');
    }

    public function testShownMenuEntryFollowsTheNewLabel(): void
    {
        $this->update(['label' => 'Raspberry labo'], ['rpi-raspn3-f873' => true]);

        self::assertSame([['rpi-raspn3-f873', 'Raspberry labo', '/rpi?device=raspN3-f873', true]], $this->navCalls);
    }

    public function testRenamedRaspberryMovesItsPageLiveCardAndMenuEntry(): void
    {
        $response = $this->update(['board' => 'raspN3-a1b2'], ['rpi-raspn3-f873' => true]);

        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        self::assertSame('raspN3-a1b2', $this->upserts[0]['board']);
        self::assertSame('rpi-raspn3-a1b2', $this->upserts[0]['page_key']);
        self::assertSame('/rpi?device=raspN3-a1b2', $this->upserts[0]['page_url']);
        self::assertSame('/rpi/api/realtime/system/health?device=raspN3-a1b2', $this->upserts[0]['live_health_url']);
        self::assertSame([
            ['rpi-raspn3-f873', 'Salle n³', '/rpi?device=raspN3-a1b2', false],
            ['rpi-raspn3-a1b2', 'Salle n³', '/rpi?device=raspN3-a1b2', true],
        ], $this->navCalls);
    }

    public function testDeactivatedRaspberryLeavesTheMenu(): void
    {
        $this->update(['active' => false], ['rpi-raspn3-f873' => true]);

        self::assertFalse($this->upserts[0]['active']);
        self::assertSame([['rpi-raspn3-f873', 'Salle n³', '/rpi?device=raspN3-f873', false]], $this->navCalls);
    }

    public function testSharedRaspberryMenuEntryIsNeverTouched(): void
    {
        $principal = ['device_id' => 'n3-rpi-01', 'board' => null, 'page_key' => 'rpi', 'page_url' => '/rpi',
            'live_health_url' => '/rpi/api/realtime/system/health'] + self::RPI;

        $this->update(['label' => 'Principal', 'active' => false], ['rpi' => true], $principal, 'n3-rpi-01');

        self::assertSame([], $this->navCalls);
    }

    public function testRaspberryMovedToTestEnvironmentGetsTestUrlsAndMenuKey(): void
    {
        $response = $this->update(['env' => 'rpi_test'], ['rpi-raspn3-f873' => true]);

        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        self::assertSame('rpi_test', $this->upserts[0]['env']);
        self::assertSame('rpi-test-raspn3-f873', $this->upserts[0]['page_key']);
        self::assertSame('/rpi-test?device=raspN3-f873', $this->upserts[0]['page_url']);
        self::assertSame('/rpi-test/api/realtime/system/health?device=raspN3-f873', $this->upserts[0]['live_health_url']);
        self::assertSame([
            ['rpi-raspn3-f873', 'Salle n³', '/rpi-test?device=raspN3-f873', false],
            ['rpi-test-raspn3-f873', 'Salle n³', '/rpi-test?device=raspN3-f873', true],
        ], $this->navCalls);
    }

    public function testDeclaredPrincipalCanReceiveItsDeviceValue(): void
    {
        // Cas réel : fiche déclarée Board vide (→ Raspberry principal) à corriger en raspN3-f873.
        $principal = ['board' => null, 'page_key' => 'rpi', 'page_url' => '/rpi',
            'live_health_url' => '/rpi/api/realtime/system/health'] + self::RPI;

        $this->update(['board' => 'raspN3-f873'], ['rpi' => true], $principal);

        self::assertSame('raspN3-f873', $this->upserts[0]['board']);
        self::assertSame('/rpi?device=raspN3-f873', $this->upserts[0]['page_url']);
        self::assertSame('rpi-raspn3-f873', $this->upserts[0]['page_key']);
        self::assertSame([], $this->navCalls, 'entrée partagée « rpi » non touchée, aucune entrée créée');
    }

    public function testUnknownEnvironmentIsRefused(): void
    {
        self::assertSame(400, $this->update(['env' => 'staging'])->getStatusCode());
        self::assertSame([], $this->upserts);
    }

    public function testOtherFamiliesCanChangeEnvironmentWithoutTouchingUrls(): void
    {
        $ffp3 = ['device_id' => 'n3-ffp3-01', 'family' => 'ffp3', 'board' => '1', 'env' => 'prod', 'page_key' => 'aquaponie',
            'page_url' => '/aquaponie', 'live_health_url' => '/api/realtime/system/health'] + self::RPI;

        $this->update(['env' => 'test'], [], $ffp3, 'n3-ffp3-01');

        self::assertSame('test', $this->upserts[0]['env']);
        self::assertSame('/aquaponie', $this->upserts[0]['page_url']);
    }

    public function testInvalidRaspberryBoardIsRefused(): void
    {
        $response = $this->update(['board' => 'rasp 01']);

        self::assertSame(400, $response->getStatusCode());
        self::assertSame([], $this->upserts);
    }

    public function testTooLongLabelOrNotesAreRefused(): void
    {
        self::assertSame(400, $this->update(['label' => str_repeat('a', 129)])->getStatusCode());
        self::assertSame(400, $this->update(['notes' => str_repeat('a', 256)])->getStatusCode());
        self::assertSame([], $this->upserts);
    }

    public function testOtherFamiliesKeepTheirUrlsWhenTheBoardChanges(): void
    {
        $ffp3 = ['device_id' => 'n3-ffp3-01', 'family' => 'ffp3', 'board' => '1', 'page_key' => 'aquaponie',
            'page_url' => '/aquaponie', 'live_health_url' => '/api/realtime/system/health'] + self::RPI;

        $this->update(['board' => '2'], ['aquaponie' => true], $ffp3, 'n3-ffp3-01');

        self::assertSame('2', $this->upserts[0]['board']);
        self::assertSame('aquaponie', $this->upserts[0]['page_key']);
        self::assertSame('/aquaponie', $this->upserts[0]['page_url']);
        self::assertSame([], $this->navCalls);
    }

    public function testUnknownDeviceIs404AndNonAdminIs403(): void
    {
        self::assertSame(404, $this->update(['label' => 'X'], [], self::RPI, 'n3-rpi-inconnu')->getStatusCode());

        $response = $this->controller(self::RPI, [], false)->update(
            $this->request('/admin/api/devices/n3-rpi-raspn3-f873', ['label' => 'X']),
            (new ResponseFactory())->createResponse(),
            ['id' => 'n3-rpi-raspn3-f873'],
        );
        self::assertSame(403, $response->getStatusCode());
        self::assertSame([], $this->upserts);
    }

    public function testDeletingARaspberryRemovesItsOwnMenuEntry(): void
    {
        $response = $this->controller(self::RPI)->delete(
            $this->request('/admin/api/devices/n3-rpi-raspn3-f873/delete', []),
            (new ResponseFactory())->createResponse(),
            ['id' => 'n3-rpi-raspn3-f873'],
        );

        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        self::assertSame(['n3-rpi-raspn3-f873'], $this->deleted);
        self::assertSame(['admin'], $this->deletedBy, 'auteur de la suppression transmis au catalogue');
        self::assertSame([['rpi-raspn3-f873', 'Salle n³', '/rpi?device=raspN3-f873', false]], $this->navCalls);
    }

    public function testDeletingAnotherFamilyLeavesTheMenuAlone(): void
    {
        $ffp3 = ['device_id' => 'n3-ffp3-01', 'family' => 'ffp3', 'page_key' => 'aquaponie'] + self::RPI;

        $this->controller($ffp3)->delete(
            $this->request('/admin/api/devices/n3-ffp3-01/delete', []),
            (new ResponseFactory())->createResponse(),
            ['id' => 'n3-ffp3-01'],
        );

        self::assertSame(['n3-ffp3-01'], $this->deleted);
        self::assertSame([], $this->navCalls);
    }

    // ── Réservé aux admins (6.69.0) ──────────────────────────────────────────────────────────

    private function visibility(array $payload, bool $admin = true, ?array $existing = self::RPI): ResponseInterface
    {
        // Identifiant fictif : aucun appareil réel associé au réglage dans le dépôt public.
        $existing = $existing === null ? null : ['device_id' => 'n3-rpi-raspn3-dddd', 'board' => 'raspN3-dddd'] + $existing;

        return $this->controller($existing, [], $admin)->setVisibility(
            $this->request('/admin/api/devices/n3-rpi-raspn3-dddd/visibility', $payload),
            (new ResponseFactory())->createResponse(),
            ['id' => 'n3-rpi-raspn3-dddd'],
        );
    }

    public function testAdminCanReserveADeviceToAdmins(): void
    {
        $response = $this->visibility(['admin_only' => '1']);

        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        self::assertSame([['n3-rpi-raspn3-dddd', true]], $this->adminOnlyCalls);
        self::assertTrue(json_decode((string) $response->getBody(), true)['admin_only']);

        $this->visibility(['admin_only' => false]);
        self::assertSame(['n3-rpi-raspn3-dddd', false], $this->adminOnlyCalls[1]);
    }

    public function testVisibilityIsRefusedToNonAdminsAndUnknownDevices(): void
    {
        self::assertSame(403, $this->visibility(['admin_only' => '1'], false)->getStatusCode());
        self::assertSame(404, $this->visibility(['admin_only' => '1'], true, null)->getStatusCode());
        self::assertSame(400, $this->visibility([])->getStatusCode(), 'admin_only requis');
        self::assertSame([], $this->adminOnlyCalls);
    }

    public function testVisibilityWithoutMigrationAnswers409(): void
    {
        $this->adminOnlyColumnMissing = true;
        $response = $this->visibility(['admin_only' => '1']);

        self::assertSame(409, $response->getStatusCode());
        self::assertStringContainsString('migration', (string) $response->getBody());
    }
}
