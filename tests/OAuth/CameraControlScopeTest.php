<?php

declare(strict_types=1);

namespace Tests\OAuth;

use App\Controller\McpController;
use App\Controller\OAuth\OAuthController;
use App\Mcp\Journal\SiteJournal;
use App\Mcp\McpConfig;
use App\Mcp\McpServer;
use App\Mcp\Support\ReadOnlyTransaction;
use App\Mcp\ToolRegistry;
use App\Mcp\Tools\CameraSettingsTool;
use App\OAuth\AuthorizationServer;
use App\OAuth\ClientResolver;
use App\OAuth\HttpFetcher;
use App\OAuth\Pkce;
use App\OAuth\RedirectUriValidator;
use App\Repository\BoardRepository;
use App\Repository\GalleryControlRepository;
use App\Repository\McpOAuthRepository;
use App\Repository\SiteJournalRepository;
use App\Repository\UserRepository;
use App\Security\RateLimiter;
use App\Service\ControlAuditLogger;
use App\Service\LogService;
use App\Service\TemplateRenderer;
use PDO;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\Factory\StreamFactory;
use Slim\Psr7\Response;
use Tests\Support\McpSqliteFixture;

/**
 * Scope `iot.control` avec le SEUL drapeau MCP_CAMERA_CONTROL_ENABLED (pilotage et migrations coupés) :
 * annonce, reconnexion d'un compte admin, puis appel de l'outil, par les vrais contrôleurs HTTP.
 */
final class CameraControlScopeTest extends TestCase
{
    private const BASE = 'https://iot.example.test';
    private const REDIRECT = 'https://claude.ai/api/mcp/auth_callback';
    private const CALL = '{"jsonrpc":"2.0","id":1,"method":"tools/call","params":{"name":"iot_camera_settings","arguments":{"slug":"msp1","aeLevel":1,"reason":"photos sombres","dry_run":true}}}';

    private PDO $pdo;
    private McpConfig $config;

    protected function setUp(): void
    {
        $this->pdo = McpSqliteFixture::pdo();
        $this->pdo->exec('CREATE TABLE UploadPhoto2Outputs (id INTEGER PRIMARY KEY, name TEXT, board TEXT, gpio INTEGER, state TEXT, requestTime TEXT)');
        $this->pdo->exec("INSERT INTO mcp_oauth_clients (client_id, client_name, redirect_uris) VALUES ('mcp_c', 'C', '[\"" . self::REDIRECT . "\"]')");
        $this->config = McpSqliteFixture::config(['MCP_CAMERA_CONTROL_ENABLED' => 'true', 'MCP_MIGRATIONS_ENABLED' => 'false']);
    }

    public function testOnlyTheCameraFlagIsOn(): void
    {
        self::assertFalse($this->config->isControlEnabled());
        self::assertFalse($this->config->isMigrationsEnabled());
        self::assertTrue($this->config->isControlScopeOffered());
        $off = McpSqliteFixture::config(['MCP_MIGRATIONS_ENABLED' => 'false']);
        self::assertFalse($off->isControlScopeOffered());
    }

    public function testAdminWhoReconnectsWithTheAnnouncedScopesGetsControl(): void
    {
        // Ce qu'un client MCP lit avant de se connecter : l'en-tête du 401, sinon les métadonnées.
        $challenge = $this->post(self::CALL, null)->getHeaderLine('WWW-Authenticate');
        self::assertSame(1, preg_match('/scope="([^"]+)"/', $challenge, $m));
        self::assertSame('iot.read iot.control', $m[1]);
        $prm = json_decode((string) $this->oauth()->protectedResource($this->request('GET', '/.well-known/oauth-protected-resource/mcp'), new Response())->getBody(), true);
        self::assertContains('iot.control', $prm['scopes_supported']);

        $tokens = $this->connect('admin', $m[1] . ' offline_access');
        self::assertSame('iot.read iot.control offline_access', $tokens['scope']);
        $ok = $this->post(self::CALL, $tokens['access_token']);
        self::assertSame(200, $ok->getStatusCode());
        self::assertFalse(json_decode((string) $ok->getBody(), true)['result']['isError']);
    }

    public function testReaderNeverGetsControl(): void
    {
        self::assertSame('iot.read offline_access', $this->connect('lecteur', 'iot.read iot.control offline_access')['scope']);
    }

    public function testReadOnlyTokenGets403AnnouncingControl(): void
    {
        $token = McpSqliteFixture::accessToken($this->pdo, 3, 'iot.read', self::BASE . '/mcp');
        $response = $this->post(self::CALL, $token);
        self::assertSame(403, $response->getStatusCode());
        $challenge = $response->getHeaderLine('WWW-Authenticate');
        self::assertStringContainsString('error="insufficient_scope"', $challenge);
        self::assertMatchesRegularExpression('/scope="[^"]*\biot\.control\b[^"]*"/', $challenge);
    }

