<?php

declare(strict_types=1);

namespace Tests\Mcp\SiteAdmin;

use PDO;
use PDOStatement;

/**
 * Relaie vers la base SQLite du fixture en traduisant l'upsert MariaDB (`INSERT … ON DUPLICATE KEY
 * UPDATE`) en `INSERT OR REPLACE`, pour exercer les vrais dépôts sans les doubler.
 */
final class UpsertSqlitePdo extends PDO
{
    public function __construct(private PDO $inner)
    {
        parent::__construct('sqlite::memory:');
    }

    /** @param array<mixed> $options */
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        $translated = (string) preg_replace('/^INSERT INTO (.*) ON DUPLICATE KEY UPDATE .*$/s', 'INSERT OR REPLACE INTO $1', $query);

        return $this->inner->prepare($translated, $options);
    }

    public function exec(string $statement): int|false
    {
        return $this->inner->exec($statement);
    }

    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
    {
        return $this->inner->query($query);
    }

    public function beginTransaction(): bool
    {
        return $this->inner->beginTransaction();
    }

    public function commit(): bool
    {
        return $this->inner->commit();
    }

    public function rollBack(): bool
    {
        return $this->inner->rollBack();
    }

    public function inTransaction(): bool
    {
        return $this->inner->inTransaction();
    }

    public function lastInsertId(?string $name = null): string|false
    {
        return $this->inner->lastInsertId($name);
    }
}
