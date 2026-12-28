<?php

declare(strict_types=1);

namespace App\Mcp\Support;

use App\Config\GalleryConfig;
use App\Config\Paths;
use App\Service\GalleryNormalizedStore;
use App\Util\GalleryTimestamp;

/**
 * Lecture des galeries photo pour le connecteur MCP (aucune écriture, aucune suppression).
 *
 * Même résolution de dossier que les pages galerie ({@see GalleryConfig::resolveUploadDir()}),
 * même tri (date de capture issue du nom, sinon mtime), copie normalisée servie si elle existe.
 * Les noms de fichiers sont filtrés par motif strict (pas de traversée de chemin).
 */
final class GalleryReader
{
    public const MAX_IMAGE_EDGE = 800;
    public const MAX_IMAGE_BYTES = 900_000;
    private const FILENAME_PATTERN = '/^[a-zA-Z0-9_.-]+\.(jpg|jpeg)$/i';

    /** Heure écrite par les caméras dans le nom des photos : heure marocaine fixe (firmware, NTP_TZ_STRING). */
    private const CAMERA_TZ = '+01:00';

    private GalleryNormalizedStore $store;
    private string $projectRoot;

    public function __construct(?string $projectRoot = null)
    {
        $this->store = new GalleryNormalizedStore($projectRoot);
        $this->projectRoot = rtrim($projectRoot ?? Paths::getProjectRoot(), '/');
    }

    /**
     * Photos de la galerie, de la plus récente à la plus ancienne.
     *
     * @return list<array{name: string, ts: int}>
     */
    public function entries(string $slug): array
    {
        if (!GalleryConfig::isValidSlug($slug)) {
            throw new \InvalidArgumentException('Galerie inconnue : ' . $slug);
        }
        $dir = $this->store->galleryDir($slug);
        if (!is_dir($dir)) {
            return [];
        }
        $entries = [];
        foreach (scandir($dir) ?: [] as $name) {
            if (preg_match(self::FILENAME_PATTERN, $name) !== 1 || !is_file($dir . '/' . $name)) {
                continue;
            }
            $entries[] = ['name' => $name, 'ts' => GalleryTimestamp::fromFile($dir . '/' . $name, $name)->getTimestamp()];
        }
        usort($entries, static fn (array $a, array $b): int => [$b['ts'], $b['name']] <=> [$a['ts'], $a['name']]);

        return $entries;
    }

    /**
     * Dates de capture récentes d'une galerie, sans les photos elles-mêmes : UNE énumération du dossier,
     * date lue dans le nom (le fichier n'est interrogé que si son nom n'en porte pas). Les photos reçues
     * puis mises en corbeille (trop sombres, trop claires) comptent dans `since` : la caméra les a prises. Prévu pour des
     * galeries de plus de 20 000 photos.
     *
     * @return array{last: int|null, since: list<int>, trashed: int} dernière photo de la galerie, dates ≥ $sinceTs par
     *     ordre croissant, et combien d'entre elles sont en corbeille
     */
    public function captureTimes(string $slug, int $sinceTs): array
    {
        if (!GalleryConfig::isValidSlug($slug)) {
            throw new \InvalidArgumentException('Galerie inconnue : ' . $slug);
        }
        $times = $this->captureTimesIn($this->store->galleryDir($slug));
        $isRecent = static fn (int $ts): bool => $ts >= $sinceTs;
        $trashed = array_filter($this->captureTimesIn($this->projectRoot . '/uploads/trash/' . $slug), $isRecent);
        $since = [...array_filter($times, $isRecent), ...$trashed];
        sort($since);

        return ['last' => $times === [] ? null : max($times), 'since' => $since, 'trashed' => count($trashed)];
    }

    /**
     * @return list<int>
     */
    private function captureTimesIn(string $dir): array
    {
        $times = [];
        foreach (is_dir($dir) ? (scandir($dir) ?: []) : [] as $name) {
            if (preg_match(self::FILENAME_PATTERN, $name) !== 1) {
                continue;
            }
            $date = GalleryTimestamp::fromFile($dir . '/' . $name, $name);
            // Nom à compteur = heure écrite par la caméra, en heure marocaine fixe ; sinon heure du serveur.
            $times[] = preg_match('/^\d+_\d{4}-/', $name) === 1
                ? (new \DateTimeImmutable($date->format('Y-m-d H:i:s'), new \DateTimeZone(self::CAMERA_TZ)))->getTimestamp()
                : $date->getTimestamp();
        }

        return $times;
    }

