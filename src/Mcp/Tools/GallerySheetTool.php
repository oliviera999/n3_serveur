<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Config\GalleryConfig;
use App\Mcp\McpConfig;
use App\Mcp\McpContext;
use App\Mcp\Support\GalleryReader;
use App\Mcp\Support\PhotoDecoder;
use App\Mcp\Support\PhotoSampler;
use App\Mcp\Support\PhotoSheet;
use App\Mcp\Support\TimeBudget;
use App\Mcp\Support\TimeWindow;
use App\Mcp\ToolException;
use App\Mcp\ToolResult;

/**
 * `iot_gallery_sheet` — 2 à 12 photos sur une seule image, date et heure sur chaque vignette.
 *
 * @phpstan-import-type Entry from PhotoSampler
 */
final class GallerySheetTool extends AbstractTool
{
    private const MIN_PHOTOS = 2;
    private const MAX_PHOTOS = 12;
    private const DEFAULT_SAMPLES = 9;

    public function __construct(
        McpConfig $config,
        private GalleryReader $gallery,
        private PhotoDecoder $decoder,
        private PhotoSheet $sheet,
        private TimeBudget $budget,
    ) {
        parent::__construct($config);
    }

    public function name(): string
    {
        return 'iot_gallery_sheet';
    }

    public function title(): string
    {
        return 'Planche de photos d\'une galerie';
    }

    public function description(): string
    {
        return 'Réunit 2 à 12 photos d\'une galerie en UNE seule image (JPEG de 1200 px et 900 ko au plus), avec un numéro, la date '
            . 'et l\'heure sur chaque vignette : pour comparer d\'un coup d\'œil une journée, ou un avant / après. Donner soit '
            . '« filenames » (noms obtenus par iot_gallery_list ou iot_gallery_quality, ordre conservé), soit une période '
            . '(from / to), dont les photos sont choisies à des heures variées. Les vignettes montrent la photo d\'origine, ou '
            . 'la version retouchée par le site s\'il ne reste qu\'elle (source: normalized). Au bout de 20 s, la planche est '
            . 'rendue incomplète et le signale (partial: true). Lecture seule.';
    }

    public function inputSchema(): array
    {
        return $this->objectSchema(array_merge(
            [
                'slug' => [
                    'type' => 'string',
                    'enum' => GalleryConfig::getAllowedSlugs(),
                    'description' => 'Galerie : ffp3 (aquaponie), n3pp (serre), msp1 (potager).',
                ],
                'filenames' => [
                    'type' => 'array',
                    'minItems' => self::MIN_PHOTOS,
                    'maxItems' => self::MAX_PHOTOS,
                    'uniqueItems' => true,
                    'items' => ['type' => 'string', 'maxLength' => 120, 'pattern' => '^[a-zA-Z0-9_.-]+\.(jpg|jpeg|JPG|JPEG)$'],
                    'description' => 'Noms exacts des photos (2 à 12). Ne pas combiner avec from, to ou samples.',
                ],
            ],
            $this->windowProperties('24 h avant la fin'),
            [
                'samples' => [
                    'type' => 'integer',
                    'minimum' => self::MIN_PHOTOS,
                    'maximum' => self::MAX_PHOTOS,
                    'description' => 'Nombre de photos à choisir dans la période (défaut : ' . self::DEFAULT_SAMPLES . ').',
                ],
            ]
        ), ['slug']);
    }

    public function call(array $arguments, McpContext $context): ToolResult
    {
        $budget = $this->budget->start();
        $slug = (string) $arguments['slug'];
        $names = $arguments['filenames'] ?? null;
        if ($names !== null && (isset($arguments['from']) || isset($arguments['to']) || isset($arguments['samples']))) {
            throw new ToolException('Donnez soit « filenames », soit une période (from, to, samples), pas les deux.', 'invalid_arguments');
        }
        $window = $names === null ? TimeWindow::parse(
            isset($arguments['from']) ? (string) $arguments['from'] : null,
            isset($arguments['to']) ? (string) $arguments['to'] : null
        ) : null;
        if (!$this->decoder->isAvailable()) {
            throw new ToolException('Planche impossible : le serveur ne sait pas lire les images (extension PHP « GD » absente).', 'gd_unavailable');
        }

        $entries = $this->gallery->entries($slug);
        $head = ['slug' => $slug, 'label' => GalleryConfig::getLabel($slug)];
        if ($window !== null) {
            $available = PhotoSampler::within($entries, $window->from->getTimestamp(), $window->to->getTimestamp());
            $selection = PhotoSampler::spread($available, (int) ($arguments['samples'] ?? self::DEFAULT_SAMPLES));
            $head += ['window' => $window->describe(), 'available' => count($available)];
        } else {
            $selection = self::named($entries, array_values((array) $names), $slug);
        }
        if ($selection === []) {
            return ToolResult::json($head + ['photos' => [], 'image' => null, 'partial' => false, 'note' => 'Aucune photo sur cette période.']);
        }

        $files = array_map(fn (array $entry): ?array => $this->gallery->measurable($slug, $entry['name']), $selection);
        $cells = array_map(static fn (array $entry, ?array $file, int $i): array => [
            'path' => $file['path'] ?? null,
            'label' => ($i + 1) . '  ' . date('d/m/Y H:i', $entry['ts']),
        ], $selection, $files, array_keys($selection));
        $sheet = $this->sheet->compose($cells, $budget);
        if (count($sheet['errors']) + count($sheet['skipped']) === count($selection)) {
            throw new ToolException('Aucune des photos demandées n\'est lisible.', 'image_unavailable');
        }
        $jpeg = GalleryReader::toJpeg($sheet['image']);
        if ($jpeg === null) {
            throw new ToolException('La planche dépasse la taille autorisée : demandez moins de photos.', 'image_unavailable');
        }

        $photos = [];
        foreach ($selection as $i => $entry) {
            $photos[] = [
                'position' => $i + 1,
                'filename' => $entry['name'],
                'taken_at' => date('Y-m-d H:i:s', $entry['ts']),
                'source' => $files[$i]['source'] ?? null,
                'error' => $sheet['errors'][$i] ?? (in_array($i, $sheet['skipped'], true) ? 'non lue : temps imparti écoulé' : null),
            ];
        }

        return ToolResult::json($head + [
            'photos' => $photos,
            'image' => ['width' => imagesx($sheet['image']), 'height' => imagesy($sheet['image']), 'bytes' => strlen($jpeg)],
            'partial' => $sheet['skipped'] !== [],
            'note' => $sheet['skipped'] !== []
                ? sprintf('Temps imparti écoulé : %d vignette(s) manquante(s) sur %d.', count($sheet['skipped']), count($selection))
                : null,
        ])->withImage(base64_encode($jpeg), 'image/jpeg');
    }

    /**
     * @param list<Entry> $entries
     * @param list<mixed> $names
     * @return list<Entry> dans l'ordre demandé
     */
    private static function named(array $entries, array $names, string $slug): array
    {
        $byName = array_column($entries, null, 'name');
        $selection = [];
        $missing = [];
        foreach ($names as $name) {
            if (isset($byName[(string) $name])) {
                $selection[] = $byName[(string) $name];
            } else {
                $missing[] = (string) $name;
            }
        }
        if ($missing !== []) {
            throw new ToolException('Photo(s) introuvable(s) dans la galerie ' . $slug . ' : ' . implode(', ', $missing), 'not_found');
        }

        return $selection;
    }
}
