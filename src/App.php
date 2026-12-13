<?php

declare(strict_types=1);

namespace Wkqb;

use Symfony\Component\Mime\Address;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\RouteCollection;
use Twig\TwigFilter;
use WkProjects\WebCore\Auth;
use WkProjects\WebCore\Database;
use WkProjects\WebCore\Http\Dispatcher;
use WkProjects\WebCore\Mail;
use WkProjects\WebCore\Migrations;
use WkProjects\WebCore\PasswordReset;
use WkProjects\WebCore\Session;
use WkProjects\WebCore\Url;
use WkProjects\WebCore\View;
use Wkqb\Bot\BotController;
use Wkqb\Bot\BotLog;
use Wkqb\Bot\BotSecrets;
use Wkqb\Kubernetes\Client as KubernetesClient;
use Wkqb\Kubernetes\ImageRegistry;
use Wkqb\Webkicks\ChatFactory;

/**
 * The services of a request, created once by the front controller (web/index.php) and handed to the
 * controllers.
 */
final class App
{
    private ?View $view = null;
    private ?Session $session = null;
    private ?RouteCollection $routes = null;
    private ?UrlGenerator $urls = null;
    /** @var array{id: int, nick: string}|false|null false: not loaded yet */
    private array|false|null $user = false;

    public function __construct(
        public readonly Database $db,
        public readonly BotController $bots,
        public readonly BotLog $log,
        public readonly BotSecrets $secrets,
        public readonly ChatFactory $chats,
        public readonly Mail $mail,
        public readonly Captcha $captcha,
        /** Public address without trailing slash (Url::site()), '' if not configured */
        public readonly string $siteUrl,
    ) {
    }

    /**
     * @param array<string, mixed> $env    $_ENV (after loading .env)
     * @param array<string, mixed> $server $_SERVER
     */
    public static function fromEnvironment(array $env, array $server, string $projectRoot): self
    {
        $db = Database::fromEnv($env);
        $log = new BotLog($db);
        $secrets = BotSecrets::fromEnv($env);
        $chats = ChatFactory::fromEnv($env);
        $siteUrl = Url::site($env, $server);
        if ($siteUrl === null) {
            error_log("Neither COOLIFY_URL nor DDEV_PRIMARY_URL is set; links in mails and the bots' config URL will be wrong");
        }
        $siteUrl ??= '';
        $bots = new BotController(
            $db,
            KubernetesClient::fromEnv($env, $projectRoot),
            ImageRegistry::fromEnv($env),
            $chats,
            $log,
            $secrets->decrypt(...),
            $siteUrl,
        );
        return new self($db, $bots, $log, $secrets, $chats, Mail::fromEnv($env, new Address('system@wkqb.de', 'wkQB')), Captcha::fromEnv($db, $env), $siteUrl);
    }

    /** Set by web/index.php for the request; there is none on the command line. */
    public function useSession(Session $session): void
    {
        $this->session = $session;
    }

    /** The login session of this web request. */
    public function session(): Session
    {
        return $this->session ?? throw new \LogicException('No session outside web requests');
    }

    /**
     * The logged-in user, or null for visitors. Read from the database once per request; a session whose
     * account no longer exists is logged out.
     *
     * @return array{id: int, nick: string}|null
     */
    public function user(): ?array
    {
        if ($this->user !== false) {
            return $this->user;
        }
        $id = $this->session?->userId();
        $row = $id === null ? null : $this->db->one('SELECT `u_password_version`, `u_nick` FROM `users` WHERE `u_id` = ?', [$id]);
        // Sessions created before versioning and first logins after registration start at zero.
        if ($id !== null && ($row === null
            || (int) $row['u_password_version'] !== (int) $this->session->value('u_password_version'))) {
            $this->session->logout();
            $row = null;
        }
        return $this->user = $id === null || $row === null ? null : ['id' => $id, 'nick' => (string) $row['u_nick']];
    }

    /**
     * The logged-in user on a route with login: true, where the guard (web/index.php) has already turned
     * visitors away.
     *
     * @return array{id: int, nick: string}
     */
    public function member(): array
    {
        return $this->user() ?? throw new \LogicException('Page for logged-in users without login; is the route missing login: true?');
    }

    public function auth(): Auth
    {
        return new Auth($this->db, table: 'users', lastLoginColumn: 'u_last_login', sessionColumns: ['u_password_version']);
    }

    public function migrations(): Migrations
    {
        return new Migrations($this->db, dirname(__DIR__) . '/migrations');
    }

    public function passwordReset(): PasswordReset
    {
        return new PasswordReset($this->db, usersTable: 'users', requestsTable: 'reset_requests');
    }

    public function view(): View
    {
        return $this->view ??= new View(
            templateDir: dirname(__DIR__) . '/templates',
            layout: (new Layout($this))->data(...),
            siteUrl: $this->siteUrl,
            path: $this->path(...),
            cacheDir: sys_get_temp_dir() . '/wkqb-twig',
            // escaping for element content: like "html", but quotes stay quotes ({{ note.text|escape_text }});
            // never use it for attribute values
            filters: [new TwigFilter(
                'escape_text',
                static fn (string $value): string => htmlspecialchars($value, ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8'),
                ['is_safe' => ['html']],
            )],
        );
    }

    /** The routes of config/routes.php, loaded once per request. */
    public function routes(): RouteCollection
    {
        return $this->routes ??= Dispatcher::load(dirname(__DIR__) . '/config/routes.php');
    }

    /**
     * Path of a named route, e.g. path('password_form', ['token' => $token]) gives "/passwort/<token>"; in
     * templates {{ path('password_form', {token: token}) }}. Parameters that aren't path variables become the
     * query string. Throws if the route doesn't exist, or a parameter is missing or doesn't match its
     * requirement, so a renamed or removed route can't leave a dead link behind.
     *
     * @param array<string, string|int> $params
     */
    public function path(string $route, array $params = []): string
    {
        return ($this->urls ??= new UrlGenerator($this->routes(), new RequestContext()))->generate($route, $params);
    }

    /**
     * The bots a user manages, in the order of the navigation; the position is the {id} in the
     * /admin/<page>/{id} URLs.
     *
     * @return list<array{server: string, cid: string, name: string, id: string, master: int}>
     */
    public function ownBots(int $userId): array
    {
        $bots = [];
        $rows = $this->db->all(
            'SELECT b.`b_id`, b.`b_server`, b.`b_cid`, b.`b_name`, b.`b_master` FROM `user_bots` ub JOIN `bots` b ON b.`b_id` = ub.`b_id`
             WHERE ub.`u_id` = ? ORDER BY ub.`b_name`, ub.`b_id`',
            [$userId],
        );
        foreach ($rows as $row) {
            $bots[] = [
                'server' => (string) $row['b_server'],
                'cid' => (string) $row['b_cid'],
                'name' => (string) $row['b_name'],
                'id' => (string) $row['b_id'],
                'master' => (int) $row['b_master'],
            ];
        }
        return $bots;
    }
}
