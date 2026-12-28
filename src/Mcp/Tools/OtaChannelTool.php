<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Mcp\Confirm\ConfirmationGate;
use App\Mcp\Confirm\ConfirmCategory;
use App\Mcp\Journal\SiteJournal;
use App\Mcp\McpConfig;
use App\Mcp\McpContext;
use App\Mcp\Support\OtaFleet;
use App\Mcp\ToolException;
use App\Mcp\ToolResult;
use App\Service\ControlAuditLogger;
use App\Service\OperationalSettingsService;
use App\Service\OtaChannelPolicy;

/**
 * `iot_ota_channel` — met en pause ou rouvre un canal de mise à jour (réglage OTA_PAUSED_CHANNELS).
 *
 * La pause se fait sans code (il faut pouvoir agir vite) ; la reprise en exige un, car les cartes
 * installeront alors la version publiée. Pause refusée tant que rien ne prouve qu'elle serait appliquée.
 */
final class OtaChannelTool extends AdminWriteTool
{
    public function __construct(
        McpConfig $config,
        ControlAuditLogger $audit,
        SiteJournal $journal,
        private OtaFleet $fleet,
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
        return 'iot_ota_channel';
    }

    public function title(): string
    {
        return 'Suspendre ou reprendre des mises à jour';
    }

    public function description(): string
    {
        return 'ADMIN : suspend (pause) ou reprend (resume) les mises à jour à distance d\'un canal. En pause, les cartes gardent leur '
            . 'version et continuent de fonctionner ; elles réessaient plus tard. ATTENTION : « cam » concerne les TROIS caméras, « root » '
            . 'TOUTES les cartes ffp5cs de l\'aquaponie. pause : immédiate, sans code ; resume : code reçu par e-mail, car les cartes '
            . 'installeront la version publiée. La pause est refusée si « policy_effective » est faux dans iot_ota_status (elle n\'arrêterait rien) ; '
            . 'dry_run reste possible. Ne revient pas à une version précédente. Canaux connus : '
            . implode(', ', array_keys($this->fleet->channels())) . '.';
    }

    public function inputSchema(): array
    {
        return $this->objectSchema([
            'action' => ['type' => 'string', 'enum' => ['pause', 'resume']],
            'channel' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 64, 'description' => 'Canal, tel que donné par iot_ota_status (« channels »).'],
        ] + $this->writeProperties(true), ['action', 'channel', 'reason']);
    }

    public function call(array $arguments, McpContext $context): ToolResult
    {
        AdminGuard::assertAdmin($context);
        $action = (string) $arguments['action'];
        $channel = (string) $arguments['channel'];
        $reason = (string) $arguments['reason'];
        $channels = $this->fleet->channels();
        if (!isset($channels[$channel])) {
            throw new ToolException(
                'Canal « ' . mb_substr($channel, 0, 64) . ' » inconnu. Canaux connus : ' . implode(', ', array_keys($channels)) . '.',
                'invalid_arguments'
            );
        }

        $pause = $action === 'pause';
        $paused = $this->fleet->policyState()['paused_channels'];
        $others = array_values(array_diff($paused, [$channel]));
        $target = $pause ? [...$others, $channel] : $others;
        $unchanged = in_array($channel, $paused, true) === $pause;
        if ($unchanged) {
            $target = $paused;
        }
        $before = ['paused_channels' => $paused];
        $after = ['paused_channels' => $target];
        $effect = $this->fleet->policyEffect();
        $extra = [
            'action' => $action,
            'channel' => $channel,
            'covers' => $channels[$channel]['covers'],
            'cards' => $this->cards($channel, $target),
            'policy_effective' => $effect['policy_effective'],
        ];
        $effective = match (true) {
            $unchanged => $pause ? 'Canal déjà en pause : rien à changer.' : 'Canal déjà ouvert : rien à changer.',
            $pause => 'Dès maintenant : quand ces cartes cherchent une mise à jour (environ toutes les 2 h), le site répond « réessayez '
                . 'plus tard » (503). Elles gardent leur version actuelle, continuent de fonctionner et réessaient d\'elles-mêmes. '
                . 'Un téléchargement déjà commencé peut se terminer.',
            default => 'Dès maintenant : à leur prochaine vérification (environ toutes les 2 h), ces cartes installeront la version '
                . 'publiée si elle est plus récente que la leur, sauf si un autre canal les retient encore (voir « still_held_by »).',
        };

        if (($arguments['dry_run'] ?? false) === true) {
            return $this->preview($before, $after, $effective, $extra + ($effect['policy_effective'] || !$pause
                ? [] : ['warning' => 'Serait refusé aujourd\'hui. ' . $effect['explanation']]));
        }
        // Seule la pause exige la preuve : une reprise doit rester possible après 30 jours de pause totale.
        if ($pause && !$effect['policy_effective']) {
            throw new ToolException('Refusé, rien n\'a été changé. ' . $effect['explanation'], 'policy_not_effective');
        }
        if ($unchanged) {
            return ToolResult::json([
                'dry_run' => false,
                'applied' => false,
                'before' => $before,
                'after' => $after,
                'effective' => $effective,
            ] + $extra);
        }
        if (!$pause) {
            $pending = $this->confirm->check($this->name(), $arguments, $context, [ConfirmCategory::OTA], [
                'cible' => 'canal ' . $channel . ' — ' . $channels[$channel]['covers'],
                'effet' => 'reprise des mises à jour à distance',
                'risques' => ['Ces cartes installeront la version publiée à leur prochaine vérification.', 'Motif : ' . $reason],
            ]);
            if ($pending !== null) {
                return $pending;
            }
        }

        $this->settings->set(OtaChannelPolicy::SETTING_PAUSED, implode(',', $target), mb_substr('mcp:' . $context->username, 0, 64));

        return $this->applied($context, 'ota', $action . ' ' . $channel, 'site', $before, $after, $effective, $reason, $extra);
    }

    /**
     * Cartes du canal, avec la version qu'elles gardent et les canaux qui les retiendront ensuite.
     *
     * @param list<string> $pausedAfter
     * @return list<array<string, mixed>>
     */
    private function cards(string $channel, array $pausedAfter): array
    {
        $cards = [];
        foreach ($this->fleet->modules() as $module) {
            /** @var list<string> $moduleChannels */
            $moduleChannels = $module['channels'];
            if (in_array($channel, $moduleChannels, true)) {
                $cards[] = [
                    'label' => $module['label'],
                    'installed_version' => $module['installed_version'],
                    'published_version' => $module['published_version'],
                    'still_held_by' => array_values(array_intersect($moduleChannels, $pausedAfter)),
                ] + (isset($module['canary_channels']) ? ['limited_to_canary_boards' => $module['canary_channels']] : []);
            }
        }

        return $cards;
    }
}
