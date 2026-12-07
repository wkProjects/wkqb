<?php

declare(strict_types=1);

namespace Wkqb\Controller;

use Symfony\Component\HttpFoundation\Response;

/**
 * /admin/config/{id}: general settings of the bot (autostart, guest mode, who may start games, password, command sign, login text).
 *
 * @phpstan-import-type Bot from Controller
 */
final class ConfigController extends Controller
{
    public function show(string $id): Response
    {
        $bot = $this->ownBot($id);
        if ($bot === null) {
            return $this->redirectToRoute('member_admin_start');
        }
        return $this->render($bot, []);
    }

    public function save(string $id): Response
    {
        $bot = $this->ownBot($id);
        if ($bot === null) {
            return $this->redirectToRoute('member_admin_start');
        }

        $cmdsign = trim($this->post('cmdsign'));
        if (empty($cmdsign) || str_starts_with($cmdsign, '/')) {
            $cmdsign = '!';
        }
        if (mb_strlen($cmdsign) > 5) {
            return $this->render($bot, [['type' => 'error', 'text' => 'Das Befehlszeichen darf höchstens 5 Zeichen lang sein!']]);
        }

        $passwordSql = '';
        $passwordParams = [];
        $newPassword = $this->post('newpw');
        if (!empty($newPassword)) {
            $sid = $this->app->chats->sessionId($bot['server'], $bot['cid'], $bot['name'], $newPassword);
            if (empty($sid)) {
                return $this->render($bot, [['type' => 'error', 'text' => 'Das angegebene Bot-Passwort ist nicht korrekt!']]);
            }
            $password = $this->app->secrets->encrypt($newPassword);
            $encryptedSid = $this->app->secrets->encrypt($sid);
            $passwordSql = '`b_sodium_pw` = ?, `b_sodium_nonce` = ?, `b_sid` = ?, `b_sid_nonce` = ?, ';
            $passwordParams = [$password['password'], $password['nonce'], $encryptedSid['password'], $encryptedSid['nonce']];
        }

        $this->app->db->query(
            "UPDATE `bots` SET {$passwordSql}`b_jointext` = ?, `b_canstartgames` = ?, `b_cmdsign` = ?, `b_guestmode` = ?, `b_autostart` = ? WHERE `b_id` = ?",
            [...$passwordParams, $this->post('jointext'), (int) $this->post('canstartgames'), $cmdsign, (int) $this->post('guestmode'), $this->checked('autostart'), $bot['id']],
        );
        return $this->render($bot, [['type' => 'success', 'text' => 'Die Einstellungen wurden gespeichert!']]);
    }

    /**
     * @param Bot $bot
     * @param list<array{type: string, text: string}> $notes
     */
    private function render(array $bot, array $notes): Response
    {
        $row = $this->app->db->one('SELECT `b_jointext`, `b_canstartgames`, `b_cmdsign`, `b_guestmode`, `b_autostart` FROM `bots` WHERE `b_id` = ?', [$bot['id']]) ?? [];
        return $this->botPage('bots/config.html.twig', $bot, [
            'form' => [
                'autostart' => (int) ($row['b_autostart'] ?? 0) !== 0,
                'guestmode' => (int) ($row['b_guestmode'] ?? 0),
                'canstartgames' => (int) ($row['b_canstartgames'] ?? 0),
                'cmdsign' => (string) ($row['b_cmdsign'] ?? ''),
                'jointext' => (string) ($row['b_jointext'] ?? ''),
            ],
            'notes' => $notes,
        ]);
    }
}
