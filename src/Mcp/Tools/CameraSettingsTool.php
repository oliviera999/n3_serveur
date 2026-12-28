<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Config\GalleryConfig;
use App\Mcp\Journal\SiteJournal;
use App\Mcp\McpConfig;
use App\Mcp\McpContext;
use App\Mcp\Support\CameraStatusReader;
use App\Mcp\ToolException;
use App\Mcp\ToolResult;
use App\Repository\GalleryControlRepository;
use App\Service\ControlAuditLogger;
use App\Service\GalleryCameraSettings;
use App\Service\GalleryCameraStatus;

/**
 * `iot_camera_settings` — ADMIN : réglages d'image, heures de prise de vue et veille des caméras de
 * galerie, écrits comme par la page `/gallery/<slug>/control` et lus par la caméra à son réveil.
 *
 * Drapeau propre MCP_CAMERA_CONTROL_ENABLED, sans rapport avec le pilotage des modules. Le réveil forcé
 * et la réinitialisation (`forceWakeUp`, `resetMode`) ne sont pas des arguments : ils sont refusés.
 */
final class CameraSettingsTool extends AdminWriteTool
{
    private const ALL = 'all';

    /** Veille au-delà de laquelle on prévient que le prochain réglage attendra longtemps. */
    private const LONG_SLEEP_SECONDS = 3600;

    public function __construct(
        McpConfig $config,
        ControlAuditLogger $audit,
        SiteJournal $journal,
        private GalleryControlRepository $control,
    ) {
        parent::__construct($config, $audit, $journal);
    }

    protected function isFlagEnabled(): bool
    {
        return $this->config->isCameraControlEnabled();
    }

    public function name(): string
    {
        return 'iot_camera_settings';
    }

    public function title(): string
    {
        return 'Régler une caméra photo (admin)';
    }

    public function description(): string
    {
        return 'ADMIN — change les réglages d\'une caméra photo, ou des trois (slug = all, tout ou rien) : exposition, luminosité, '
            . 'contraste, balance des blancs, heures de prise de vue, durée de veille. Au moins un réglage est requis. La caméra '
            . 'applique le changement à son prochain réveil (firmware ' . CameraStatusReader::MIN_IMAGE_SETTINGS_FIRMWARE . ' ou plus récent). « auto » = « défaut de la '
            . 'caméra » : ce n\'est PAS la balance des blancs automatique, qui est wbMode = 0. Les deux heures vont ensemble, '
            . 'début avant fin. Commencer par dry_run = true pour montrer avant / après ; suivre l\'effet avec iot_camera_status.';
    }

    public function inputSchema(): array
    {
        $level = ' De -2 à 2, ou « auto » = défaut de la caméra.';

        return $this->objectSchema([
            'slug' => [
                'type' => 'string',
                'enum' => [...GalleryConfig::getAllowedSlugs(), self::ALL],
                'description' => 'Caméra : ffp3 (aquaponie), n3pp (élevage), msp1 (potager), ou all = les trois.',
            ],
            'aeLevel' => self::choice('aeLevel', 'Exposition (plus haut = image plus claire).' . $level),
            'brightness' => self::choice('brightness', 'Luminosité.' . $level),
            'contrast' => self::choice('contrast', 'Contraste.' . $level),
            'wbMode' => self::choice('wbMode', 'Balance des blancs : 0 automatique, 1 soleil, 2 nuageux, 3 bureau, 4 intérieur. '
                . '« auto » = défaut de la caméra, différent de 0.'),
            'photoStartHour' => self::choice('photoStartHour', 'Heure de début des photos (0 à 23, heure marocaine), ou « auto » = défaut de la caméra. Va avec photoEndHour.'),
            'photoEndHour' => self::choice('photoEndHour', 'Heure de fin des photos (1 à 24, heure marocaine), ou « auto » = défaut de la caméra. Va avec photoStartHour.'),
            'sleepTime' => [
                'type' => 'integer',
                'minimum' => GalleryCameraSettings::SLEEP_MIN,
                'maximum' => GalleryCameraSettings::SLEEP_MAX,
                'description' => 'Veille entre deux photos, en secondes (10 à 86400). Au-delà de 3600, la caméra met longtemps à lire le réglage suivant.',
            ],
        ] + $this->writeProperties(), ['slug', 'reason']);
    }

