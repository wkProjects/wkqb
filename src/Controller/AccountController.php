<?php

declare(strict_types=1);

namespace Wkqb\Controller;

use Wkqb\Http\Response;
use Wkqb\Session;
use Wkqb\Mail;
use Wkqb\Password;

/**
 * The account of the logged-in user: /changedata (name, password, e-mail, PM on update) and /delete.
 */
final class AccountController extends Controller
{
    public function show(): Response
    {
        return $this->render([]);
    }

    public function save(): Response
    {
        $db = $this->app->db;
        $userId = $this->userId();
        $user = $db->one('SELECT * FROM `users` WHERE `u_id` = ?', [$userId]);
        $username = trim(self::post('username'));
        $mail = trim(self::post('usermail'));
        if ($username === '') {
            return $this->error('Es wurden nicht alle Felder ausgefüllt.');
        }
        if (mb_strlen($username) > 20) {
            return $this->error('Der Name darf höchstens 20 Zeichen lang sein.');
        }
        $mailProblem = Mail::problem($mail);
        if ($mailProblem !== null) {
            return $this->error($mailProblem);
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
        $db->query('UPDATE `users` SET `u_nick` = ?, `u_pass` = ?, `u_mail` = ?, `u_updatenote` = ? WHERE `u_id` = ?', [$nick, $passwordHash, $mail, self::checked('updatenote'), $userId]);
        $db->query('UPDATE `user_bots` SET `u_name` = ? WHERE `u_id` = ?', [$nick, $userId]);
        return $this->render([['type' => 'success', 'text' => 'Die Einstellungen wurden gespeichert!']]);
    }

    public function confirmDelete(): Response
    {
        return $this->deletePage([]);
    }

    public function delete(): Response
    {
        $db = $this->app->db;
        if ($db->exists('SELECT `b_name` FROM `bots` WHERE `b_master` = ?', [$this->userId()])) {
            return $this->deletePage([['type' => 'error', 'text' => 'Du bist noch Master von mind. einem Bot! Du musst ihn entweder abgeben oder löschen.']]);
        }
        $userId = $this->userId();
        $db->transaction(static function ($db) use ($userId): void {
            $db->query('DELETE FROM `users` WHERE `u_id` = ?', [$userId]);
            $db->query('DELETE FROM `user_bots` WHERE `u_id` = ?', [$userId]);
        });
        Session::logout();
        return Response::redirect('/start');
    }

    private function error(string $text): Response
    {
        return $this->render([['type' => 'error', 'text' => $text]]);
    }

    /** @param list<array{type: string, text: string}> $notes */
    private function render(array $notes): Response
    {
        $user = $this->app->db->one('SELECT `u_nick`, `u_mail`, `u_updatenote` FROM `users` WHERE `u_id` = ?', [$this->userId()]) ?? [];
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
