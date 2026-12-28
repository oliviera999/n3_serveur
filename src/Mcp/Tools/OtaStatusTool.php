<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Mcp\McpConfig;
use App\Mcp\McpContext;
use App\Mcp\Support\OtaFleet;
use App\Mcp\ToolResult;

/**
 * `iot_ota_status` — versions publiées et installées par carte, retards, téléchargements, pauses OTA.
 */
final class OtaStatusTool extends AbstractTool
{
    public function __construct(McpConfig $config, private OtaFleet $fleet)
    {
        parent::__construct($config);
    }

    public function name(): string
    {
        return 'iot_ota_status';
    }

    public function title(): string
    {
        return 'Mises à jour des cartes';
    }

    public function description(): string
    {
        return 'État des mises à jour à distance : pour chaque module et chaque caméra, version publiée, version installée, dernier contact '
            . 'et « status » : a_jour, en_retard (carte active), inactif_version_ancienne (carte sans contact depuis plus de '
            . OtaFleet::ACTIVE_DAYS . ' jours : éteinte, pas en retard), plus_recente_que_publiee ou inconnu. Donne aussi les canaux de '
            . 'publication et les cartes qu\'ils couvrent, les canaux en pause, les derniers téléchargements et « policy_effective » : faux '
            . 'quand rien ne prouve qu\'une pause arrêterait les cartes (raison dans « policy_explanation »). Pour mettre un canal en '
            . 'pause : iot_ota_channel.';
    }

    public function inputSchema(): array
    {
        return $this->objectSchema([]);
    }

    public function call(array $arguments, McpContext $context): ToolResult
    {
        $modules = $this->fleet->modules();
        $policy = $this->fleet->policyState();
        $effect = $this->fleet->policyEffect();
        $channels = [];
        foreach ($this->fleet->channels() as $channel => $info) {
            $channels[] = ['channel' => $channel, 'paused' => in_array($channel, $policy['paused_channels'], true)] + $info;
        }

        return ToolResult::json([
            'generated_at' => date('Y-m-d H:i:s'),
            'late' => self::ids($modules, OtaFleet::STATUS_LATE),
            'silent_with_old_version' => self::ids($modules, OtaFleet::STATUS_SILENT_OLD),
            'modules' => $modules,
            'policy_effective' => $effect['policy_effective'],
            'policy_explanation' => $effect['explanation'],
            'channels' => $channels,
            // Banc énergie et Poissonglouton : versions dans iot_overview, rien n'est publié pour eux à ce jour.
            'modules_without_updates' => array_values(array_diff(['energie', 'pgl'], array_column($channels, 'channel'))),
            'paused_channels' => $policy['paused_channels'],
            'canary_channels' => $policy['canary_channels'],
            'canary_boards' => $policy['canary_boards'],
            'last_downloads' => $this->fleet->downloads(),
            'last_downloads_days' => OtaFleet::EVIDENCE_DAYS,
        ]);
    }

    /**
     * @param list<array<string, mixed>> $modules
     * @return list<string>
     */
    private static function ids(array $modules, string $status): array
    {
        return array_values(array_column(
            array_filter($modules, static fn (array $m): bool => $m['status'] === $status),
            'id'
        ));
    }
}
