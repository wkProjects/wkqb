<?php

declare(strict_types=1);

namespace Wkqb\Controller;

use Wkqb\Http\Response;
use Wkqb\Password;

/**
 * The account of the logged-in user: /changedata (name, password, e-mail, PM on update) and /delete.
 */
final class AccountController extends Controller
{
    /** @param array<string, string> $params */
    public function show(array $params): Response
    {
        return $this->render([]);
    }

    /** @param array<string, string> $params */
    public function save(array $params): Response
    {
        $db = $this->app->db;
        $userId = $this->userId();
        $user = $db->fetch('SELECT * FROM `users` WHERE `u_id` = ?', [$userId]);
        $username = trim(self::post('username'));
        $mail = trim(self::post('usermail'));
        if ($username === '') {
            return $this->error('Es wurden nicht alle Felder ausgefüllt.');
        }
        if (mb_strlen($username) > 20) {
            return $this->error('Der Name darf höchstens 20 Zeichen lang sein.');
        }
        if (!empty($mail) && filter_var($mail, FILTER_VALIDATE_EMAIL) === false) {
            return $this->error('Die eMail-Adresse hat kein gültiges Format.');
        }
        if ($user === null) {
            throw new \LogicException('The logged-in user does not exist');
        }
        if (strtolower($username) !== strtolower((string) $user['u_nick'])) {
            if ($db->exists('SELECT `u_id` FROM `users` WHERE `u_nick` = ?', [$username])) {
                return $this->error('Dieser Username ist leider schon vergeben.');
            }
            $nick = $username;
        } else {
            $nick = (string) $user['u_nick'];
        }
        if (!empty($mail) && $mail !== $user['u_mail'] && $db->exists('SELECT `u_id` FROM `users` WHERE `u_mail` = ?', [$mail])) {
            return $this->error('Diese eMail-Adresse wird bereits benutzt.');
        }
        // an empty password field keeps the current password
        $newPassword = self::post('userpass');
        $passwordHash = (string) $user['u_pass'];
        if (!empty($newPassword)) {
            $problem = Password::problem($newPassword, self::post('userpass2'));
            if ($problem !== null) {
                return $this->error($problem);
            }
            $passwordHash = Password::hash($newPassword);
        }
        $db->run('UPDATE `users` SET `u_nick` = ?, `u_pass` = ?, `u_mail` = ?, `u_updatenote` = ? WHERE `u_id` = ?', [$nick, $passwordHash, $mail, self::checked('updatenote'), $userId]);
        $db->run('UPDATE `user_bots` SET `u_name` = ? WHERE `u_id` = ?', [$nick, $userId]);
        $_SESSION['u_nick'] = $nick;
        return $this->render([['type' => 'success', 'text' => 'Die Einstellungen wurden gespeichert!']]);
    }

    /** @param array<string, string> $params */
    public function confirmDelete(array $params): Response
    {
        return $this->deletePage([]);
    }

    /** @param array<string, string> $params */
    public function delete(array $params): Response
    {
        $db = $this->app->db;
        if ($db->exists('SELECT `b_name` FROM `bots` WHERE `b_master` = ?', [$this->userId()])) {
            return $this->deletePage([['type' => 'error', 'text' => 'Du bist noch Master von mind. einem Bot! Du musst ihn entweder abgeben oder löschen.']]);
        }
        $userId = $this->userId();
        $db->transaction(static function ($db) use ($userId): void {
            $db->run('DELETE FROM `users` WHERE `u_id` = ?', [$userId]);
            $db->run('DELETE FROM `user_bots` WHERE `u_id` = ?', [$userId]);
        });
        return Response::redirect('/logout');
    }

    private function error(string $text): Response
    {
        return $this->render([['type' => 'error', 'text' => $text]]);
    }

    /** @param list<array{type: string, text: string}> $notes */
    private function render(array $notes): Response
    {
        $user = $this->app->db->fetch('SELECT `u_nick`, `u_mail`, `u_updatenote` FROM `users` WHERE `u_id` = ?', [$this->userId()]) ?? [];
        return $this->page('account/changedata.html.twig', [
            'form' => [
                'nick' => (string) ($user['u_nick'] ?? ''),
                'mail' => (string) ($user['u_mail'] ?? ''),
                'updatenote' => (int) ($user['u_updatenote'] ?? 0) === 1,
            ],
            'notes' => $notes,
        ]);
    }

    /** @param list<array{type: string, text: string}> $notes */
    private function deletePage(array $notes): Response
    {
        return $this->page('account/delete.html.twig', ['notes' => $notes]);
    }
}
