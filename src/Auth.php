<?php

declare(strict_types=1);

namespace Wkqb;

use function Symfony\Component\Clock\now;

/** Logging in with nickname and password and starting the login session; confirming the password of a logged-in user. */
final readonly class Auth
{
    /** After this many wrong passwords the account is locked for LOCK_SECONDS. Per account, because behind the proxy there is no reliable client IP. */
    public const MAX_FAILURES = 5;
    public const LOCK_SECONDS = 15 * 60;
    /**
     * Argon2id hash of a random, unknown password with the same parameters as Password::ARGON_PARAMS. Checked for
     * unknown nicknames and locked accounts, so every attempt takes the same time.
     */
    private const DUMMY_HASH = '$argon2id$v=19$m=16384,t=6,p=4$TzguTUkzaTBaNTg1R25kTg$nmvmVH87ogx6oeyY0pDZ+aQpJlXN8VTsZ4sbt7Dt1Nc';
    /** One message for unknown nickname, wrong password and lock, so nobody can find out which nicknames exist */
    public const ERROR = 'Nickname oder Passwort ist falsch. Nach mehreren Fehlversuchen ist der Login für 15 Minuten gesperrt.';

    public function __construct(private Database $db)
    {
    }

    /** Check nickname and password and log in to $session. Returns null on success, otherwise the message to show. */
    public function attempt(string $nick, string $password, Session $session): ?string
    {
        $account = $this->db->one('SELECT `u_id`, `u_pass`, `u_login_failures`, `u_login_locked_until` FROM `users` WHERE `u_nick` = ? LIMIT 1', [$nick]);
        if (!$this->verify($account, $password)) {
            return self::ERROR;
        }
        $id = (int) $account['u_id'];
        $this->db->query('UPDATE `users` SET `u_last_login` = CURRENT_TIMESTAMP, `u_login_failures` = 0, `u_login_locked_until` = NULL WHERE `u_id` = ?', [$id]);
        if (Password::needsRehash((string) $account['u_pass'])) {
            $this->db->query('UPDATE `users` SET `u_pass` = ? WHERE `u_id` = ?', [Password::hash($password), $id]);
        }
        $session->login($id);
        return null;
    }

    /**
     * The current password of a logged-in user, asked for before changing the password or e-mail address. Wrong
     * passwords count towards the same lock as at login, so a taken-over session can't be used to guess it.
     */
    public function confirm(int $userId, string $password): bool
    {
        $account = $this->db->one('SELECT `u_id`, `u_pass`, `u_login_failures`, `u_login_locked_until` FROM `users` WHERE `u_id` = ?', [$userId]);
        if (!$this->verify($account, $password)) {
            return false;
        }
        $this->db->query('UPDATE `users` SET `u_login_failures` = 0, `u_login_locked_until` = NULL WHERE `u_id` = ?', [$userId]);
        return true;
    }

    /**
     * Whether the password is the account's, counting wrong ones (MAX_FAILURES lock it for LOCK_SECONDS).
     *
     * @param array<string, mixed>|null $account its row with u_id, u_pass, u_login_failures and u_login_locked_until
     * @phpstan-assert-if-true !null $account
     */
    private function verify(?array $account, string $password): bool
    {
        if ($account === null || (int) $account['u_login_locked_until'] > now()->getTimestamp()) {
            // Unknown or locked: the password is not checked at all (no guessing during the lock), but the time is the same
            // @phpstan-ignore function.resultUnused (only called for its running time)
            password_verify($password, self::DUMMY_HASH);
            return false;
        }
        $id = (int) $account['u_id'];
        if (!password_verify($password, (string) $account['u_pass'])) {
            $failures = (int) $account['u_login_failures'] + 1;
            if ($failures >= self::MAX_FAILURES) {
                $this->db->query('UPDATE `users` SET `u_login_failures` = 0, `u_login_locked_until` = ? WHERE `u_id` = ?', [now()->getTimestamp() + self::LOCK_SECONDS, $id]);
            } else {
                $this->db->query('UPDATE `users` SET `u_login_failures` = ? WHERE `u_id` = ?', [$failures, $id]);
            }
            return false;
        }
        return true;
    }
}
