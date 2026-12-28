<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Mcp\Journal\SiteJournal;
use App\Mcp\McpConfig;
use App\Mcp\McpContext;
use App\Mcp\ToolResult;
use App\Service\ControlAuditLogger;
use Slim\Psr7\Factory\ServerRequestFactory;

/**
 * Base des outils d'administration qui ÉCRIVENT hors pilotage des modules (caméras, site) :
 * compte admin, scope `iot.control`, drapeau `.env` propre à l'outil, `reason` + `dry_run`, audit.
 *
 * Ordre à respecter dans `call()` : {@see AdminGuard::assertAdmin()}, validation COMPLÈTE des
 * arguments, `dry_run` ({@see preview()}), code éventuel (ConfirmationGate), écriture, {@see applied()}.
 *
 * `isAvailableFor()` est redéfinie exprès : celle d'AbstractTool exige MCP_CONTROL_ENABLED, réservé
 * au pilotage des modules (pompes, chauffage, nourrissage).
 */
abstract class AdminWriteTool extends AbstractTool
{
    public function __construct(
        McpConfig $config,
        protected ControlAuditLogger $audit,
        protected SiteJournal $journal,
    ) {
        parent::__construct($config);
    }

    /** Drapeau `.env` propre à l'outil. */
    abstract protected function isFlagEnabled(): bool;

    public function isReadOnly(): bool
    {
        return false;
    }

    public function requiredScope(): string
    {
        return McpConfig::SCOPE_CONTROL;
    }

    public function isAvailableFor(McpContext $context): bool
    {
        return $this->isFlagEnabled() && $context->isAdmin();
    }

    public function annotations(): array
    {
        return [
            'title' => $this->title(),
            'readOnlyHint' => false,
            'destructiveHint' => false,
            'idempotentHint' => true,
            'openWorldHint' => false,
        ];
    }

    /**
     * Arguments communs `reason` (requis) et `dry_run`, plus le couple de confirmation si besoin.
     *
     * @return array<string, array<string, mixed>>
     */
    protected function writeProperties(bool $withConfirmation = false): array
    {
        $properties = [
            'reason' => ['type' => 'string', 'minLength' => 5, 'maxLength' => 200, 'description' => 'Motif du changement (journalisé).'],
            'dry_run' => ['type' => 'boolean', 'default' => false, 'description' => 'true = n\'écrit rien, montre avant / après.'],
        ];
        if ($withConfirmation) {
            $properties['confirmation_id'] = ['type' => 'string', 'pattern' => '^[a-f0-9]{32}$'];
            $properties['confirmation_code'] = ['type' => 'string', 'pattern' => '^[0-9]{6}$'];
        }

        return $properties;
    }

    /**
     * @param array<string, mixed> $before
     * @param array<string, mixed> $after
     * @param array<string, mixed> $extra
     */
    protected function preview(array $before, array $after, string $effective, array $extra = []): ToolResult
    {
        return ToolResult::json(['dry_run' => true, 'applied' => false, 'before' => $before, 'after' => $after, 'effective' => $effective] + $extra);
    }

    /**
     * Changement effectué : audit `[control-audit]`, ligne au journal des interventions, réponse.
     *
     * @param array<string, mixed> $before
     * @param array<string, mixed> $after
     * @param array<string, mixed> $extra
     */
    protected function applied(
        McpContext $context,
        string $domain,
        string $action,
        string $family,
        array $before,
        array $after,
        string $effective,
        string $reason,
        array $extra = [],
    ): ToolResult {
        $this->auditAction($context, $domain, $action, ['before' => $before, 'after' => $after, 'motif' => $reason], true);
        $changes = [];
        foreach ($after as $key => $value) {
            if (!array_key_exists($key, $before) || $before[$key] !== $value) {
                $changes[] = $key . ' : ' . self::short($before[$key] ?? null) . ' → ' . self::short($value);
            }
        }
        $journaled = $this->journal->recordSetting(
            $context,
            $family,
            $domain . ' ' . $action . ($changes === [] ? '' : ' — ' . implode(' ; ', $changes)) . ' (' . $reason . ')'
        );

        return ToolResult::json([
            'dry_run' => false,
            'applied' => true,
            'before' => $before,
            'after' => $after,
            'effective' => $effective,
            'journaled' => $journaled,
        ] + $extra);
    }

    /**
     * @param array<string, mixed> $target
     */
    protected function auditAction(McpContext $context, string $domain, string $action, array $target, bool $success, ?string $error = null): void
    {
        $request = $context->request ?? (new ServerRequestFactory())->createServerRequest('POST', '/mcp');
        $this->audit->logAction($request, 'mcp:' . $domain, $action, $target, $success, $error, 'mcp:' . $context->username);
    }

    private static function short(mixed $value): string
    {
        return match (true) {
            $value === null => '(défaut)',
            is_bool($value) => $value ? 'oui' : 'non',
            is_scalar($value) => mb_substr((string) $value, 0, 60),
            default => mb_substr((string) json_encode($value, JSON_UNESCAPED_UNICODE), 0, 60),
        };
    }
}
