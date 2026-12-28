<?php

declare(strict_types=1);

namespace Tests\Support;

use PDO;
use PDOStatement;

/**
 * SQLite en mémoire qui accepte les écritures MySQL des dépôts `iotDevices` / `navPages` (upsert
 * `ON DUPLICATE KEY UPDATE`, `CREATE TABLE … ENGINE=InnoDB`), pour tester les vraies requêtes.
 * Un CREATE TABLE pendant une transaction échoue : en MySQL il la validerait en silence.
 */
final class MysqlFlavouredSqlitePdo extends PDO
{
    /** Mêmes tables et mêmes comptes que {@see McpSqliteFixture::pdo()}. */
    public static function create(): self
    {
        $pdo = new self('sqlite::memory:', null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $base = McpSqliteFixture::pdo();
        foreach ($base->query("SELECT sql FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%'")->fetchAll(PDO::FETCH_COLUMN) as $sql) {
            $pdo->exec((string) $sql);
        }
        foreach ($base->query('SELECT id, username, email, display_name, password_hash, role, is_active FROM n3_users')->fetchAll(PDO::FETCH_NUM) as $user) {
            $pdo->prepare('INSERT INTO n3_users (id, username, email, display_name, password_hash, role, is_active) VALUES (?, ?, ?, ?, ?, ?, ?)')->execute($user);
        }

        return $pdo;
    }

    public function exec(string $statement): int|false
    {
        if (str_starts_with($statement, 'CREATE TABLE')) {
            if ($this->inTransaction()) {
                throw new \LogicException('CREATE TABLE dans une transaction (validation implicite en MySQL).');
            }
            $statement = (string) preg_replace(
                ['/\) ENGINE=.*$/s', '/ ON UPDATE CURRENT_TIMESTAMP/', '/,\s*KEY `\w+` \([^)]*\)/'],
                [')', '', ''],
                $statement
            );
        }

        return parent::exec($statement);
    }

    /**
     * @param array<int, mixed> $options
     */
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        $parts = explode(' ON DUPLICATE KEY UPDATE ', $query, 2);
        if (count($parts) === 2) {
            $query = $parts[0] . ' ON CONFLICT DO UPDATE SET ' . preg_replace('/VALUES\((\w+)\)/', 'excluded.$1', $parts[1]);
        }

        return parent::prepare($query, $options);
    }
}