    /**
     * Pourquoi un ancien jeton reste en lecture seule : le rafraîchissement reprend les scopes de la
     * connexion d'origine, même si `iot.control` est offert depuis. Il faut se reconnecter.
     */
    public function testRefreshingAnOldTokenNeverAddsControl(): void
    {
        $old = $this->connect('admin', 'iot.read offline_access');
        self::assertSame('iot.read offline_access', $old['scope']);
        $new = $this->token(['grant_type' => 'refresh_token', 'refresh_token' => $old['refresh_token'], 'client_id' => 'mcp_c']);
        self::assertSame('iot.read offline_access', $new['scope']);
        self::assertSame(403, $this->post(self::CALL, $new['access_token'])->getStatusCode());
        // Un client qui n'indique aucun scope obtient la même chose.
        self::assertSame('iot.read offline_access', $this->connect('admin', '')['scope']);
    }

    private function authServer(): AuthorizationServer
    {
        return new AuthorizationServer(new McpOAuthRepository($this->pdo), new UserRepository($this->pdo), $this->config);
    }

    private function oauth(): OAuthController
    {
        $repo = new McpOAuthRepository($this->pdo);

        return new OAuthController(
            $this->config,
            $this->authServer(),
            new ClientResolver($repo, $this->createMock(HttpFetcher::class), $this->config),
            new RedirectUriValidator($this->config),
            $repo,
            new UserRepository($this->pdo),
            new RateLimiter(sys_get_temp_dir() . '/mcp-rl-' . bin2hex(random_bytes(4))),
            $this->createMock(TemplateRenderer::class),
            $this->createMock(LogService::class)
        );
    }

    private function request(string $method, string $path, string $body = ''): \Psr\Http\Message\ServerRequestInterface
    {
        return (new ServerRequestFactory())->createServerRequest($method, self::BASE . $path)->withBody((new StreamFactory())->createStream($body));
    }

    private function post(string $body, ?string $token): ResponseInterface
    {
        $logger = $this->createMock(LogService::class);
        $tool = new CameraSettingsTool(
            $this->config,
            $this->createMock(ControlAuditLogger::class),
            new SiteJournal(new SiteJournalRepository($this->pdo), $logger),
            new GalleryControlRepository($this->pdo, new BoardRepository($this->pdo))
        );
        $server = new McpServer(new ToolRegistry([$tool], $this->config), new ReadOnlyTransaction($this->pdo), $logger, $this->config);
        $request = $this->request('POST', '/mcp', $body);
        if ($token !== null) {
            $request = $request->withHeader('Authorization', 'Bearer ' . $token);
        }

        return (new McpController($server, $this->authServer(), new McpOAuthRepository($this->pdo), $this->config))->post($request, new Response());
    }

    /**
     * Connexion complète : formulaire de consentement validé, puis échange du code.
     *
     * @return array<string, mixed>
     */
    private function connect(string $username, string $scope): array
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            @session_start();
        }
        $_SESSION['mcp_oauth_csrf'] = 'csrf-test';
        $verifier = str_repeat('v', 50);
        $form = [
            'client_id' => 'mcp_c', 'redirect_uri' => self::REDIRECT, 'response_type' => 'code', 'state' => 's', 'scope' => $scope,
            'code_challenge' => Pkce::challengeFor($verifier), 'code_challenge_method' => 'S256', '_mcp_csrf' => 'csrf-test',
            'username' => $username, 'password' => McpSqliteFixture::PASSWORD, 'decision' => 'allow',
        ];
        $response = $this->oauth()->authorizeSubmit($this->request('POST', '/oauth/authorize', http_build_query($form))->withParsedBody($form), new Response());
        self::assertSame(302, $response->getStatusCode());
        parse_str((string) parse_url($response->getHeaderLine('Location'), PHP_URL_QUERY), $query);

        return $this->token([
            'grant_type' => 'authorization_code', 'code' => (string) $query['code'], 'redirect_uri' => self::REDIRECT,
            'client_id' => 'mcp_c', 'code_verifier' => $verifier,
        ]);
    }

    /**
     * @param array<string, string> $params
     * @return array<string, mixed>
     */
    private function token(array $params): array
    {
        $request = $this->request('POST', '/oauth/token', http_build_query($params))->withHeader('Content-Type', 'application/x-www-form-urlencoded');
        $response = $this->oauth()->token($request, new Response());
        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());

        return json_decode((string) $response->getBody(), true);
    }
}
