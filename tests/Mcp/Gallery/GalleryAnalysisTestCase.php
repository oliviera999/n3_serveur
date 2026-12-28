<?php

declare(strict_types=1);

namespace Tests\Mcp\Gallery;

use App\Mcp\Journal\SiteJournal;
use App\Mcp\McpContext;
use App\Mcp\McpServer;
use App\Mcp\Support\GalleryReader;
use App\Mcp\Support\PhotoDecoder;
use App\Mcp\Support\PhotoSheet;
use App\Mcp\Support\ReadOnlyTransaction;
use App\Mcp\Support\TimeBudget;
use App\Mcp\ToolRegistry;
use App\Mcp\Tools\GalleryQualityTool;
use App\Mcp\Tools\GallerySheetTool;
use App\Repository\SiteJournalRepository;
use App\Service\GalleryNormalizedStore;
use App\Service\GalleryNormalizeService;
use App\Service\LogService;
use PDO;
use PHPUnit\Framework\TestCase;
use Tests\Support\McpSqliteFixture;

/**
 * Galerie temporaire d'images de synthèse et serveur MCP réel limité aux deux outils d'analyse.
 */
abstract class GalleryAnalysisTestCase extends TestCase
{
    /** Couleur des zones sombres reproduisant les rapports relevés sur les vraies caméras. */
    protected const SHADE_N3PP = [51, 70, 18];
    protected const SHADE_FFP3 = [32, 70, 18];
    protected const SUN_N3PP = [63, 60, 48];
    protected const SUN_MSP1 = [61, 70, 53];
    protected const NIGHT = [12, 14, 13];

    protected PDO $pdo;
    protected string $root;

    protected function setUp(): void
    {
        if (!function_exists('imagecreatetruecolor')) {
            self::markTestSkipped('GD indisponible');
        }
        $this->pdo = McpSqliteFixture::pdo();
        $this->root = sys_get_temp_dir() . '/mcp-gallery-' . bin2hex(random_bytes(4));
        foreach (['ffp3', 'n3pp', 'msp1'] as $slug) {
            mkdir($this->root . '/uploads/' . $slug, 0777, true);
            $_ENV['GALLERY_' . strtoupper($slug) . '_DIR'] = 'uploads/' . $slug;
        }
    }

    protected function tearDown(): void
    {
        if (isset($this->root)) {
            exec('rm -rf ' . escapeshellarg($this->root));
        }
    }

    /**
     * Scène : 60 % de la largeur en zone sombre colorée ; à droite, gris clair puis blanc et noir.
     * Une scène de nuit est uniformément sombre.
     *
     * @param array{0: int, 1: int, 2: int} $dark
     */
    protected static function scene(array $dark, int $width = 640, int $height = 480): \GdImage
    {
        $image = imagecreatetruecolor($width, $height);
        self::assertNotFalse($image);
        imagefill($image, 0, 0, (int) imagecolorallocate($image, ...$dark));
        if ($dark !== self::NIGHT) {
            $left = (int) ($width * 0.6);
            $middle = (int) ($width * 0.8);
            $half = intdiv($height, 2);
            imagefilledrectangle($image, $left, 0, $width, $height, (int) imagecolorallocate($image, 150, 150, 150));
            imagefilledrectangle($image, $middle, 0, $width, $half - 1, (int) imagecolorallocate($image, 255, 255, 255));
            imagefilledrectangle($image, $middle, $half, $width, $height, (int) imagecolorallocate($image, 0, 0, 0));
        }

        return $image;
    }

    /**
     * @param array{0: int, 1: int, 2: int} $dark
     * @return string nom du fichier créé
     */
    protected function photo(string $slug, string $when, array $dark = self::SUN_N3PP, int $width = 640, int $height = 480): string
    {
        // Nom au format du site : « <compteur>_AAAA-MM-JJ_HH-MM-SS_<aléa>.jpg ».
        $name = '0000000001_' . str_replace([' ', ':'], ['_', '-'], $when) . '_a.jpg';
        imagejpeg(self::scene($dark, $width, $height), $this->path($slug, $name), 92);

        return $name;
    }

    protected function path(string $slug, string $name): string
    {
        return $this->root . '/uploads/' . $slug . '/' . $name;
    }

    /** Simule la purge de l'original : la copie retouchée a pris sa place. */
    protected function markPurged(string $slug, string $name): void
    {
        $store = new GalleryNormalizedStore($this->root);
        $store->ensureDir($slug);
        file_put_contents($store->donePath($slug, $name), '{}');
    }

    protected function journal(): SiteJournal
    {
        return new SiteJournal(new SiteJournalRepository($this->pdo), $this->createMock(LogService::class));
    }

    /** Horloge qui avance de $step secondes à chaque lecture. */
    protected static function tickingBudget(float $step): TimeBudget
    {
        $now = 0.0;

        return new TimeBudget(TimeBudget::DEFAULT_SECONDS, static function () use (&$now, $step): float {
            return $now += $step;
        });
    }

    /**
     * @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    protected function call(string $tool, array $arguments, ?TimeBudget $budget = null, ?PhotoDecoder $decoder = null): array
    {
        $config = McpSqliteFixture::config();
        $log = $this->createMock(LogService::class);
        $gallery = new GalleryReader($this->root);
        $decoder ??= new PhotoDecoder();
        $budget ??= new TimeBudget();
        $server = new McpServer(new ToolRegistry([
            new GalleryQualityTool($config, $gallery, $decoder, new GalleryNormalizeService($log), $this->journal(), $budget),
            new GallerySheetTool($config, $gallery, $decoder, new PhotoSheet($decoder), $budget),
        ], $config), new ReadOnlyTransaction($this->pdo), $log, $config);

        // Simple lecteur, sans droit de pilotage.
        return $server->handle([
            'jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call',
            'params' => ['name' => $tool, 'arguments' => $arguments],
        ], new McpContext(1, 'reader', 'reader', ['iot.read'], 'client-test'))['result'] ?? [];
    }

    /**
     * @param array<string, mixed> $result
     * @return array<string, mixed>
     */
    protected static function data(array $result): array
    {
        self::assertFalse($result['isError'] ?? true, (string) ($result['content'][0]['text'] ?? 'pas de résultat'));

        return json_decode($result['content'][0]['text'], true);
    }

    /**
     * @param array<string, mixed> $result
     */
    protected static function assertToolError(string $code, array $result): void
    {
        self::assertTrue($result['isError'] ?? false);
        self::assertSame($code, json_decode($result['content'][0]['text'], true)['code'] ?? null, $result['content'][0]['text']);
    }

    /**
     * Argument rejeté par le schéma, avant l'outil : erreur explicite, sans image ni donnée.
     *
     * @param array<string, mixed> $result
     */
    protected static function assertRefused(array $result): void
    {
        self::assertTrue($result['isError'] ?? false, json_encode($result) ?: '');
        self::assertStringContainsString('arguments', $result['content'][0]['text']);
        self::assertCount(1, $result['content']);
    }

    /** @return list<string> */
    protected function filesOnDisk(): array
    {
        $files = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->root, \FilesystemIterator::SKIP_DOTS)) as $file) {
            $files[] = $file->getPathname() . ':' . $file->getSize() . ':' . $file->getMTime();
        }
        sort($files);

        return $files;
    }
}
