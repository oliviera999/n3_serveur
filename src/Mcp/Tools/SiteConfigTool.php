<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Config\OperationalSettingsCatalog;
use App\Mcp\McpConfig;
use App\Mcp\McpContext;
use App\Mcp\Support\NotificationPolicyReader;
use App\Mcp\Support\SecretScanner;
use App\Mcp\Support\SiteSettingPolicy;
use App\Mcp\ToolResult;
use App\Repository\IotDeviceRepository;
use App\Repository\NavPageRepository;
use App\Service\GalleryTrashService;
use App\Service\LogService;
use App\Service\OperationalSettingsService;
use App\Util\MissingTable;

/**
 * `iot_site_config` — réglages du site, notifications par famille, appareils, menu, corbeille photo.
 * Lecture seule, administrateurs. Aucune adresse e-mail ni secret : seuls des champs nommés sortent,
 * et les textes libres passent par {@see SecretScanner::mask()}.
 */
final class SiteConfigTool extends AbstractTool
{
    private const SECTIONS = ['settings', 'notifications', 'devices', 'menu', 'trash'];

    public function __construct(
        McpConfig $config,
        private OperationalSettingsService $settings,
        private NotificationPolicyReader $notifications,
        private IotDeviceRepository $devices,
        private NavPageRepository $pages,
        private GalleryTrashService $trash,
        private LogService $logger,
    ) {
        parent::__construct($config);
    }

    public function name(): string
    {
        return 'iot_site_config';
    }

    public function title(): string
    {
        return 'Réglages du site';
    }

    public function description(): string
    {
        return 'ADMIN, lecture seule — configuration du site : réglages (valeur appliquée, origine : base du site, fichier .env ou '
            . 'défaut du code, bornes, et droit de modification avec iot_site_setting), alertes par e-mail de chaque famille et caméra '
            . '(« module_mode » = mode transmis à la carte), appareils déclarés, pages du menu, nombre de photos à la corbeille. '
            . 'Aucune adresse e-mail ni clé secrète. « section » limite la réponse à une partie.';
    }

    public function isAvailableFor(McpContext $context): bool
    {
        return $context->isAdmin();
    }

    public function inputSchema(): array
    {
        return $this->objectSchema([
            'section' => [
                'type' => 'string',
                'enum' => ['all', ...self::SECTIONS],
                'default' => 'all',
                'description' => 'settings = réglages ; notifications = alertes par famille ; devices = appareils ; menu = pages ; trash = corbeille photo.',
            ],
        ]);
    }

    public function call(array $arguments, McpContext $context): ToolResult
    {
        AdminGuard::assertAdmin($context);
        $wanted = (string) ($arguments['section'] ?? 'all');
        $out = [];
        foreach ($wanted === 'all' ? self::SECTIONS : [$wanted] as $section) {
            $out[$section] = $this->guarded($section, fn (): array => match ($section) {
                'settings' => $this->settings(),
                'notifications' => $this->notifications(),
                'devices' => $this->devices(),
                'menu' => $this->pages->findAll(),
                default => $this->trash(),
            });
        }

        return ToolResult::json($out);
    }

    /**
     * Une table absente ou illisible ne prive pas la personne des autres parties.
     *
     * @param callable(): array<int|string, mixed> $read
     * @return array<int|string, mixed>
     */
    private function guarded(string $section, callable $read): array
    {
        try {
            return $read();
        } catch (\PDOException $e) {
            $this->logger->warning('[mcp] iot_site_config : partie {section} illisible : {msg}', ['section' => $section, 'msg' => $e->getMessage()]);

            if (MissingTable::is($e)) {
                return ['unavailable' => 'Table pas encore créée dans la base (la page Supervision du site ou une migration la crée).'];
            }

            return ['unavailable' => 'Cette partie n\'a pas pu être lue dans la base (détail dans les journaux).'];
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function settings(): array
    {
        $out = [];
        foreach (OperationalSettingsCatalog::all() as $key => $definition) {
            $level = SiteSettingPolicy::classify($key);
            $state = $this->settings->describe($key);
            $item = [
                'key' => $key,
                'label' => $definition['label'],
                'group' => OperationalSettingsCatalog::groupLabels()[$definition['group']] ?? $definition['group'],
                // Un réglage pas encore classé pourrait révéler un secret : sa valeur n'est pas montrée.
                'value' => $level === null ? '(masqué : réglage non classé)' : self::safe($state['value']),
                'origin' => SiteSettingPolicy::originLabel($state['origin']),
            ];
            if ($level !== null && $state['origin'] === 'database') {
                $item['after_reset'] = self::safe($state['fallback']);
            }
            foreach (['unit', 'min', 'max', 'options'] as $field) {
                if (isset($definition[$field])) {
                    $item[$field] = $definition[$field];
                }
            }
            $item['change'] = $level ?? SiteSettingPolicy::REFUSED;
            if ($item['change'] === SiteSettingPolicy::REFUSED) {
                $item['refusal'] = SiteSettingPolicy::refusalReason($key);
            }
            $out[] = $item;
        }

        return $out;
    }

    /**
     * @return array<string, array<int|string, mixed>>
     */
    private function notifications(): array
    {
        $out = [];
        foreach (NotificationPolicyReader::FAMILIES as $name => $family) {
            $out[$name] = $this->guarded('notifications/' . $name, fn (): array => $this->notifications->state($family));
        }

        return $out;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function devices(): array
    {
        return array_values(array_map(static fn (array $row): array => [
            'device_id' => (string) $row['device_id'],
            'family' => (string) $row['family'],
            'env' => (string) $row['env'],
            'board' => $row['board'] ?? null,
            'label' => self::safe($row['label']),
            'notes' => self::safe($row['notes'] ?? '') ?: null,
            'page_key' => $row['page_key'] ?? null,
            'active' => (int) $row['active'] === 1,
            'admin_only' => (int) ($row['admin_only'] ?? 0) === 1,
            'sort_order' => (int) $row['sort_order'],
        ], $this->devices->findAll()));
    }

    /**
     * @return array{total: int, by_gallery: array<string, int>}
     */
    private function trash(): array
    {
        $counts = $this->trash->countAllTrashed();

        return ['total' => array_sum($counts), 'by_gallery' => $counts];
    }

    private static function safe(mixed $value): mixed
    {
        return is_string($value) ? SecretScanner::mask($value) : SiteSettingPolicy::display($value);
    }
}
