<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Mcp\Journal\JournalService;
use App\Mcp\Journal\SiteJournal;
use App\Mcp\McpConfig;
use App\Mcp\McpContext;
use App\Mcp\ToolException;
use App\Mcp\ToolResult;

/**
 * `iot_journal_write` — ajoute une entrée au journal des interventions, ou en retire une.
 *
 * Mêmes droits que `iot_remember` (scope `iot.read`, sans drapeau) : l'outil n'écrit que dans
 * `site_journal`, jamais dans les mesures ni les réglages. Hors transaction lecture seule.
 */
final class JournalWriteTool extends AbstractTool
{
    private const ADD_FIELDS = ['family', 'kind', 'text'];

    public function __construct(McpConfig $config, private JournalService $journal)
    {
        parent::__construct($config);
    }

    public function name(): string
    {
        return 'iot_journal_write';
    }

    public function title(): string
    {
        return 'Écrire au journal des interventions';
    }

    public function description(): string
    {
        return 'Consigne au journal une intervention DÉJÀ faite ou un fait constaté : nettoyage, pièce changée, réglage, panne, '
            . 'observation. N\'agit sur aucun appareil. action « add » : family, kind et text requis, occurred_at facultatif '
            . '(défaut : maintenant ; passé jusqu\'à ' . JournalService::MAX_AGE_YEARS . ' ans, jamais dans le futur). action « remove » : '
            . 'retire l\'entrée « id » (donné par iot_journal) ; elle est masquée, pas effacée ; réservé à son auteur ou à un '
            . 'administrateur. Pour corriger une entrée : la retirer puis en ajouter une. Le journal est lisible par tous les '
            . 'comptes : aucun mot de passe, clé ou adresse e-mail (refusés), aucun nom d\'élève.';
    }

    public function inputSchema(): array
    {
        return $this->objectSchema([
            'action' => ['type' => 'string', 'enum' => ['add', 'remove'], 'description' => 'add = ajouter ; remove = retirer.'],
            'family' => [
                'type' => 'string', 'enum' => SiteJournal::FAMILIES,
                'description' => 'Installation concernée : un module, sa caméra (cam-…), ou « site » (serveur, réseau, réglages généraux).',
            ],
            'kind' => ['type' => 'string', 'enum' => SiteJournal::KINDS, 'description' => 'Type d\'intervention.'],
            'text' => [
                'type' => 'string', 'minLength' => 1, 'maxLength' => SiteJournal::MAX_TEXT,
                'description' => 'Ce qui a été fait ou constaté, en une ou deux phrases.',
            ],
            'occurred_at' => [
                'type' => 'string', 'maxLength' => 40,
                'description' => 'Moment de l\'intervention, heure du serveur : 2026-11-01T08:00, ou relatif (-2h, -3d). Défaut : maintenant.',
            ],
            'id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'remove : identifiant de l\'entrée (iot_journal).'],
        ], ['action']);
    }

    public function isReadOnly(): bool
    {
        return false;
    }

    public function annotations(): array
    {
        return [
            'title' => $this->title(),
            'readOnlyHint' => false,
            'destructiveHint' => false,
            'idempotentHint' => false,
            'openWorldHint' => false,
        ];
    }

    public function call(array $arguments, McpContext $context): ToolResult
    {
        if ($arguments['action'] === 'remove') {
            self::assertFields($arguments, 'remove', ['id'], []);

            return ToolResult::json($this->journal->remove($context, (int) $arguments['id']));
        }
        self::assertFields($arguments, 'add', self::ADD_FIELDS, ['occurred_at']);

        return ToolResult::json($this->journal->add(
            $context,
            (string) $arguments['family'],
            (string) $arguments['kind'],
            (string) $arguments['text'],
            isset($arguments['occurred_at']) ? (string) $arguments['occurred_at'] : null
        ));
    }

    /**
     * @param array<string, mixed> $arguments
     * @param list<string>         $required
     * @param list<string>         $optional
     */
    private static function assertFields(array $arguments, string $action, array $required, array $optional): void
    {
        $given = array_diff(array_keys($arguments), ['action']);
        $missing = array_diff($required, $given);
        if ($missing !== []) {
            throw new ToolException('Action « ' . $action . ' » : il manque ' . implode(', ', $missing) . '.', 'invalid_arguments');
        }
        $extra = array_diff($given, $required, $optional);
        if ($extra !== []) {
            throw new ToolException('Action « ' . $action . ' » : ' . implode(', ', $extra) . ' ne s\'utilise pas ici.', 'invalid_arguments');
        }
    }
}
