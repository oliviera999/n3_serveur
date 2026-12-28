<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Config\OperationalSettingsCatalog;
use App\Mcp\Confirm\ConfirmationGate;
use App\Mcp\Confirm\ConfirmCategory;
use App\Mcp\Journal\SiteJournal;
use App\Mcp\McpConfig;
use App\Mcp\McpContext;
use App\Mcp\Support\SiteSettingPolicy;
use App\Mcp\ToolException;
use App\Mcp\ToolResult;
use App\Notification\NotificationCategory;
use App\Service\ControlAuditLogger;
use App\Service\OperationalSettingsService;

/**
 * `iot_site_setting` — modifie ou réinitialise UN réglage du site, par le même service que la page de
 * supervision. Réglages modifiables : {@see SiteSettingPolicy}.
 */
final class SiteSettingTool extends AdminWriteTool
{
    public function __construct(
        McpConfig $config,
        ControlAuditLogger $audit,
        SiteJournal $journal,
        private OperationalSettingsService $settings,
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
        return 'iot_site_setting';
    }

    public function title(): string
    {
        return 'Modifier un réglage du site';
    }

    public function description(): string
    {
        return 'ADMIN — modifie UN réglage du site (action « set ») ou le remet à sa valeur de départ (« reset » : celle du '
            . 'fichier .env, sinon le défaut du code ; la réponse dit laquelle). Consulter d\'abord iot_site_config : valeur '
            . 'actuelle, bornes, unité. Commencer par dry_run et montrer avant / après à la personne. '
            . 'Sans code : ' . implode(', ', SiteSettingPolicy::WITHOUT_CODE_KEYS) . '. '
            . 'Avec un code envoyé par e-mail, car ils peuvent faire taire une alerte utile : '
            . implode(', ', SiteSettingPolicy::WITH_CODE_KEYS) . '. '
            . 'Tous les autres sont refusés, avec la raison. Pour les alertes d\'une seule famille : iot_notification_policy.';
    }

    public function inputSchema(): array
    {
        return $this->objectSchema([
            'action' => ['type' => 'string', 'enum' => ['set', 'reset']],
            'key' => ['type' => 'string', 'maxLength' => 64, 'pattern' => '^[A-Z0-9_]+$', 'description' => 'Nom du réglage, ex. GALLERY_NIGHT_LUMA.'],
            'value' => [
                'type' => 'string',
                'maxLength' => 200,
                'description' => 'Pour « set » seulement. Toujours en texte : "true" / "false", un nombre avec un point décimal ("0.35"), '
                    . 'un mot de la liste des options, ou "off" pour désactiver un seuil facultatif. '
                    . 'NOTIF_DISABLED_CATEGORIES : catégories coupées séparées par des virgules, texte vide = aucune.',
            ],
        ] + $this->writeProperties(true), ['action', 'key', 'reason']);
    }

    public function call(array $arguments, McpContext $context): ToolResult
    {
        AdminGuard::assertAdmin($context);
        $key = (string) $arguments['key'];
        $reset = $arguments['action'] === 'reset';
        $definition = OperationalSettingsCatalog::get($key);
        if ($definition === null) {
            throw new ToolException('Réglage inconnu : ' . $key . '. La liste est donnée par iot_site_config.', 'invalid_arguments');
        }
        $level = SiteSettingPolicy::classify($key);
        if ($level !== SiteSettingPolicy::WITHOUT_CODE && $level !== SiteSettingPolicy::WITH_CODE) {
            throw new ToolException(
                '« ' . $definition['label'] . ' » (' . $key . ') ne se modifie pas depuis Claude. ' . SiteSettingPolicy::refusalReason($key),
                'setting_refused'
            );
        }
        if ($reset === array_key_exists('value', $arguments)) {
            throw new ToolException($reset ? '« value » ne s\'utilise qu\'avec l\'action « set ».' : '« value » est requis avec l\'action « set ».', 'invalid_arguments');
        }

        $state = $this->settings->describe($key);
        $input = $reset ? null : $this->parse($key, $definition, (string) $arguments['value']);
        $before = self::view($key, $state['value'], $state['origin']);
        $after = $reset
            ? self::view($key, $state['fallback'], $state['fallback_origin'])
            : self::view($key, $this->validated($key, $definition, $input), 'database');
        $info = ['label' => $definition['label'], 'unit' => $definition['unit'] ?? null, 'needs_code' => $level === SiteSettingPolicy::WITH_CODE];
        if (in_array($key, ['NOTIF_MODE', 'NOTIF_DISABLED_CATEGORIES'], true)) {
            $info['note'] = 'Réglage général : il ne s\'applique qu\'aux familles sans réglage propre (voir iot_site_config, notifications).';
        }
        $dryRun = ($arguments['dry_run'] ?? false) === true;

        if ($after === $before) {
            return ToolResult::json([
                'dry_run' => $dryRun, 'applied' => false, 'unchanged' => true, 'before' => $before, 'after' => $after,
                'effective' => $reset ? 'Rien à faire : ce réglage n\'a pas de valeur enregistrée sur le site.' : 'Rien à faire : cette valeur est déjà enregistrée.',
            ] + $info);
        }
        $effective = 'Dès la prochaine page affichée ; pour les alertes et le traitement des photos, au prochain passage des tâches automatiques (chaque minute).';
        if ($dryRun) {
            return $this->preview($before, $after, $effective, $info);
        }

        if ($level === SiteSettingPolicy::WITH_CODE) {
            $pending = $this->confirm->check($this->name(), $arguments, $context, [ConfirmCategory::ALERT_SETTINGS], [
                'cible' => $definition['label'] . ' (' . $key . ')',
                'effet' => ($reset ? 'retour à la valeur de départ : ' : '') . self::text($before[$key]) . ' → ' . self::text($after[$key]),
                'risques' => ['Peut retarder ou faire taire une alerte utile.', 'Motif : ' . (string) $arguments['reason']],
            ]);
            if ($pending !== null) {
                return $pending;
            }
        }

        if ($reset) {
            $this->settings->reset($key);
        } else {
            $this->settings->set($key, $input, mb_substr('mcp:' . $context->username, 0, 64));
        }
        $written = $this->settings->describe($key);

        return $this->applied(
            $context,
            'site',
            $reset ? 'reglage_reinitialise' : 'reglage',
            'site',
            $before,
            self::view($key, $written['value'], $written['origin']),
            $effective,
            (string) $arguments['reason'],
            $info
        );
    }

