<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Mcp\Confirm\ConfirmationGate;
use App\Mcp\Confirm\ConfirmCategory;
use App\Mcp\Journal\SiteJournal;
use App\Mcp\McpConfig;
use App\Mcp\McpContext;
use App\Mcp\Support\SecretScanner;
use App\Mcp\ToolException;
use App\Mcp\ToolResult;
use App\Repository\IotDeviceRepository;
use App\Service\ControlAuditLogger;
use App\Service\DeviceRegistryService;

/**
 * `iot_device_registry` — fiche d'un appareil DÉJÀ déclaré : nom, notes, ordre, actif, réservé aux
 * administrateurs. Ni création, ni suppression, ni changement de famille, de carte ou d'environnement.
 * Mêmes règles que la page de supervision ({@see DeviceRegistryService}).
 */
final class DeviceRegistryTool extends AdminWriteTool
{
    private const MAX_SORT_ORDER = 100000;

    private const EFFECTIVE = 'Immédiat, au prochain chargement des pages du site. Le nom affiché dans le menu ne change pas.';

    public function __construct(
        McpConfig $config,
        ControlAuditLogger $audit,
        SiteJournal $journal,
        private IotDeviceRepository $devices,
        private DeviceRegistryService $registry,
        private ConfirmationGate $confirm,
    ) {
        parent::__construct($config, $audit, $journal);
    }

    public function name(): string
    {
        return 'iot_device_registry';
    }

    public function title(): string
    {
        return 'Modifier la fiche d\'un appareil';
    }

    public function description(): string
    {
        return 'ADMIN — modifie la fiche d\'un appareil déjà déclaré sur le site : nom (label), notes ou lieu (notes), ordre '
            . 'd\'affichage (sort_order), actif ou non (active), réservé aux administrateurs (admin_only). Donner au moins un de '
            . 'ces champs ; les autres ne changent pas. Ne crée ni ne supprime aucun appareil et n\'agit pas sur le matériel : '
            . 'désactiver une fiche retire l\'appareil des listes du site, il continue d\'envoyer ses mesures. '
            . 'Rendre public un appareil réservé (admin_only de true à false) demande un code envoyé par e-mail. '
            . 'Utiliser dry_run pour voir avant / après sans rien écrire.';
    }

    public function inputSchema(): array
    {
        return $this->objectSchema([
            'device_id' => ['type' => 'string', 'minLength' => 3, 'maxLength' => 64, 'description' => 'Identifiant de la fiche, ex. n3-msp-01.'],
            'label' => ['type' => 'string', 'minLength' => 1, 'maxLength' => DeviceRegistryService::MAX_LABEL, 'description' => 'Nom affiché.'],
            'notes' => ['type' => 'string', 'maxLength' => DeviceRegistryService::MAX_NOTES, 'description' => 'Lieu ou notes (texte vide = effacer). Aucun mot de passe ni clé.'],
            'sort_order' => ['type' => 'integer', 'minimum' => 0, 'maximum' => self::MAX_SORT_ORDER, 'description' => 'Ordre d\'affichage : les plus petits d\'abord.'],
            'active' => ['type' => 'boolean', 'description' => 'false = fiche désactivée (retirée des listes du site).'],
            'admin_only' => ['type' => 'boolean', 'description' => 'true = réservé aux administrateurs ; repasser à false demande un code.'],
        ] + $this->writeProperties(true), ['device_id', 'reason']);
    }

    protected function isFlagEnabled(): bool
    {
        return $this->config->isSiteAdminEnabled();
    }

