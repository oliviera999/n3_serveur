<?php

declare(strict_types=1);

namespace App\Mcp\Support;

/**
 * Planche de vignettes légendées (numéro, date, heure) en une seule image, en mémoire uniquement.
 */
final class PhotoSheet
{
    public const MAX_EDGE = 1200;

    private const LABEL_HEIGHT = 20;
    private const GAP = 4;
    /** Police intégrée à GD (9 px par caractère, sans accents) : aucun fichier de police requis. */
    private const FONT = 5;

    public function __construct(private PhotoDecoder $decoder)
    {
    }

    /**
     * Une case par photo, dans l'ordre reçu. Une photo illisible ou non traitée faute de temps laisse une
     * case vide légendée.
     *
     * @param non-empty-list<array{path: string|null, label: string}> $photos
     * @return array{image: \GdImage, errors: array<int, string>, skipped: list<int>} positions dans $photos
     */
    public function compose(array $photos, TimeBudget $budget): array
    {
        [$columns, $rows, $cellWidth, $cellHeight] = self::layout(count($photos));
        $sheet = imagecreatetruecolor(
            max(1, $columns * $cellWidth + ($columns - 1) * self::GAP),
            max(1, $rows * ($cellHeight + self::LABEL_HEIGHT) + ($rows - 1) * self::GAP)
        );
        if ($sheet === false) {
            throw new \RuntimeException('Création de la planche impossible.');
        }
        $white = (int) imagecolorallocate($sheet, 255, 255, 255);
        $black = (int) imagecolorallocate($sheet, 0, 0, 0);
        $grey = (int) imagecolorallocate($sheet, 225, 225, 225);
        imagefill($sheet, 0, 0, $white);

        $errors = [];
        $skipped = [];
        foreach ($photos as $i => $photo) {
            $x = ($i % $columns) * ($cellWidth + self::GAP);
            $y = intdiv($i, $columns) * ($cellHeight + self::LABEL_HEIGHT + self::GAP);
            $label = $photo['label'];
            imagefilledrectangle($sheet, $x, $y + self::LABEL_HEIGHT, $x + $cellWidth - 1, $y + self::LABEL_HEIGHT + $cellHeight - 1, $grey);
            if ($i > 0 && $budget->isSpent()) {
                $skipped[] = $i;
                $label .= ' - non lue';
            } else {
                $image = $photo['path'] === null ? 'fichier introuvable' : $this->decoder->read($photo['path'], $cellWidth, $cellHeight);
                if (is_string($image)) {
                    $errors[$i] = $image;
                    $label .= ' - illisible';
                } else {
                    $width = imagesx($image);
                    $height = imagesy($image);
                    imagecopy(
                        $sheet,
                        $image,
                        $x + intdiv($cellWidth - $width, 2),
                        $y + self::LABEL_HEIGHT + intdiv($cellHeight - $height, 2),
                        0,
                        0,
                        $width,
                        $height
                    );
                }
                unset($image);
            }
            imagestring($sheet, self::FONT, $x + 4, $y + 2, $label, $black);
        }

        return ['image' => $sheet, 'errors' => $errors, 'skipped' => $skipped];
    }

    /**
     * Grille donnant les plus grandes vignettes 4:3 dans {@see MAX_EDGE} × {@see MAX_EDGE}.
     *
     * @return array{0: int, 1: int, 2: int, 3: int} colonnes, lignes, largeur et hauteur d'une vignette
     */
    private static function layout(int $count): array
    {
        $best = [1, $count, 0, 0];
        for ($columns = 1; $columns <= $count; $columns++) {
            $rows = (int) ceil($count / $columns);
            $maxWidth = intdiv(self::MAX_EDGE - ($columns - 1) * self::GAP, $columns);
            $maxHeight = intdiv(self::MAX_EDGE - ($rows - 1) * self::GAP, $rows) - self::LABEL_HEIGHT;
            $width = min($maxWidth, intdiv($maxHeight * 4, 3));
            if ($width > $best[2]) {
                $best = [$columns, $rows, $width, intdiv($width * 3, 4)];
            }
        }

        return $best;
    }
}
