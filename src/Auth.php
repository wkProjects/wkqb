<?php

declare(strict_types=1);

namespace Wkqb;

/** Logging in with nickname and password and starting the login session. */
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

    /** Check nickname and password and log in. Returns null on success, otherwise the message to show. */
    public function attempt(string $nick, string $password): ?string
    {
        $account = $this->db->one('SELECT `u_id`, `u_pass`, `u_login_failures`, `u_login_locked_until` FROM `users` WHERE `u_nick` = ? LIMIT 1', [$nick]);

        if ($account === null || (int) $account['u_login_locked_until'] > time()) {
            // Unknown or locked: the password is not checked at all (no guessing during the lock), but the time is the same
            // @phpstan-ignore function.resultUnused (only called for its running time)
            password_verify($password, self::DUMMY_HASH);
            return self::ERROR;
        }
        $id = (int) $account['u_id'];
        $hash = (string) $account['u_pass'];
        if (!password_verify($password, $hash)) {
            $failures = (int) $account['u_login_failures'] + 1;
            if ($failures >= self::MAX_FAILURES) {
                $this->db->query('UPDATE `users` SET `u_login_failures` = 0, `u_login_locked_until` = ? WHERE `u_id` = ?', [time() + self::LOCK_SECONDS, $id]);
            } else {
                $this->db->query('UPDATE `users` SET `u_login_failures` = ? WHERE `u_id` = ?', [$failures, $id]);
            }
            return self::ERROR;
        }

        $this->db->query('UPDATE `users` SET `u_last_login` = CURRENT_TIMESTAMP, `u_login_failures` = 0, `u_login_locked_until` = NULL WHERE `u_id` = ?', [$id]);
        if (Password::needsRehash($hash)) {
            $this->db->query('UPDATE `users` SET `u_pass` = ? WHERE `u_id` = ?', [Password::hash($password), $id]);
        }
        Session::login($id);
        return null;
    }
}
