<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Mcp\Journal\SiteJournal;
use App\Mcp\McpConfig;
use App\Mcp\McpContext;
use App\Mcp\ToolException;
use App\Mcp\ToolResult;
use App\Repository\NavPageRepository;
use App\Service\ControlAuditLogger;
use App\Service\TemplateRenderer;

/**
 * `iot_nav_page` — affiche ou masque une page EXISTANTE du menu du site (table `navPages`, mêmes
 * interrupteurs que la supervision). Le nom et l'adresse viennent toujours de la base.
 */
final class NavPageTool extends AdminWriteTool
{
    /** Sans elles, on ne peut plus revenir à l'accueil ou gérer les comptes depuis le menu. */
    private const NEVER_HIDDEN = ['home', 'admin-users'];

    /** Pages dont l'interrupteur commande aussi la carte de la page d'accueil (templates/home.twig). */
    public const HOME_CARDS = ['aquaponie', 'potager', 'elevage', 'pgl', 'gallery', 'rpi'];

    private const EFFECTIVE = 'Immédiat pour tous les visiteurs, au prochain chargement d\'une page.';

    public function __construct(
        McpConfig $config,
        ControlAuditLogger $audit,
        SiteJournal $journal,
        private NavPageRepository $navPages,
    ) {
        parent::__construct($config, $audit, $journal);
    }

    public function name(): string
    {
        return 'iot_nav_page';
    }

    public function title(): string
    {
        return 'Afficher ou masquer une page du menu';
    }

    public function description(): string
    {
        return 'ADMIN — affiche (visible: true) ou masque (visible: false) le lien d\'une page dans le menu du site, pour tous '
            . 'les visiteurs. La page doit déjà être connue du menu (ex. aquaponie, potager, elevage, gallery) ; son nom et son '
            . 'adresse ne changent pas. Masquer un lien ne ferme pas la page : son adresse reste accessible. Les clés gallery-… '
            . 'règlent la page « Galeries », pas le menu. L\'accueil (home) et les comptes (admin-users) ne peuvent pas être masqués.';
    }

    public function inputSchema(): array
    {
        return $this->objectSchema([
            'key' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 64, 'description' => 'Clé de la page, ex. aquaponie.'],
            'visible' => ['type' => 'boolean', 'description' => 'true = afficher, false = masquer.'],
        ] + $this->writeProperties(), ['key', 'visible', 'reason']);
    }

    protected function isFlagEnabled(): bool
    {
        return $this->config->isSiteAdminEnabled();
    }

    public function call(array $arguments, McpContext $context): ToolResult
    {
        AdminGuard::assertAdmin($context);
        $key = (string) $arguments['key'];
        $visible = (bool) $arguments['visible'];
        $dryRun = !empty($arguments['dry_run']);

        if (TemplateRenderer::isPerDeviceRpiNavKey($key)) {
            throw new ToolException(
                'Refusé : le menu n\'a qu\'une entrée « Raspberry » (clé rpi), avec un choix de l\'appareil sur la page. '
                . 'L\'entrée propre à un Raspberry n\'est jamais affichée.',
                'page_not_allowed'
            );
        }
        if (!$visible && in_array($key, self::NEVER_HIDDEN, true)) {
            throw new ToolException('Refusé : la page « ' . $key . ' » doit rester dans le menu.', 'page_not_allowed');
        }
        $page = $this->navPages->findPage($key);
        if ($page === null) {
            throw new ToolException('Page inconnue du menu. Pages connues : ' . implode(', ', $this->knownKeys()) . '.', 'unknown_page');
        }
        if ($visible && ($page['label'] === '' || $page['url'] === '')) {
            throw new ToolException('Cette page n\'a pas de nom ou d\'adresse enregistrés : l\'afficher depuis la page de supervision.', 'page_incomplete');
        }

        $before = ['key' => $key, 'visible' => $page['active']];
        $after = ['key' => $key, 'visible' => $visible];
        $extra = ['page' => ['label' => $page['label'], 'url' => $page['url']], 'note' => self::note($page, $visible)];

        if ($page['active'] === $visible) {
            return ToolResult::json([
                'dry_run' => $dryRun, 'applied' => false, 'unchanged' => true, 'before' => $before, 'after' => $after,
                'effective' => 'Rien à changer : la page est déjà ' . ($visible ? 'affichée' : 'masquée') . '.',
            ] + $extra);
        }
        if ($dryRun) {
            return $this->preview($before, $after, self::EFFECTIVE, $extra);
        }

        $this->navPages->setActive($key, $page['label'], $page['url'], $visible, mb_substr('mcp:' . $context->username, 0, 64));

        return $this->applied(
            $context,
            'nav_page',
            ($visible ? 'show ' : 'hide ') . $key,
            'site',
            $before,
            $after,
            self::EFFECTIVE,
            (string) $arguments['reason'],
            $extra
        );
    }

    /**
     * @return list<string> clés utilisables ici (sans les entrées propres à un Raspberry)
     */
    private function knownKeys(): array
    {
        $keys = array_map('strval', array_keys($this->navPages->getAllStates()));
        sort($keys);

        return array_values(array_filter($keys, static fn (string $k): bool => !TemplateRenderer::isPerDeviceRpiNavKey($k)));
    }

    /**
     * @param array{key: string, label: string, url: string, active: bool} $page
     */
    private static function note(array $page, bool $visible): string
    {
        $what = match (true) {
            str_starts_with($page['key'], 'gallery-control-') => 'seul le lien de réglage de la caméra sur la page « Galeries » change',
            str_starts_with($page['key'], 'gallery-') => 'seule la présence de cette galerie sur la page « Galeries » change',
            in_array($page['key'], self::HOME_CARDS, true) => 'seuls le lien du menu et la carte de la page d\'accueil changent',
            default => 'seul le lien du menu change',
        };
        if ($visible) {
            return 'L\'adresse ' . $page['url'] . ' était déjà accessible : ' . $what . '.'
                . ($page['key'] === 'admin-users' ? ' Ce lien n\'apparaît que pour les personnes qui gèrent les comptes.' : '');
        }

        return 'L\'adresse ' . $page['url'] . ' reste accessible à qui la connaît (avec les mêmes droits qu\'avant) : ' . $what . '.';
    }
}
