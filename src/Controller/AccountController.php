<?php

declare(strict_types=1);

namespace Wkqb\Controller;

use Symfony\Component\HttpFoundation\Response;
use WkProjects\WebCore\Mail;
use WkProjects\WebCore\Password;

/**
 * The account of the logged-in user: /changedata (name, password, e-mail) and /delete.
 * Changing the password or the e-mail address (with which the password can be reset) needs the current password.
 */
final class AccountController extends Controller
{
    public const WRONG_PASSWORD = 'Das aktuelle Passwort ist falsch. Nach mehreren Fehlversuchen sind Login und Änderungen für 15 Minuten gesperrt.';

    public function show(): Response
    {
        return $this->render([]);
    }

    public function save(): Response
    {
        $db = $this->app->db;
        $userId = $this->userId();
        $user = $db->one('SELECT * FROM `users` WHERE `u_id` = ?', [$userId]);
        $username = trim($this->post('username'));
        $mail = trim($this->post('usermail'));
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
        if (mb_strtolower($username) !== mb_strtolower((string) $user['u_nick'])) {
            if ($db->exists('SELECT `u_id` FROM `users` WHERE `u_nick` = ?', [$username])) {
                return $this->error('Dieser Username ist leider schon vergeben.');
            }
            $nick = $username;
        } else {
            $nick = (string) $user['u_nick'];
        }
        // an empty password field keeps the current password
        $newPassword = $this->post('userpass');
        if ($newPassword !== '') {
            $problem = Password::problem($newPassword, $this->post('userpass2'));
            if ($problem !== null) {
                return $this->error($problem);
            }
        }
        // before the check whether the address is taken, so that doesn't answer without the password either
        if (($newPassword !== '' || $mail !== (string) $user['u_mail']) && !$this->app->auth()->confirm($userId, $this->post('currentpass'))) {
            return $this->error(self::WRONG_PASSWORD);
        }
        // another account's address, in any case (the collation ignores it); the own one in other case is a change
        if (!empty($mail) && $mail !== $user['u_mail'] && $db->exists('SELECT `u_id` FROM `users` WHERE `u_mail` = ? AND `u_id` != ?', [$mail, $userId])) {
            return $this->error('Diese eMail-Adresse wird bereits benutzt.');
        }
        // the password only if it changes, so this can't write back an older hash (e.g. one replaced by a reset meanwhile)
        $passwordHash = $newPassword === '' ? null : Password::hash($newPassword);
        $mailChanged = $mail !== (string) $user['u_mail'];
        $session = $this->app->session();
        $version = (int) $session->value('u_password_version');
        $saved = $db->transaction(static function ($db) use ($nick, $mail, $mailChanged, $passwordHash, $userId, $version): bool {
            // A concurrent reset or password change wins over this stale form.
            if ($passwordHash !== null) {
                $changed = $db->query(
                    'UPDATE `users` SET `u_pass` = ?, `u_password_version` = `u_password_version` + 1,
                        `u_reset_hash` = NULL, `u_reset_expires` = NULL WHERE `u_id` = ? AND `u_password_version` = ?',
                    [$passwordHash, $userId, $version],
                );
                if ($changed->rowCount() !== 1) {
                    return false;
                }
            }
            $db->query('UPDATE `users` SET `u_nick` = ?, `u_mail` = ? WHERE `u_id` = ?', [$nick, $mail, $userId]);
            if ($mailChanged && $passwordHash === null) {
                // a reset link went to the old address, which may be why it is changed: it stops working
                $db->query('UPDATE `users` SET `u_reset_hash` = NULL, `u_reset_expires` = NULL WHERE `u_id` = ?', [$userId]);
            }
            $db->query('UPDATE `user_bots` SET `u_name` = ? WHERE `u_id` = ?', [$nick, $userId]);
            return true;
        });
        if (!$saved) {
            $session->logout();
            return $this->redirectToRoute('start', status: 303);
        }
        if ($passwordHash !== null) {
            $session->login($userId, ['u_password_version' => $version + 1]);
        }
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
        $this->app->session()->logout();
        return $this->redirectToRoute('start');
    }

    private function error(string $text): Response
    {
        return $this->render([['type' => 'error', 'text' => $text]]);
    }

    /** @param list<array{type: string, text: string}> $notes */
    private function render(array $notes): Response
    {
        $user = $this->app->db->one('SELECT `u_nick`, `u_mail` FROM `users` WHERE `u_id` = ?', [$this->userId()]) ?? [];
        return $this->page('account/changedata.html.twig', [
            'form' => [
                'nick' => (string) ($user['u_nick'] ?? ''),
                'mail' => (string) ($user['u_mail'] ?? ''),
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
