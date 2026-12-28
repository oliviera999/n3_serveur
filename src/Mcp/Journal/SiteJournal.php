<?php

declare(strict_types=1);

namespace App\Mcp\Journal;

use App\Mcp\McpContext;
use App\Mcp\Support\SecretScanner;
use App\Repository\SiteJournalRepository;
use App\Service\LogService;
use App\Util\MissingTable;

/**
 * Journal des interventions, vu du connecteur : vocabulaire, trace automatique d'un réglage
 * ({@see recordSetting()}, qui n'échoue jamais) et lecture d'une période pour les autres outils.
 */
class SiteJournal
{
    /** Modules, caméras (`cam-…`) et `site` (serveur, réseau, réglages généraux). */
    public const FAMILIES = ['ffp3', 'n3pp', 'msp1', 'energie', 'pgl', 'rpi', 'cam-ffp3', 'cam-n3pp', 'cam-msp1', 'site'];

    public const KIND_SETTING = 'reglage';
    public const KINDS = ['entretien', self::KIND_SETTING, 'materiel', 'panne', 'observation'];

    public const MAX_TEXT = 500;

    public function __construct(private SiteJournalRepository $repo, private LogService $logger)
    {
    }

    /**
     * Trace un réglage déjà appliqué. Un échec (table absente, base indisponible) est journalisé et
     * n'annule jamais le réglage.
     */
    public function recordSetting(McpContext $context, string $family, string $text): bool
    {
        try {
            $clean = trim((string) preg_replace('/\s+/u', ' ', SecretScanner::mask($text)));
            $this->repo->insert(
                date('Y-m-d H:i:s'),
                in_array($family, self::FAMILIES, true) ? $family : 'site',
                self::KIND_SETTING,
                mb_substr($clean, 0, self::MAX_TEXT),
                mb_substr($context->username, 0, 64),
                $context->userId
            );

            return true;
        } catch (\Throwable $e) {
            $this->logger->warning('[mcp-journal] réglage appliqué mais non consigné : {msg}', ['msg' => $e->getMessage()]);

            return false;
        }
    }

    /**
     * Interventions de la période pour ces familles ET pour `site`, de la plus ancienne à la plus
     * récente. Table absente (migration en attente) : liste vide.
     *
     * @param list<string> $families
     * @return list<array{at: string, family: string, kind: string, text: string}>
     */
    public function during(int $fromTs, int $toTs, array $families, int $limit = 50): array
    {
        try {
            $rows = $this->repo->between(
                date('Y-m-d H:i:s', $fromTs),
                date('Y-m-d H:i:s', $toTs),
                array_values(array_unique([...$families, 'site'])),
                null,
                $limit
            );
        } catch (\PDOException $e) {
            if (MissingTable::is($e)) {
                return [];
            }
            throw $e;
        }

        return array_reverse(array_map(static fn (array $r): array => [
            'at' => (string) $r['occurred_at'],
            'family' => (string) $r['family'],
            'kind' => (string) $r['kind'],
            'text' => (string) $r['text'],
        ], $rows));
    }
}
