<?php

declare(strict_types=1);

namespace App\Mcp\Support;

/**
 * Lecture d'une photo de galerie en petite image, sans rien écrire.
 *
 * Une seule grande image en mémoire à la fois : ~8 Mo pour 1600×1200, et les dimensions sont lues
 * AVANT le décodage pour refuser une image démesurée ({@see MAX_PIXELS} ≈ 24 Mo).
 */
final class PhotoDecoder
{
    private const MAX_PIXELS = 6_000_000;
    private const MAX_FILE_BYTES = 10_000_000;

    private bool $available;

    /**
     * @param bool|null $available null = selon la présence de l'extension GD (forcé par les tests)
     */
    public function __construct(?bool $available = null)
    {
        $this->available = $available ?? function_exists('imagecreatefromstring');
    }

    public function isAvailable(): bool
    {
        return $this->available;
    }

    /**
     * Image tenant dans $maxWidth × $maxHeight (jamais agrandie), ou la raison de l'échec.
     */
    public function read(string $path, int $maxWidth, int $maxHeight): \GdImage|string
    {
        $bytes = @filesize($path);
        if ($bytes === false || $bytes === 0) {
            return 'fichier vide ou introuvable';
        }
        if ($bytes > self::MAX_FILE_BYTES) {
            return 'fichier trop lourd';
        }
        $raw = @file_get_contents($path);
        $size = $raw === false ? false : @getimagesizefromstring($raw);
        if ($raw === false || $size === false || $size[2] !== IMAGETYPE_JPEG || $size[0] < 1 || $size[1] < 1) {
            return 'fichier illisible';
        }
        [$width, $height] = $size;
        if ($width * $height > self::MAX_PIXELS) {
            return 'image trop grande';
        }
        // GD complète en gris une photo coupée pendant l'envoi : ses mesures seraient fausses.
        // Le marqueur de fin (FF D9) doit donc suivre le dernier début de données (FF DA).
        if ((int) strrpos($raw, "\xFF\xD9") <= (int) strrpos($raw, "\xFF\xDA")) {
            return 'photo incomplète (fichier tronqué)';
        }
        $image = @imagecreatefromstring($raw);
        unset($raw);
        if ($image === false) {
            return 'fichier illisible';
        }
        $ratio = min(1.0, $maxWidth / $width, $maxHeight / $height);
        if ($ratio >= 1.0) {
            return $image;
        }
        $targetWidth = max(1, (int) round($width * $ratio));
        $targetHeight = max(1, (int) round($height * $ratio));
        $small = imagecreatetruecolor($targetWidth, $targetHeight);
        if ($small === false) {
            return 'mémoire insuffisante';
        }
        imagecopyresampled($small, $image, 0, 0, 0, 0, $targetWidth, $targetHeight, $width, $height);

        return $small;
    }
}
