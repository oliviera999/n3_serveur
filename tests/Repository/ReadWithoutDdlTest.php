<?php

declare(strict_types=1);

namespace Tests\Repository;

use App\Repository\IotDeviceRepository;
use App\Repository\NavPageRepository;
use App\Repository\ServerSettingsRepository;
use PDO;
use PDOException;
use PHPUnit\Framework\TestCase;

/**
 * Une lecture en transaction READ ONLY (connecteur MCP) ne doit émettre aucun DDL : MariaDB répond
 * 1792 et l'outil échoue. SQLite l'accepterait, d'où l'espion sur les ordres envoyés.
 */
final class ReadWithoutDdlTest extends TestCase
{
    /**
     * @return PDO&object{statements: list<string>}
     */
    private function spy(): PDO
    {
        return new class () extends PDO {
            /** @var list<string> */
            public array $statements = [];

            public function __construct()
            {
                parent::__construct('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
            }

            public function exec(string $statement): int|false
            {
                $this->statements[] = $statement;

                return parent::exec($statement);
            }
        };
    }

    public function testReadingSettingsNeverCreatesTheTable(): void
    {
        $pdo = $this->spy();
        $repo = new ServerSettingsRepository($pdo);

        self::assertFalse($repo->hasKey('op_NOTIF_MODE'));
        self::assertNull($repo->getRaw('op_NOTIF_MODE'));
        self::assertTrue($repo->getBool('hmac_audit_enabled', true));
        self::assertSame([], $pdo->statements);
        self::assertSame(0, (int) $pdo->query("SELECT COUNT(*) FROM sqlite_master WHERE type = 'table'")->fetchColumn());
    }

    public function testWritingSettingsStillCreatesTheTable(): void
    {
        $pdo = $this->spy();
        $repo = new ServerSettingsRepository($pdo);
        $repo->hasKey('x');

        $repo->deleteKey('x');

        self::assertCount(1, $pdo->statements);
        self::assertStringStartsWith('CREATE TABLE IF NOT EXISTS `serverSettings`', $pdo->statements[0]);
    }

    public function testDevicesAndMenuAreNotCreatedInsideATransaction(): void
    {
        $pdo = $this->spy();
        $pdo->beginTransaction();
        foreach ([
            static fn (): array => (new IotDeviceRepository($pdo))->findAll(),
            static fn (): array => (new NavPageRepository($pdo))->findAll(),
        ] as $read) {
            try {
                $read();
                self::fail('Table absente : une erreur est attendue');
            } catch (PDOException $e) {
                self::assertStringContainsString('no such table', $e->getMessage());
            }
        }
        self::assertSame([], $pdo->statements);
    }

    /** Pages du site (hors transaction) : la création à la volée reste tentée. */
    public function testDevicesAreStillCreatedOutsideATransaction(): void
    {
        $pdo = $this->spy();
        try {
            (new IotDeviceRepository($pdo))->findAll();
        } catch (PDOException) {
            // Le DDL MariaDB n'est pas compris par SQLite : seule la tentative compte ici.
        }
        self::assertStringStartsWith('CREATE TABLE IF NOT EXISTS `iotDevices`', $pdo->statements[0] ?? '');
    }
}
