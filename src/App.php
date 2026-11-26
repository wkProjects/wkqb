<?php

declare(strict_types=1);

namespace Wkqb;

use Symfony\Component\Mime\Address;
use Wkqb\Bot\BotController;
use Wkqb\Bot\BotLog;
use Wkqb\Bot\BotSecrets;
use Wkqb\Kubernetes\Client as KubernetesClient;
use Wkqb\Webkicks\ChatFactory;

/**
 * The services of a request, created once by the front controller (web/index.php) and handed to the
 * controllers.
 */
final class App
{
    private ?View $view = null;

    public function __construct(
        public readonly Database $db,
        public readonly BotController $bots,
        public readonly BotLog $log,
        public readonly BotSecrets $secrets,
        public readonly ChatFactory $chats,
        public readonly Mail $mail,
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
            $chats,
            $log,
            $secrets->decrypt(...),
            $siteUrl,
        );
        return new self($db, $bots, $log, $secrets, $chats, Mail::fromEnv($env, new Address('system@wkqb.de', 'wkQB')), $siteUrl);
    }

    public function view(): View
    {
        return $this->view ??= new View(dirname(__DIR__) . '/templates', new Layout($this), $this->siteUrl);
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
