<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Mcp\Confirm\ConfirmationGate;
use App\Mcp\Confirm\ConfirmCategory;
use App\Mcp\Journal\SiteJournal;
use App\Mcp\McpConfig;
use App\Mcp\McpContext;
use App\Mcp\Support\EnvironmentScope;
use App\Mcp\Support\NotificationPolicyReader;
use App\Mcp\ToolException;
use App\Mcp\ToolResult;
use App\Notification\NotificationMode;
use App\Service\ControlAuditLogger;
use App\Service\NotificationPolicySaveService;

/**
 * `iot_notification_policy` — mode et catégories d'alertes d'une famille (caméras comprises), par le
 * même service que les pages de contrôle. Aucune adresse e-mail lue ni écrite.
 *
 * @phpstan-import-type PolicyState from NotificationPolicyReader
 */
final class NotificationPolicyTool extends AdminWriteTool
{
    public function __construct(
        McpConfig $config,
        ControlAuditLogger $audit,
        SiteJournal $journal,
        private NotificationPolicyReader $reader,
        private NotificationPolicySaveService $saver,
        private ConfirmationGate $confirm,
    ) {
        parent::__construct($config, $audit, $journal);
    }

    protected function isFlagEnabled(): bool
    {
        return $this->config->isSiteAdminEnabled();
    }

    public function name(): string
    {
        return 'iot_notification_policy';
    }

    public function title(): string
    {
        return 'Régler les alertes par e-mail d\'une famille';
    }

    public function description(): string
    {
        return 'ADMIN — choisit quels e-mails d\'alerte envoie une famille de l\'installation réelle (aquaponie ffp3, serre n3pp, '
            . 'météo msp1, ou une caméra cam-…). « mode » : none = aucun e-mail, important = urgences et alertes, partial = avec les '
            . 'informations, full = tout. « categories » : liste COMPLÈTE des sujets à garder ; ceux qui n\'y sont pas sont coupés ; '
            . 'sans cet argument, la liste actuelle est conservée. Le mode est aussi transmis à la carte de la famille. '
            . 'Un code envoyé par e-mail n\'est demandé que si le changement réduit les alertes. Commencer par dry_run et montrer '
            . 'avant / après. Ne lit ni ne change aucune adresse. État actuel : iot_site_config (notifications).';
    }

    public function inputSchema(): array
    {
        return $this->objectSchema([
            'family' => ['type' => 'string', 'enum' => array_keys(NotificationPolicyReader::FAMILIES)],
            'mode' => ['type' => 'string', 'enum' => array_map(static fn (NotificationMode $m): string => $m->value, NotificationMode::cases())],
            'categories' => [
                'type' => 'array',
                'items' => ['type' => 'string', 'enum' => NotificationPolicyReader::allCategories()],
                'minItems' => 1,
                'uniqueItems' => true,
                'description' => 'Sujets à garder : ' . implode(' ; ', array_map(
                    static fn (array $meta): string => $meta['value'] . ' = ' . $meta['label'],
                    NotificationPolicySaveService::categoriesMeta()
                )) . '. Pour tout couper : mode none.',
            ],
        ] + $this->writeProperties(true), ['family', 'reason']);
    }

