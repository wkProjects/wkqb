<?php

declare(strict_types=1);

namespace Wkqb\Controller;

use Symfony\Component\HttpFoundation\Response;
use WkProjects\WebCore\Database;
use WkProjects\WebCore\DuplicateKeyException;
use WkProjects\WebCore\Mail;
use WkProjects\WebCore\Password;
use WkProjects\WebCore\StaleAccountException;
use WkProjects\WebCore\Users;

/**
 * The account of the logged-in user: /changedata (name, password, e-mail) and /delete.
 * Changing the password or the e-mail address (with which the password can be reset) needs the current password.
 */
final class AccountController extends Controller
{
    public const WRONG_PASSWORD = 'Das aktuelle Passwort ist falsch. Nach mehreren Fehlversuchen sind Login und Änderungen für 15 Minuten gesperrt.';
    private const NICK_TAKEN = 'Dieser Username ist leider schon vergeben.';
    private const MAIL_TAKEN = 'Diese eMail-Adresse wird bereits benutzt.';

    public function show(): Response
    {
        return $this->render([]);
    }

    public function save(): Response
    {
        $userId = $this->userId();
        $user = $this->account();
        if ($user === null) {
            return $this->staleAccount();
        }
        $users = $this->app->users();
        $session = $this->app->session();
        $version = $session->passwordVersion();
        $expectedMail = $user['mail'];
        $nick = Users::normalizeNick($this->post('username'));
        $mail = trim($this->post('usermail'));
        $problem = match (Users::nickProblem($nick)) {
            'empty' => 'Es wurden nicht alle Felder ausgefüllt.',
            'too_long' => 'Der Name darf höchstens ' . Users::MAX_NICK . ' Zeichen lang sein.',
            null => Mail::problem($mail),
        };
        if ($problem !== null) {
            return $this->error($problem);
        }
        // Keep the original spelling on case-only edits.
        if (mb_strtolower($nick) === mb_strtolower($user['nick'])) {
            $nick = $user['nick'];
        } elseif ($users->nickExists($nick, $userId)) {
            return $this->error(self::NICK_TAKEN);
        }

        $newPassword = $this->post('userpass');
        if ($newPassword !== '') {
            $problem = Password::problem($newPassword, $this->post('userpass2'));
            if ($problem !== null) {
                return $this->error($problem);
            }
        }
        // Confirm outside the transaction and before revealing whether the address is taken.
        if (($newPassword !== '' || $mail !== $expectedMail) && !$this->app->auth()->confirm($userId, $this->post('currentpass'))) {
            return $this->error(self::WRONG_PASSWORD);
        }
        if ($mail !== $expectedMail && $users->mailInUse($mail, $userId)) {
            return $this->error(self::MAIL_TAKEN);
        }

        try {
            $this->app->db->transaction(static function (Database $db) use ($users, $userId, $mail, $expectedMail, $version, $nick, $newPassword): void {
                $users->updateAccount($userId, $mail, $expectedMail, $version, $nick);
                if ($newPassword !== '') {
                    $users->changePassword($userId, $newPassword, $version);
                }
                $db->query('UPDATE `user_bots` SET `u_name` = ? WHERE `u_id` = ?', [$nick, $userId]);
            });
        } catch (StaleAccountException) {
            return $this->staleAccount();
        } catch (DuplicateKeyException $e) {
            return $this->error(match ($e->key) {
                Users::KEY_NICK => self::NICK_TAKEN,
                Users::KEY_MAIL => self::MAIL_TAKEN,
                default => throw $e,
            });
        }
        if ($newPassword !== '') {
            $session->refreshPasswordVersion($version + 1);
        }
        return $this->render([['type' => 'success', 'text' => 'Die Einstellungen wurden gespeichert!']]);
    }

    public function confirmDelete(): Response
    {
        return $this->deletePage([]);
    }

    public function delete(): Response
    {
        $userId = $this->userId();
        try {
            $deleted = $this->app->db->transaction(function (Database $db) use ($userId): bool {
                // Transfers and new bot claims lock this same account before assigning a master.
                $this->lockMemberNick();
                if ($db->exists('SELECT 1 FROM `bots` WHERE `b_master` = ? LIMIT 1', [$userId])) {
                    return false;
                }
                $this->app->users()->delete($userId);
                $db->query('DELETE FROM `user_bots` WHERE `u_id` = ?', [$userId]);
                return true;
            });
        } catch (StaleAccountException) {
            return $this->staleAccount();
        }
        if (!$deleted) {
            return $this->deletePage([['type' => 'error', 'text' => 'Du bist noch Master von mind. einem Bot! Du musst ihn entweder abgeben oder löschen.']]);
        }
        $this->app->session()->logout();
        return $this->redirectToRoute('start');
    }

    private function error(string $text): Response
    {
        return $this->render([['type' => 'error', 'text' => $text]]);
    }

    /** @return array{nick: string, mail: string}|null */
    private function account(): ?array
    {
        $row = $this->app->db->one('SELECT `nick`, `mail` FROM `users` WHERE `id` = ?', [$this->userId()]);
        return $row === null ? null : ['nick' => (string) $row['nick'], 'mail' => (string) $row['mail']];
    }

    /** @param list<array{type: string, text: string}> $notes */
    private function render(array $notes): Response
    {
        $user = $this->account();
        if ($user === null) {
            return $this->staleAccount();
        }
        return $this->page('account/changedata.html.twig', [
            'form' => $user,
            'maxNick' => Users::MAX_NICK,
            'notes' => $notes,
        ]);
    }

    /** @param list<array{type: string, text: string}> $notes */
    private function deletePage(array $notes): Response
    {
        return $this->page('account/delete.html.twig', ['notes' => $notes]);
    }
}