    /**
     * Texte reçu → valeur passée au service. Le type est contrôlé ici, car le service (formulaire web)
     * convertit en silence ; les bornes et les options restent les siennes.
     *
     * @param array<string, mixed> $definition
     */
    private function parse(string $key, array $definition, string $raw): bool|string
    {
        $value = trim($raw);
        $type = $definition['type'];
        $isOptional = in_array($type, [OperationalSettingsCatalog::TYPE_OPTIONAL_INT, OperationalSettingsCatalog::TYPE_OPTIONAL_FLOAT], true);
        if ($isOptional && strtolower($value) === 'off') {
            return '';
        }
        if ($key === 'NOTIF_DISABLED_CATEGORIES') {
            return self::categories($value);
        }

        $ok = match ($type) {
            OperationalSettingsCatalog::TYPE_BOOL => in_array(strtolower($value), ['true', 'false'], true),
            OperationalSettingsCatalog::TYPE_INT, OperationalSettingsCatalog::TYPE_OPTIONAL_INT => preg_match('/^-?\d{1,9}$/', $value) === 1,
            OperationalSettingsCatalog::TYPE_FLOAT, OperationalSettingsCatalog::TYPE_OPTIONAL_FLOAT => preg_match('/^-?\d{1,9}(\.\d{1,6})?$/', $value) === 1,
            default => $value !== '',
        };
        if (!$ok) {
            throw new ToolException('Valeur « ' . $value . ' » refusée. Attendu : ' . self::expected($definition) . '.', 'invalid_arguments');
        }

        return $type === OperationalSettingsCatalog::TYPE_BOOL ? strtolower($value) === 'true' : $value;
    }

    /**
     * @param array<string, mixed> $definition
     */
    private function validated(string $key, array $definition, bool|string|null $input): mixed
    {
        try {
            return $this->settings->preview($key, $input);
        } catch (\InvalidArgumentException $e) {
            throw new ToolException($e->getMessage() . '. Attendu : ' . self::expected($definition) . '.', 'invalid_arguments');
        }
    }

    private static function categories(string $csv): string
    {
        $values = [];
        foreach (array_filter(array_map('trim', explode(',', $csv)), static fn (string $t): bool => $t !== '') as $token) {
            $category = NotificationCategory::fromString($token);
            if ($category === null) {
                throw new ToolException(
                    'Catégorie inconnue : « ' . $token . ' ». Possibles : '
                    . implode(', ', array_map(static fn (NotificationCategory $c): string => $c->value, NotificationCategory::cases())) . '.',
                    'invalid_arguments'
                );
            }
            $values[] = $category->value;
        }

        return implode(',', array_unique($values));
    }

    /**
     * @param array<string, mixed> $definition
     */
    private static function expected(array $definition): string
    {
        $unit = isset($definition['unit']) ? ' ' . $definition['unit'] : '';
        $range = isset($definition['min'], $definition['max']) ? ' de ' . $definition['min'] . ' à ' . $definition['max'] . $unit : '';

        return match ($definition['type']) {
            OperationalSettingsCatalog::TYPE_BOOL => 'true ou false',
            OperationalSettingsCatalog::TYPE_ENUM => implode(', ', $definition['options'] ?? []),
            OperationalSettingsCatalog::TYPE_INT => 'nombre entier' . $range,
            OperationalSettingsCatalog::TYPE_FLOAT => 'nombre' . $range . ' (point décimal)',
            OperationalSettingsCatalog::TYPE_OPTIONAL_INT => 'nombre entier' . $range . ', ou off pour désactiver',
            OperationalSettingsCatalog::TYPE_OPTIONAL_FLOAT => 'nombre' . $range . ' (point décimal), ou off pour désactiver',
            default => 'texte',
        };
    }

    /**
     * @return array<string, mixed>
     */
    private static function view(string $key, mixed $value, string $origin): array
    {
        return [$key => SiteSettingPolicy::display($value), 'origin' => SiteSettingPolicy::originLabel($origin)];
    }

    private static function text(mixed $value): string
    {
        return match (true) {
            is_bool($value) => $value ? 'oui' : 'non',
            $value === '' => '(aucune)',
            default => (string) $value,
        };
    }
}
