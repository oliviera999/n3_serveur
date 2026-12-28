<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Config\GalleryConfig;
use App\Mcp\McpConfig;
use App\Mcp\McpContext;
use App\Mcp\Support\CameraStatusReader;
use App\Mcp\ToolResult;

/**
 * `iot_camera_status` — état, diagnostic et réglages des caméras de galerie (lecture).
 */
final class CameraStatusTool extends AbstractTool
{
    public function __construct(McpConfig $config, private CameraStatusReader $cameras)
    {
        parent::__construct($config);
    }

    public function name(): string
    {
        return 'iot_camera_status';
    }

    public function title(): string
    {
        return 'État des caméras photo';
    }

    public function description(): string
    {
        return 'État des caméras photo (ffp3 = aquaponie, n3pp = élevage, msp1 = potager) : en ligne ou non, dernier contact et '
            . 'dernière photo, version installée et version publiée, diagnostic envoyé par la caméra (carte SD, photos perdues, '
            . 'échecs, WiFi, dernier démarrage), réglages demandés et réglages appliqués, photos des dernières 24 h (corbeille comprise), plus long '
            . 'trou en journée, dernière synchronisation de la carte SD. « pending » = un réglage demandé n\'est pas encore '
            . 'appliqué : la caméra ne lit ses réglages qu\'à son réveil. Un réglage à « auto » signifie « défaut de la caméra ». '
            . 'Sans slug : les trois caméras. Les caméras n\'ont pas d\'environnement de test. Pour voir une photo : '
            . 'iot_gallery_latest.';
    }

    public function inputSchema(): array
    {
        return $this->objectSchema([
            'slug' => [
                'type' => 'string',
                'enum' => GalleryConfig::getAllowedSlugs(),
                'description' => 'Caméra : ffp3 (aquaponie), n3pp (élevage), msp1 (potager). Absent = les trois.',
            ],
        ]);
    }

    public function call(array $arguments, McpContext $context): ToolResult
    {
        $now = time();
        $slugs = isset($arguments['slug']) ? [(string) $arguments['slug']] : GalleryConfig::getAllowedSlugs();

        return ToolResult::json([
            'generated_at' => date('Y-m-d H:i:s', $now),
            'cameras' => array_map(fn (string $slug): array => $this->cameras->status($slug, $now), $slugs),
            'time_note' => 'Dates en heure du serveur, sauf « state_detail » et les heures de prise de vue, en heure marocaine.',
        ]);
    }
}