    public function call(array $arguments, McpContext $context): ToolResult
    {
        AdminGuard::assertAdmin($context);
        $slug = (string) $arguments['slug'];
        $slugs = $slug === self::ALL ? GalleryConfig::getAllowedSlugs() : [$slug];
        $requested = array_intersect_key($arguments, array_flip(GalleryCameraSettings::NAMES));

        $before = $after = $changes = $warnings = $sleep = [];
        foreach ($slugs as $s) {
            $snapshot = $this->control->getCameraSnapshot($s);
            $stored = array_map(static fn (array $row): string => $row['value'], $snapshot['settings']);
            try {
                $clean = GalleryCameraSettings::validate($requested, $stored);
            } catch (\InvalidArgumentException $e) {
                throw new ToolException('Caméra ' . $s . ' : ' . $e->getMessage() . ' Rien n\'a été modifié.', 'invalid_arguments');
            }
            foreach ($clean as $name => $value) {
                $before[$s][$name] = GalleryCameraSettings::present($name, $stored[$name]);
                $after[$s][$name] = GalleryCameraSettings::present($name, $value);
                if ($before[$s][$name] !== $after[$s][$name]) {
                    $changes[$s][$name] = $value;
                }
            }
            $sleep[$s] = GalleryCameraSettings::present('sleepTime', $stored['sleepTime']) . ' s';
            $contact = GalleryCameraStatus::contact($snapshot['version_at'], $this->control->getLastBoardRequest($s));
            $sleepChangedAt = GalleryCameraStatus::parseContact($snapshot['settings']['sleepTime']['changed_at']);
            if ($contact !== null && $sleepChangedAt !== null && $sleepChangedAt > $contact) {
                $warnings[] = 'Caméra ' . $s . ' : sa veille vient d\'être changée et elle ne l\'a pas encore lue. Elle dort encore selon l\'ancienne durée, peut-être plus longue que « current_sleep ».';
            }
            array_push($warnings, ...self::warnings($s, $snapshot['version'], array_keys($clean), (int) ($clean['sleepTime'] ?? 0)));
        }

        $extra = ['cameras' => $slugs, 'current_sleep' => $sleep, 'warnings' => $warnings];
        if ($changes === []) {
            return ToolResult::json([
                'dry_run' => (bool) ($arguments['dry_run'] ?? false),
                'applied' => false,
                'before' => $before,
                'after' => $after,
                'effective' => 'Rien à faire : ces réglages sont déjà ceux enregistrés.',
            ] + $extra);
        }
        $effective = 'Au prochain réveil de chaque caméra (durée de veille actuelle : « current_sleep »). Vérifier ensuite avec iot_camera_status.';
        if (!empty($arguments['dry_run'])) {
            return $this->preview($before, $after, $effective, $extra);
        }

        try {
            $this->control->saveCameraSettings($changes);
        } catch (\Throwable $e) {
            $this->auditAction($context, 'camera', 'settings', ['slug' => $slug, 'reglages' => $changes], false, 'écriture impossible');
            throw $e;
        }

        // Une ligne d'audit et une ligne de journal PAR caméra modifiée (famille `cam-<slug>`).
        $journaled = true;
        foreach (array_keys($changes) as $s) {
            $line = $this->applied($context, 'camera', $s, 'cam-' . $s, $before[$s], $after[$s], $effective, trim((string) $arguments['reason']));
            $journaled = $journaled && ($line->structured()['journaled'] ?? false) === true;
        }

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
     * @param list<string> $names réglages demandés
     * @return list<string>
     */
    private static function warnings(string $slug, ?string $firmware, array $names, int $sleep): array
    {
        $out = [];
        if (array_diff($names, ['sleepTime']) !== [] && !CameraStatusReader::supportsImageSettings($firmware)) {
            $out[] = sprintf(
                'Caméra %s : firmware %s. Les réglages d\'image et les heures demandent la version %s ou plus récente ; ils resteront sans effet avant la mise à jour.',
                $slug,
                $firmware ?? 'inconnu',
                CameraStatusReader::MIN_IMAGE_SETTINGS_FIRMWARE
            );
        }
        if ($sleep > self::LONG_SLEEP_SECONDS) {
            $out[] = sprintf(
                'Caméra %s : avec une veille de %d s, elle ne lira le réglage suivant qu\'à son prochain réveil, jusqu\'à %.1f h plus tard.',
                $slug,
                $sleep,
                $sleep / 3600
            );
        }

        return $out;
    }

    /**
     * Réglage borné : « auto » ou un entier de sa plage (celle du serveur et du firmware).
     *
     * @return array<string, mixed>
     */
    private static function choice(string $name, string $description): array
    {
        return [
            'enum' => [GalleryControlRepository::AUTO, ...range(...GalleryControlRepository::boundedRange($name))],
            'description' => $description,
        ];
    }
}
