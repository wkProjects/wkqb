<?php

declare(strict_types=1);

namespace Wkqb\Controller;

use wkprojects\wkapi\Exception\ApiException;
use wkprojects\wkapi\Exception\ChatNotFoundException;
use Wkqb\Http\Response;
use Wkqb\Webkicks\ChatFactory;

/**
 * /admin/addbot: adds a bot to the account, either by its id or with the credentials of its chat account
 * (which are checked at Webkicks; an unknown bot is created, a known one is only assigned).
 */
final class AddBotController extends Controller
{
    /** @param array<string, string> $params */
    public function show(array $params): Response
    {
        return $this->render([]);
    }

    /** @param array<string, string> $params */
    public function save(array $params): Response
    {
        $botId = trim(self::post('botid'));
        if ($botId !== '') {
            return $this->addById($botId);
        }

        $server = trim(self::post('chatserver'));
        $cid = strtolower(str_replace('/', '', trim(self::post('chatname'))));
        $botName = trim(self::post('botname'));
        $password = self::post('passwort');
        if ($server === '' || $cid === '' || $password === '' || $botName === '') {
            return $this->error('Es wurden nicht alle Felder ausgefüllt!');
        }
        if (!ChatFactory::isValidServer($server) || preg_match('/^[a-z0-9_.-]{1,20}$/', $cid) !== 1 || mb_strlen($botName) > 20) {
            return $this->error('Der Chat konnte nicht gefunden werden! Bitte prüfe Server und Chatname.');
        }
        try {
            $sid = $this->app->chats->chat($server, $cid, $botName, $password)->getApiSid();
        } catch (ChatNotFoundException) {
            return $this->error('Der Chat konnte nicht gefunden werden!');
        } catch (ApiException $e) {
            $this->logWebkicksError($e);
            return $this->error('Webkicks ist gerade nicht erreichbar. Bitte versuche es später noch einmal.');
        }
        if ($sid === null) {
            return $this->error('Diese Bot-Daten stimmen nicht! Der Bot muss bereits im Chat registriert sein.');
        }

        $db = $this->app->db;
        $userId = $this->userId();
        $known = $db->fetch('SELECT `b_id`, `b_name` FROM `bots` WHERE `b_name` = ? AND `b_server` = ? AND `b_cid` = ?', [$botName, $server, $cid]);
        if ($known !== null) {
            return $this->assign($known, 'data');
        }
        $newId = genBID();
        $encryptedPassword = encryptSodiumPw($password);
        $encryptedSid = encryptSodiumPw($sid);
        $nick = $this->userNick();
        $db->transaction(function ($db) use ($newId, $server, $cid, $botName, $encryptedPassword, $encryptedSid, $userId, $nick) {
            $db->run(
                'INSERT INTO `bots` (`b_id`, `b_server`, `b_cid`, `b_name`, `b_sodium_pw`, `b_sodium_nonce`, `b_sid`, `b_sid_nonce`, `b_master`) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$newId, $server, $cid, $botName, $encryptedPassword['password'], $encryptedPassword['nonce'], $encryptedSid['password'], $encryptedSid['nonce'], $userId],
            );
            $db->run("INSERT INTO `user_bots` (`b_id`, `u_id`, `u_name`, `b_name`, `type`) VALUES (?, ?, ?, ?, 'data')", [$newId, $userId, $nick, $botName]);
        });
        return $this->success();
    }

    private function addById(string $botId): Response
    {
        $bot = $this->app->db->fetch('SELECT `b_id`, `b_name` FROM `bots` WHERE `b_id` = ?', [strtolower($botId)]);
        if ($bot === null) {
            return $this->error('Es gibt keinen Bot mit dieser ID.');
        }
        return $this->assign($bot, 'id');
    }

    /**
     * Assigns an existing bot to the user.
     *
     * @param array<string, mixed> $bot row of `bots` with b_id and b_name
     */
    private function assign(array $bot, string $type): Response
    {
        $db = $this->app->db;
        if ($db->exists('SELECT `b_id` FROM `user_bots` WHERE `u_id` = ? AND `b_id` = ?', [$this->userId(), $bot['b_id']])) {
            return $this->error('Dieser Bot ist dir bereits zugeordnet.');
        }
        $db->run('INSERT INTO `user_bots` (`b_id`, `u_id`, `u_name`, `b_name`, `type`) VALUES (?, ?, ?, ?, ?)', [$bot['b_id'], $this->userId(), $this->userNick(), $bot['b_name'], $type]);
        return $this->success();
    }

    private function success(): Response
    {
        return $this->render([['type' => 'success', 'text' => 'Der Bot wurde deinem Account zugeordnet.']]);
    }

    private function error(string $text): Response
    {
        return $this->render([['type' => 'error', 'text' => $text]]);
    }

    /** @param list<array{type: string, text: string}> $notes */
    private function render(array $notes): Response
    {
        return $this->page('admin/addbot.html.twig', ['notes' => $notes]);
    }

    /** Logs a failed Webkicks request without the URL, which can contain the session id. */
    private function logWebkicksError(\Throwable $e): void
    {
        $previous = $e->getPrevious();
        error_log('Webkicks: ' . $e->getMessage() . ($previous !== null ? ' (' . $previous::class . ')' : ''));
    }
}
