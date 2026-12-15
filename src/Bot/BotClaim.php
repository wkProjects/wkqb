<?php

declare(strict_types=1);

namespace Wkqb\Bot;

use wkprojects\wkapi\ChatAddress;
use wkprojects\wkapi\Exception\ApiException;
use wkprojects\wkapi\Exception\ChatNotFoundException;
use Wkqb\App;
use WkProjects\WebCore\Database;
use Wkqb\Webkicks\ChatFactory;

/**
 * A bot someone may add to an account (/admin/addbot, and /register, where it is required): found by its id,
 * or proven with the credentials of its chat account, which are checked at Webkicks. A bot that isn't known
 * yet is created by assign(). check() only reads; assign() writes.
 */
final readonly class BotClaim
{
    /**
     * @param 'id'|'data' $type how the bot was added (user_bots.type)
     * @param ?array{server: string, cid: string, password: array{password: string, nonce: string}} $new
     *        the bot to create (password encrypted), null if it exists
     */
    private function __construct(
        public string $botId,
        public string $botName,
        public string $type,
        private ?array $new,
    ) {
    }

    /** Whether the form names a bot at all: its id or any of the credentials (the server is a select field, always sent) */
    public static function attempted(string $botId, string $chatName, string $botName, string $password): bool
    {
        return trim($botId) !== '' || trim($chatName) !== '' || trim($botName) !== '' || $password !== '';
    }

    /**
     * Looks the bot up: by id if one is given (the other fields are ignored then), otherwise with the
     * credentials at Webkicks.
     *
     * @return self|string the claim, or the message to show
     */
    public static function check(App $app, string $botId, string $server, string $chatName, string $botName, string $password): self|string
    {
        $botId = trim($botId);
        if ($botId !== '') {
            $bot = $app->db->one('SELECT `b_id`, `b_name` FROM `bots` WHERE `b_id` = ?', [strtolower($botId)]);
            return $bot === null ? 'Es gibt keinen Bot mit dieser ID.' : new self((string) $bot['b_id'], (string) $bot['b_name'], 'id', null);
        }

        $server = trim($server);
        $chatName = trim($chatName);
        $botName = trim($botName);
        if ($server === '' || $chatName === '' || $password === '' || $botName === '') {
            return 'Es wurden nicht alle Felder ausgefüllt!';
        }
        // the name or the address of the chat
        $address = ChatAddress::parse($chatName);
        if (!ChatFactory::isValidServer($server) || $address === null || mb_strlen($botName) > 20) {
            return 'Der Chat konnte nicht gefunden werden! Bitte prüfe Server und Chatname.';
        }
        if ($address->server !== null && $address->server !== (int) $server) {
            return "Die Adresse gehört zu Server {$address->server}, ausgewählt ist aber Server {$server}.";
        }
        $cid = $address->name;
        try {
            $sid = $app->chats->chat($server, $cid, $botName, $password)->getApiSid();
        } catch (ChatNotFoundException) {
            return 'Der Chat konnte nicht gefunden werden!';
        } catch (ApiException $e) {
            ChatFactory::logFailure($e);
            return 'Webkicks ist gerade nicht erreichbar. Bitte versuche es später noch einmal.';
        }
        if ($sid === null) {
            return 'Diese Bot-Daten stimmen nicht! Der Bot muss bereits im Chat registriert sein.';
        }

        $known = $app->db->one('SELECT `b_id`, `b_name` FROM `bots` WHERE `b_name` = ? AND `b_server` = ? AND `b_cid` = ?', [$botName, $server, $cid]);
        if ($known !== null) {
            return new self((string) $known['b_id'], (string) $known['b_name'], 'data', null);
        }
        return new self($app->bots->newId(), $botName, 'data', [
            'server' => $server,
            'cid' => $cid,
            'password' => $app->secrets->encrypt($password),
        ]);
    }

    /** Whether the user already manages this bot */
    public function isAssignedTo(Database $db, int $userId): bool
    {
        return $db->exists('SELECT `b_id` FROM `user_bots` WHERE `u_id` = ? AND `b_id` = ?', [$userId, $this->botId]);
    }

    /**
     * Adds the bot to the user's account; a new bot is created first, with the user as its master.
     * Call it inside a transaction, as it may write two rows.
     */
    public function assign(Database $db, int $userId, string $nick): void
    {
        if ($this->new !== null) {
            $db->query(
                'INSERT INTO `bots` (`b_id`, `b_server`, `b_cid`, `b_name`, `b_sodium_pw`, `b_sodium_nonce`, `b_master`) VALUES (?, ?, ?, ?, ?, ?, ?)',
                [$this->botId, $this->new['server'], $this->new['cid'], $this->botName, $this->new['password']['password'], $this->new['password']['nonce'], $userId],
            );
        }
        $db->query('INSERT INTO `user_bots` (`b_id`, `u_id`, `u_name`, `b_name`, `type`) VALUES (?, ?, ?, ?, ?)', [$this->botId, $userId, $nick, $this->botName, $this->type]);
    }
}
