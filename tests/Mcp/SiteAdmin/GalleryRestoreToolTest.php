<?php

declare(strict_types=1);

namespace Tests\Mcp\SiteAdmin;

use App\Config\Paths;
use App\Mcp\McpConfig;
use App\Mcp\Support\GalleryReader;
use App\Mcp\Tool;
use App\Mcp\Tools\GalleryListTool;
use App\Mcp\Tools\GalleryRestoreTool;
use App\Service\GalleryTrashService;
use App\Service\LogService;

/**
 * `iot_gallery_restore` et l'option `trash` de `iot_gallery_list`, sur de vrais fichiers.
 */
final class GalleryRestoreToolTest extends SiteAdminToolTestCase
{
    private const NAME = 'iot_gallery_restore';
    private const A = '2026-12-01_10-00-00_a.jpg';
    private const B = '2026-12-02_10-00-00_b.jpg';
    private const C = '2026-12-03_10-00-00_c.jpg';

    private string $root;
    private string $previousRoot;
    /** @var array<string, mixed> */
    private array $previousEnv;
    private bool $listTool = false;
    private GalleryTrashService $trash;

    protected function setUp(): void
    {
        parent::setUp();
        $this->previousEnv = $_ENV;
        unset($_ENV['GALLERY_MSP1_DIR'], $_ENV['GALLERY_N3PP_DIR'], $_ENV['GALLERY_FFP3_DIR']);
        $this->root = sys_get_temp_dir() . '/gallery_restore_' . bin2hex(random_bytes(6));
        mkdir($this->root . '/uploads/msp1', 0755, true);
        mkdir($this->root . '/uploads/n3pp', 0755, true);
        $this->previousRoot = Paths::getProjectRoot();
        Paths::setProjectRoot($this->root);
        $this->trash = new GalleryTrashService($this->createMock(LogService::class));
        foreach ([self::A, self::B, self::C] as $name) {
            file_put_contents($this->gallery($name), 'contenu ' . $name);
        }
        $this->trash->moveToTrash('msp1', self::A, 'trop sombre');
        $this->trash->moveToTrash('msp1', self::B, 'mcp:demande de quelquun@example.test');
    }