    public function call(array $arguments, McpContext $context): ToolResult
    {
        AdminGuard::assertAdmin($context);
        $name = (string) $arguments['family'];
        $family = NotificationPolicyReader::FAMILIES[$name] ?? throw new ToolException('Famille inconnue : ' . $name . '.', 'invalid_arguments');
        if (!isset($arguments['mode']) && !isset($arguments['categories'])) {
            throw new ToolException('Indiquer « mode », « categories » ou les deux.', 'invalid_arguments');
        }

        $before = $this->reader->state($family);
        $mode = NotificationMode::from((string) ($arguments['mode'] ?? $before['mode']));
        /** @var list<string> $categories */
        $categories = $arguments['categories'] ?? $before['categories_enabled'];
        if ($categories === []) {
            // Une liste vide enregistrée se relit « toutes actives » : l'inverse de ce qui est affiché.
            throw new ToolException('Toutes les catégories sont coupées aujourd\'hui : indiquer « categories », les sujets à garder.', 'invalid_arguments');
        }
        if ($mode === NotificationMode::None) {
            if (isset($arguments['categories'])) {
                throw new ToolException('Avec le mode none, aucun e-mail ne part : « categories » est sans effet, ne pas l\'indiquer.', 'invalid_arguments');
            }
            // Le service enregistre alors une liste vide, relue « toutes actives ».
            $categories = NotificationPolicyReader::allCategories();
        }
        $after = NotificationPolicyReader::build(
            $mode,
            $categories,
            NotificationPolicyReader::ORIGIN_OWN,
            $before['module_mode'] === null ? null : $mode->value
        );
        $reductions = self::reductions($before, $after);

        $info = ['env' => 'prod', 'is_production' => true, 'family' => $name, 'needs_code' => $reductions !== [], 'reductions' => $reductions];
        if ($mode === NotificationMode::None && $before['categories_disabled'] !== []) {
            $info['note'] = 'Le mode none oublie la sélection de catégories : au retour à un autre mode, toutes seront actives sauf nouvelle liste.';
        }
        $dryRun = ($arguments['dry_run'] ?? false) === true;
        if ($after === $before) {
            return ToolResult::json([
                'dry_run' => $dryRun, 'applied' => false, 'unchanged' => true, 'before' => $before, 'after' => $after,
                'effective' => 'Rien à faire : ces réglages sont déjà enregistrés.',
            ] + $info);
        }
        $effective = 'Tout de suite pour les alertes envoyées par le site ; à sa prochaine lecture des réglages (souvent à son réveil) pour la carte.';
        if ($dryRun) {
            return $this->preview($before, $after, $effective, $info);
        }

        if ($reductions !== []) {
            $pending = $this->confirm->check($this->name(), $arguments, $context, [ConfirmCategory::ALERT_SETTINGS], [
                'cible' => 'alertes par e-mail de ' . $name,
                'effet' => implode(' ; ', $reductions),
                'risques' => ['Des alertes utiles ne seront plus envoyées.', 'Motif : ' . (string) $arguments['reason']],
            ]);
            if ($pending !== null) {
                return $pending;
            }
        }

        $saved = EnvironmentScope::run('prod', fn (): array => $this->saver->save($family, $mode->value, $categories));
        if ($saved['ok'] !== true) {
            $error = $saved['error'] ?? 'échec';
            $this->auditAction($context, 'notifications', 'politique', ['family' => $name, 'after' => $after], false, $error);
            throw new ToolException('Réglage non enregistré : ' . $error . '.', 'write_failed');
        }

        return $this->applied($context, 'notifications', 'politique', $name, $before, $this->reader->state($family), $effective, (string) $arguments['reason'], $info);
    }

    /**
     * Ce que le changement retire : mode plus restrictif (site ou carte) ou catégorie coupée.
     *
     * @param PolicyState $before
     * @param PolicyState $after
     * @return list<string>
     */
    private static function reductions(array $before, array $after): array
    {
        $out = [];
        if (self::isStricter($before['mode'], $after['mode'])) {
            $out[] = 'mode ' . $before['mode'] . ' → ' . $after['mode'];
        }
        $removed = array_values(array_diff($before['categories_enabled'], $after['categories_enabled']));
        if ($removed !== []) {
            $out[] = 'catégories coupées : ' . implode(', ', $removed);
        }
        if ($before['module_mode'] !== null && $after['module_mode'] !== null && self::isStricter($before['module_mode'], $after['module_mode'])) {
            $out[] = 'mode de la carte ' . $before['module_mode'] . ' → ' . $after['module_mode'];
        }

        return $out;
    }

    private static function isStricter(string $before, string $after): bool
    {
        return NotificationMode::from($after)->maxPriority() < NotificationMode::from($before)->maxPriority();
    }
}