    /**
     * Chemin servi pour une photo (copie normalisée courante sinon original), ou null.
     */
    public function displayPath(string $slug, string $filename): ?string
    {
        if (!GalleryConfig::isValidSlug($slug) || preg_match(self::FILENAME_PATTERN, $filename) !== 1) {
            return null;
        }
        $original = $this->store->originalPath($slug, $filename);
        if (!is_file($original)) {
            return null;
        }
        if ($this->store->hasCurrentCopy($slug, $filename) && is_readable($this->store->copyPath($slug, $filename))) {
            return $this->store->copyPath($slug, $filename);
        }

        return $original;
    }

    public function isNormalized(string $slug, string $filename): bool
    {
        return $this->store->hasCurrentCopy($slug, $filename);
    }

    /**
     * Fichier à mesurer : l'original, jamais la copie normalisée affichée par le site (elle atténue
     * justement les écarts de luminosité et de couleur). Une fois l'original purgé, c'est sa copie
     * normalisée qui a pris sa place sous le même nom : `source` le signale.
     *
     * @return array{path: string, source: 'original'|'normalized'}|null
     */
    public function measurable(string $slug, string $filename): ?array
    {
        if (!GalleryConfig::isValidSlug($slug) || preg_match(self::FILENAME_PATTERN, $filename) !== 1) {
            return null;
        }
        $path = $this->store->originalPath($slug, $filename);

        return is_file($path)
            ? ['path' => $path, 'source' => $this->store->isPurged($slug, $filename) ? 'normalized' : 'original']
            : null;
    }

    /**
     * JPEG redimensionné (plus grand côté ≤ $maxEdge, < MAX_IMAGE_BYTES) encodé en base64.
     *
     * @return array{data: string, mime: string, width: int, height: int, bytes: int, resized: bool}|null
     */
    public function encodeForModel(string $path, int $maxEdge = self::MAX_IMAGE_EDGE): ?array
    {
        $raw = @file_get_contents($path);
        if ($raw === false || $raw === '') {
            return null;
        }
        $size = @getimagesizefromstring($raw);
        $width = is_array($size) ? (int) $size[0] : 0;
        $height = is_array($size) ? (int) $size[1] : 0;

        if (!function_exists('imagecreatefromstring')) {
            // Sans GD : original uniquement s'il est déjà assez léger.
            return strlen($raw) <= self::MAX_IMAGE_BYTES
                ? ['data' => base64_encode($raw), 'mime' => 'image/jpeg', 'width' => $width, 'height' => $height, 'bytes' => strlen($raw), 'resized' => false]
                : null;
        }

        $image = @imagecreatefromstring($raw);
        if ($image === false) {
            return null;
        }
        $srcW = imagesx($image);
        $srcH = imagesy($image);
        $ratio = min(1.0, $maxEdge / max(1, max($srcW, $srcH)));
        $dstW = max(1, (int) round($srcW * $ratio));
        $dstH = max(1, (int) round($srcH * $ratio));
        $target = $image;
        if ($ratio < 1.0) {
            $resized = imagecreatetruecolor($dstW, $dstH);
            if ($resized === false) {
                return null;
            }
            imagecopyresampled($resized, $image, 0, 0, 0, 0, $dstW, $dstH, $srcW, $srcH);
            $target = $resized;
        }

        $jpeg = self::toJpeg($target);
        if ($jpeg === null) {
            return null;
        }

        return [
            'data' => base64_encode($jpeg),
            'mime' => 'image/jpeg',
            'width' => $dstW,
            'height' => $dstH,
            'bytes' => strlen($jpeg),
            'resized' => $ratio < 1.0,
        ];
    }

    /**
     * JPEG sous {@see MAX_IMAGE_BYTES}, en baissant la qualité au besoin ; null si impossible.
     */
    public static function toJpeg(\GdImage $image): ?string
    {
        foreach ([82, 70, 55, 40] as $quality) {
            ob_start();
            imagejpeg($image, null, $quality);
            $jpeg = (string) ob_get_clean();
            if ($jpeg !== '' && strlen($jpeg) <= self::MAX_IMAGE_BYTES) {
                return $jpeg;
            }
        }

        return null;
    }
}