    public function call(array $arguments, McpContext $context): ToolResult
    {
        AdminGuard::assertAdmin($context);
        [$changes, $adminOnly] = self::requestedChanges($arguments);
        $reason = (string) $arguments['reason'];
        $dryRun = !empty($arguments['dry_run']);

        $existing = $this->devices->findByDeviceId((string) $arguments['device_id']);
        if ($existing === null) {
            throw new ToolException(
                'Appareil inconnu : cet outil ne crée pas de fiche. Fiches existantes : '
                . implode(', ', array_map(static fn (array $d): string => (string) $d['device_id'], $this->devices->findAll())) . '.',
                'unknown_device'
            );
        }
        if ($adminOnly !== null && !array_key_exists('admin_only', $existing)) {
            throw new ToolException(
                'Réglage admin_only indisponible : la migration 2026_12_iot_devices_admin_only.sql n\'est pas encore appliquée (CRON ou iot_migrate).',
                'migration_pending'
            );
        }

        $current = self::fields($existing);
        // Ne garder que ce qui change vraiment : une fiche identique n'est ni réécrite ni journalisée.
        $changes = array_filter($changes, static fn (mixed $value, string $key): bool => $current[$key] !== $value, ARRAY_FILTER_USE_BOTH);
        if ($adminOnly === $current['admin_only']) {
            $adminOnly = null;
        }
        $target = array_merge($current, $changes, $adminOnly === null ? [] : ['admin_only' => $adminOnly]);
        $before = self::view($existing, $current);
        $after = self::view($existing, $target);

        if ($changes === [] && $adminOnly === null) {
            return ToolResult::json([
                'dry_run' => $dryRun, 'applied' => false, 'unchanged' => true, 'before' => $before, 'after' => $after,
                'effective' => 'Rien à changer : la fiche a déjà ces valeurs.',
            ]);
        }

        $needsCode = $adminOnly === false;
        if ($dryRun) {
            return $this->preview($before, $after, self::EFFECTIVE, ['confirmation_required' => $needsCode]);
        }
        if ($needsCode) {
            $pending = $this->confirm->check($this->name(), $arguments, $context, [ConfirmCategory::ALERT_SETTINGS], [
                'cible' => 'fiche de l\'appareil ' . (string) $existing['device_id'],
                'effet' => 'l\'appareil n\'est plus réservé aux administrateurs',
                'risques' => ['Son nom, son lieu et ses mesures deviennent visibles de tous les visiteurs.', 'Motif : ' . $reason],
            ]);
            if ($pending !== null) {
                return $pending;
            }
        }

        try {
            $this->registry->saveAll($existing, $changes, $adminOnly, mb_substr('mcp:' . $context->username, 0, 64));
        } catch (\Throwable $e) {
            $this->auditAction($context, 'device_registry', 'update', ['device_id' => (string) $existing['device_id'], 'motif' => $reason], false, $e::class);
            throw $e;
        }

        if ($current['admin_only'] !== true && $adminOnly !== true && (string) $existing['family'] !== 'rpi') {
            return $this->applied(
                $context,
                'device_registry',
                'update ' . (string) $existing['device_id'],
                (string) $existing['family'],
                $before,
                $after,
                self::EFFECTIVE,
                $reason
            );
        }

        // Appareil réservé, ou Raspberry (il peut le devenir plus tard) : le journal des interventions est lisible par les comptes non
        // administrateurs, il ne reçoit donc ni identifiant, ni nom, ni lieu, ni motif. L'audit garde tout.
        $this->auditAction($context, 'device_registry', 'update', ['before' => $before, 'after' => $after, 'motif' => $reason], true);
        $journaled = $this->journal->recordSetting(
            $context,
            (string) $existing['family'],
            'device_registry update — ' . ($current['admin_only'] === true || $adminOnly === true ? 'fiche d\'un appareil réservé aux administrateurs' : 'fiche d\'un Raspberry') . ' (détail dans l\'audit)'
        );

        return ToolResult::json([
            'dry_run' => false, 'applied' => true, 'before' => $before, 'after' => $after,
            'effective' => self::EFFECTIVE, 'journaled' => $journaled,
        ]);
    }

    /**
     * Champs demandés, validés et normalisés comme sur la page de supervision.
     *
     * @param array<string, mixed> $arguments
     * @return array{0: array{label?: string, notes?: string|null, sort_order?: int, active?: bool}, 1: bool|null}
     */
    private static function requestedChanges(array $arguments): array
    {
        $changes = [];
        if (array_key_exists('label', $arguments)) {
            $changes['label'] = trim((string) $arguments['label']);
            self::assertText(DeviceRegistryService::labelError($changes['label']), $changes['label']);
        }
        if (array_key_exists('notes', $arguments)) {
            $notes = trim((string) $arguments['notes']);
            self::assertText(DeviceRegistryService::notesError($notes), $notes);
            $changes['notes'] = $notes !== '' ? $notes : null;
        }
        if (array_key_exists('sort_order', $arguments)) {
            $changes['sort_order'] = (int) $arguments['sort_order'];
            if ($changes['sort_order'] < 0 || $changes['sort_order'] > self::MAX_SORT_ORDER) {
                throw new ToolException('sort_order : entre 0 et ' . self::MAX_SORT_ORDER . '.', 'invalid_arguments');
            }
        }
        if (array_key_exists('active', $arguments)) {
            $changes['active'] = (bool) $arguments['active'];
        }
        $adminOnly = array_key_exists('admin_only', $arguments) ? (bool) $arguments['admin_only'] : null;
        if ($changes === [] && $adminOnly === null) {
            throw new ToolException('Indiquer au moins un champ à modifier : label, notes, sort_order, active ou admin_only.', 'invalid_arguments');
        }

        return [$changes, $adminOnly];
    }

    private static function assertText(?string $error, string $text): void
    {
        if ($error !== null) {
            throw new ToolException($error, 'invalid_arguments');
        }
        if (SecretScanner::containsSecret($text)) {
            throw new ToolException(
                'Refusé : le texte ressemble à une clé, un jeton ou un mot de passe. La fiche d\'un appareil est visible sur le site.',
                'secret_refused'
            );
        }
    }

    /**
     * @param array<string, mixed> $row
     * @return array{label: string, notes: string|null, sort_order: int, active: bool, admin_only: bool|null}
     */
    private static function fields(array $row): array
    {
        $notes = (string) ($row['notes'] ?? '');

        return [
            'label' => (string) $row['label'],
            'notes' => $notes !== '' ? $notes : null,
            'sort_order' => (int) ($row['sort_order'] ?? 1000),
            'active' => (int) ($row['active'] ?? 1) === 1,
            // null : colonne pas encore créée (migration en attente).
            'admin_only' => array_key_exists('admin_only', $row) ? (int) $row['admin_only'] === 1 : null,
        ];
    }

    /**
     * Ce qui sort de l'outil : les textes libres déjà en base peuvent contenir une adresse e-mail.
     *
     * @param array<string, mixed> $row
     * @param array<string, mixed> $fields
     * @return array<string, mixed>
     */
    private static function view(array $row, array $fields): array
    {
        $fields['label'] = SecretScanner::mask((string) $fields['label']);
        $fields['notes'] = $fields['notes'] === null ? null : SecretScanner::mask((string) $fields['notes']);

        return ['device_id' => (string) $row['device_id'], 'family' => (string) $row['family']] + $fields;
    }
}