    protected function tearDown(): void
    {
        Paths::setProjectRoot($this->previousRoot);
        $_ENV = $this->previousEnv;
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->root, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST) as $file) {
            $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }
        rmdir($this->root);
        parent::tearDown();
    }

    protected function tool(McpConfig $config): Tool
    {
        return $this->listTool
            ? new GalleryListTool($config, new GalleryReader($this->root), $this->trash)
            : new GalleryRestoreTool($config, $this->auditLogger(), $this->journal(), $this->trash);
    }

    private function gallery(string $name): string
    {
        return $this->root . '/uploads/msp1/' . $name;
    }

    private function trashed(string $name): string
    {
        return $this->root . '/uploads/trash/msp1/' . $name;
    }

    /** @return array<string, string> chemin relatif => contenu */
    private function files(): array
    {
        $files = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->root, \FilesystemIterator::SKIP_DOTS)) as $file) {
            $files[substr($file->getPathname(), strlen($this->root))] = (string) file_get_contents($file->getPathname());
        }
        ksort($files);

        return $files;
    }

    public function testInvisibleAndRefusedWithoutFlagOrAdminRole(): void
    {
        $this->assertAdminAndFlagOnly(self::NAME, ['slug' => 'msp1', 'filenames' => [self::A], 'reason' => 'essai de droits'], $this->files(...));
    }

    public function testRestoresNamedPhotosWithoutCode(): void
    {
        $result = $this->callTool(self::NAME, ['slug' => 'msp1', 'filenames' => [self::A, self::B], 'reason' => 'tri trop sévère']);

        self::assertTrue($result['applied'], json_encode($result));
        self::assertSame([self::A, self::B], $result['restored']);
        self::assertSame([], $result['failed']);
        self::assertSame([['in_trash' => 2], ['in_trash' => 0]], [$result['before'], $result['after']]);
        self::assertSame('contenu ' . self::A, file_get_contents($this->gallery(self::A)));
        self::assertFileDoesNotExist($this->trashed(self::A));
        self::assertTrue($this->audits[0]['success']);
        self::assertSame(['mcp:gallery', 'restore'], [$this->audits[0]['module'], $this->audits[0]['action']]);
        self::assertSame('cam-msp1', $this->journalRows()[0]['family']);
        self::assertSame([], $this->mails);
    }

    public function testPartialResultIsHonestAndAuditedAsAFailure(): void
    {
        // B a été renvoyée par la caméra depuis sa mise en corbeille.
        file_put_contents($this->gallery(self::B), 'nouvelle photo');

        $result = $this->callTool(self::NAME, ['slug' => 'msp1', 'filenames' => [self::B, self::C, self::A], 'reason' => 'bilan partiel']);

        self::assertTrue($result['applied']);
        self::assertSame([self::A], $result['restored']);
        self::assertSame(
            [[self::B, 'already_in_gallery'], [self::C, 'not_in_trash']],
            array_map(static fn (array $f): array => [$f['filename'], $f['reason']], $result['failed'])
        );
        self::assertSame('nouvelle photo', file_get_contents($this->gallery(self::B)), 'photo existante intacte');
        self::assertSame('contenu ' . self::B, file_get_contents($this->trashed(self::B)), 'l\'ancienne reste en corbeille');
        self::assertFalse($this->audits[0]['success']);
        self::assertSame('partial', $this->audits[0]['reason']);
        self::assertStringContainsString('1 photo(s)', $this->journalRows()[0]['text']);
    }

    public function testNothingRestoredIsNotPresentedAsApplied(): void
    {
        $result = $this->callTool(self::NAME, ['slug' => 'n3pp', 'filenames' => [self::A], 'reason' => 'mauvaise galerie']);

        self::assertFalse($result['applied']);
        self::assertSame('not_in_trash', $result['failed'][0]['reason']);
        self::assertFalse($this->audits[0]['success']);
        self::assertSame([], $this->journalRows());
        self::assertFileExists($this->trashed(self::A));
    }

    public function testCorruptedOriginDoesNotHideTheOtherResults(): void
    {
        $meta = $this->root . '/uploads/trash/msp1/_metadata.json';
        $data = json_decode((string) file_get_contents($meta), true);
        $data[self::B]['original_slug'] = 'inconnue';
        file_put_contents($meta, json_encode($data));

        $result = $this->callTool(self::NAME, ['slug' => 'msp1', 'filenames' => [self::A, self::B], 'reason' => 'origine abîmée']);

        self::assertSame([self::A], $result['restored']);
        self::assertSame('unknown_gallery', $result['failed'][0]['reason']);
        self::assertFileExists($this->trashed(self::B));
    }

    public function testDryRunTellsWhichPhotosAreInTheTrash(): void
    {
        $before = $this->files();
        $result = $this->callTool(self::NAME, ['slug' => 'msp1', 'filenames' => [self::A, self::C], 'reason' => 'essai à blanc', 'dry_run' => true]);

        self::assertFalse($result['applied']);
        self::assertSame([self::A], $result['restorable']);
        self::assertSame(self::C, $result['failed'][0]['filename']);
        self::assertSame([['in_trash' => 2], ['in_trash' => 1]], [$result['before'], $result['after']]);
        self::assertSame($before, $this->files());
        self::assertSame([], $this->audits);
        self::assertSame([], $this->journalRows());
    }

    public function testOneInvalidNameRefusesTheWholeCall(): void
    {
        $before = $this->files();
        foreach (['../msp1/' . self::A, '/etc/passwd.jpg', 'sous/dossier.jpg', '_metadata.json', self::A . "\n", 'photo.png'] as $bad) {
            $result = $this->callTool(self::NAME, ['slug' => 'msp1', 'filenames' => [self::A, $bad], 'reason' => 'nom douteux']);
            self::assertSame('invalid_arguments', $result['code'] ?? null, json_encode([$bad, $result]));
        }
        $tooMany = array_map(static fn (int $i): string => "photo{$i}.jpg", range(1, 51));
        foreach ([[], $tooMany] as $filenames) {
            self::assertArrayHasKey('error', $this->callTool(self::NAME, ['slug' => 'msp1', 'filenames' => $filenames, 'reason' => 'nombre refusé']));
        }
        self::assertArrayHasKey('error', $this->callTool(self::NAME, ['slug' => 'trash', 'filenames' => [self::A], 'reason' => 'galerie refusée']));
        self::assertSame($before, $this->files());
    }

    // ── iot_gallery_list : option trash ───────────────────────────────────────────────────────

    public function testListShowsTheTrashToAdminsOnly(): void
    {
        $this->listTool = true;
        $result = $this->callTool('iot_gallery_list', ['slug' => 'msp1', 'trash' => true, 'per_page' => 1]);

        self::assertTrue($result['trash']);
        self::assertSame([2, 2], [$result['total'], $result['pages']]);
        self::assertSame(self::B, $result['photos'][0]['filename']);
        self::assertSame('2026-12-02 10:00:00', $result['photos'][0]['taken_at']);
        self::assertStringNotContainsString('@example.test', (string) json_encode($result));

        $filtered = $this->callTool('iot_gallery_list', ['slug' => 'msp1', 'trash' => true, 'from' => '2026-12-01', 'to' => '2026-12-01T23:59']);
        self::assertSame([self::A], array_column($filtered['photos'], 'filename'));
        self::assertSame('trop sombre', $filtered['photos'][0]['trash_reason']);
        self::assertMatchesRegularExpression('/^\d{4}-\d\d-\d\d \d\d:\d\d:\d\d$/', $filtered['photos'][0]['trashed_at']);

        foreach (['operator', 'reader'] as $role) {
            self::assertSame('forbidden', $this->callTool('iot_gallery_list', ['slug' => 'msp1', 'trash' => true], $role)['code']);
        }
    }

    public function testListWithoutTrashIsUnchangedForEveryone(): void
    {
        $this->listTool = true;
        foreach ([['slug' => 'msp1'], ['slug' => 'msp1', 'trash' => false]] as $arguments) {
            self::assertSame([
                'slug' => 'msp1',
                'label' => 'Potager (MSP1)',
                'total' => 1,
                'page' => 1,
                'per_page' => 20,
                'pages' => 1,
                'newest' => '2026-12-03 10:00:00',
                'oldest' => '2026-12-03 10:00:00',
                'timelapse_path' => '/gallery/msp1/timelapse',
                'photos' => [['filename' => self::C, 'taken_at' => '2026-12-03 10:00:00', 'normalized' => false]],
            ], $this->callTool('iot_gallery_list', $arguments, 'reader', false, ['iot.read']));
        }
    }
}
