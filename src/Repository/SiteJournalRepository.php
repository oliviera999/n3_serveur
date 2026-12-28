<?php

declare(strict_types=1);

namespace App\Repository;

/**
 * Journal des interventions du site (table `site_journal`, migrations/2026_12_site_journal.sql).
 *
 * Dates produites côté PHP (`Y-m-d H:i:s`, fuseau applicatif) pour rester portables (MariaDB en
 * production, SQLite en tests). Une entrée retirée est masquée (`deleted_at`), jamais effacée.
 */
class SiteJournalRepository extends AbstractRepository
{
    private const COLUMNS = 'id, occurred_at, family, kind, text, author, author_id, created_at';

    public function insert(string $occurredAt, string $family, string $kind, string $text, string $author, ?int $authorId): int
    {
        $this->execute(
            'INSERT INTO site_journal (occurred_at, family, kind, text, author, author_id, created_at)'
            . ' VALUES (:occurred, :family, :kind, :text, :author, :author_id, :created)',
            [
                ':occurred' => $occurredAt,
                ':family' => $family,
                ':kind' => $kind,
                ':text' => $text,
                ':author' => $author,
                ':author_id' => $authorId,
                ':created' => date('Y-m-d H:i:s'),
            ]
        );

        return (int) $this->lastInsertId();
    }

    /**
     * Entrées visibles de la période, la plus récente d'abord.
     *
     * @param list<string> $families vide = toutes
     * @return list<array<string, mixed>>
     */
    public function between(string $from, string $to, array $families = [], ?string $kind = null, int $limit = 100): array
    {
        $where = ['deleted_at IS NULL', 'occurred_at >= :from', 'occurred_at <= :to'];
        $params = [':from' => $from, ':to' => $to];
        if ($families !== []) {
            $names = [];
            foreach (array_values($families) as $i => $family) {
                $names[] = ':f' . $i;
                $params[':f' . $i] = $family;
            }
            $where[] = 'family IN (' . implode(', ', $names) . ')';
        }
        if ($kind !== null) {
            $where[] = 'kind = :kind';
            $params[':kind'] = $kind;
        }

        return $this->fetchAll(
            'SELECT ' . self::COLUMNS . ' FROM site_journal WHERE ' . implode(' AND ', $where)
            . ' ORDER BY occurred_at DESC, id DESC LIMIT ' . max(1, min(500, $limit)),
            $params
        );
    }

    /**
     * @return array<string, mixed>|null entrée visible, ou null
     */
    public function find(int $id): ?array
    {
        return $this->fetchOne('SELECT ' . self::COLUMNS . ' FROM site_journal WHERE id = :id AND deleted_at IS NULL', [':id' => $id]);
    }

    /**
     * Entrées saisies par un compte depuis cette date, masquées comprises.
     */
    public function countCreatedSince(int $authorId, string $since): int
    {
        return (int) $this->fetchScalar(
            'SELECT COUNT(*) FROM site_journal WHERE author_id = :author AND created_at >= :since',
            [':author' => $authorId, ':since' => $since]
        );
    }

    public function hide(int $id): bool
    {
        return $this->executeWithRowCount(
            'UPDATE site_journal SET deleted_at = :now WHERE id = :id AND deleted_at IS NULL',
            [':now' => date('Y-m-d H:i:s'), ':id' => $id]
        ) === 1;
    }
}
