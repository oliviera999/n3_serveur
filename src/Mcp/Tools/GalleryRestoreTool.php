<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Config\GalleryConfig;
use App\Mcp\Journal\SiteJournal;
use App\Mcp\McpConfig;
use App\Mcp\McpContext;
use App\Mcp\ToolException;
use App\Mcp\ToolResult;
use App\Service\ControlAuditLogger;
use App\Service\GalleryTrashService;

/**
 * `iot_gallery_restore` — sort de la corbeille 1 à 50 photos nommées. Pas de code : réversible, et
 * une photo existante n'est jamais remplacée ({@see GalleryTrashService::restore()}).
 */
final class GalleryRestoreTool extends AdminWriteTool
{
    private const MAX_FILES = 50;
    private const MOVE_FAILED = 'move_failed';

    private const EFFECTIVE = 'Immédiat : les photos restaurées sont de nouveau dans la galerie.';

    private const REASONS = [
        GalleryTrashService::BLOCKED_NOT_IN_TRASH => 'Absente de la corbeille de cette galerie.',
        GalleryTrashService::BLOCKED_ALREADY_IN_GALLERY => 'Une photo du même nom est déjà dans la galerie : rien n\'a été remplacé, celle-ci reste en corbeille.',
        GalleryTrashService::BLOCKED_UNKNOWN_GALLERY => 'Galerie d\'origine inconnue.',
        self::MOVE_FAILED => 'Le serveur n\'a pas pu déplacer le fichier (voir les journaux).',
    ];

    public function __construct(
        McpConfig $config,
        ControlAuditLogger $audit,
        SiteJournal $journal,
        private GalleryTrashService $trash,
    ) {
        parent::__construct($config, $audit, $journal);
    }

    public function name(): string
    {
        return 'iot_gallery_restore';
    }

    public function title(): string
    {
        return 'Restaurer des photos de la corbeille';
    }

    public function description(): string
    {
        return 'ADMIN — remet dans une galerie 1 à 50 photos qui sont dans sa corbeille, désignées par leur nom exact '
            . '(liste : iot_gallery_list avec trash: true). N\'écrase jamais une photo existante. La réponse donne les photos '
            . 'restaurées et, pour chaque échec, la raison ; un échec n\'empêche pas les autres. dry_run indique lesquelles sont '
            . 'en corbeille et peuvent être restaurées.';
    }

    public function inputSchema(): array
    {
        return $this->objectSchema([
            'slug' => [
                'type' => 'string',
                'enum' => GalleryConfig::getAllowedSlugs(),
                'description' => 'Galerie : ffp3 (aquaponie), n3pp (serre), msp1 (potager).',
            ],
            'filenames' => [
                'type' => 'array',
                'items' => ['type' => 'string', 'minLength' => 5, 'maxLength' => 200],
                'minItems' => 1,
                'maxItems' => self::MAX_FILES,
                'uniqueItems' => true,
                'description' => 'Noms exacts des photos, sans dossier.',
            ],
        ] + $this->writeProperties(), ['slug', 'filenames', 'reason']);
    }

    protected function isFlagEnabled(): bool
    {
        return $this->config->isSiteAdminEnabled();
    }

    public function call(array $arguments, McpContext $context): ToolResult
    {
        AdminGuard::assertAdmin($context);
        $slug = (string) $arguments['slug'];
        $filenames = self::filenames($arguments['filenames'] ?? null);
        $reason = (string) $arguments['reason'];

        if (!empty($arguments['dry_run'])) {
            $restorable = [];
            $failed = [];
            foreach ($filenames as $name) {
                $blocker = $this->trash->restoreBlocker($slug, $name);
                if ($blocker === null) {
                    $restorable[] = $name;
                } else {
                    $failed[] = self::failure($name, $blocker);
                }
            }
            $count = count($this->trash->listTrashed($slug));

            return $this->preview(
                ['in_trash' => $count],
                ['in_trash' => $count - count($restorable)],
                self::EFFECTIVE,
                ['slug' => $slug, 'restorable' => $restorable, 'failed' => $failed]
            );
        }

        $before = count($this->trash->listTrashed($slug));
        $restored = [];
        $failed = [];
        foreach ($filenames as $name) {
            $blocker = $this->trash->restoreBlocker($slug, $name);
            if ($blocker === null) {
                try {
                    $blocker = $this->trash->restore($slug, $name) ? null : self::MOVE_FAILED;
                } catch (\Throwable) {
                    // Le bilan doit rester exact pour les photos déjà traitées.
                    $blocker = self::MOVE_FAILED;
                }
            }
            if ($blocker === null) {
                $restored[] = $name;
            } else {
                $failed[] = self::failure($name, $blocker);
            }
        }

        $this->auditAction(
            $context,
            'gallery',
            'restore',
            ['slug' => $slug, 'restored' => $restored, 'failed' => $failed, 'motif' => $reason],
            $failed === [],
            match (true) {
                $failed === [] => null,
                $restored === [] => 'none',
                default => 'partial',
            }
        );
        $response = [
            'dry_run' => false,
            'applied' => $restored !== [],
            'slug' => $slug,
            'before' => ['in_trash' => $before],
            'after' => ['in_trash' => count($this->trash->listTrashed($slug))],
            'effective' => $restored === [] ? 'Aucune photo restaurée.' : self::EFFECTIVE,
            'restored' => $restored,
            'failed' => $failed,
        ];
        if ($restored !== []) {
            $response['journaled'] = $this->journal->recordSetting(
                $context,
                'cam-' . $slug,
                'gallery restore — ' . count($restored) . ' photo(s) sortie(s) de la corbeille (' . $reason . ')'
            );
        }

        return ToolResult::json($response);
    }

    /**
     * Tout est vérifié avant le premier déplacement : un seul nom douteux refuse l'appel entier.
     *
     * @return list<string>
     */
    private static function filenames(mixed $value): array
    {
        $names = is_array($value) ? array_values(array_unique(array_map('strval', $value))) : [];
        if ($names === [] || count($names) > self::MAX_FILES) {
            throw new ToolException('1 à ' . self::MAX_FILES . ' noms de photos requis.', 'invalid_arguments');
        }
        foreach ($names as $name) {
            if (!GalleryTrashService::isValidFilename($name)) {
                throw new ToolException(
                    'Nom de photo invalide : « ' . mb_substr($name, 0, 80) . ' ». Donner le nom exact d\'un fichier .jpg, sans dossier.',
                    'invalid_arguments'
                );
            }
        }

        return $names;
    }

    /**
     * @return array{filename: string, reason: string, message: string}
     */
    private static function failure(string $name, string $reason): array
    {
        return ['filename' => $name, 'reason' => $reason, 'message' => self::REASONS[$reason]];
    }
}
