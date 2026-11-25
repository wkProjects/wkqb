<?php

declare(strict_types=1);

namespace Wkqb\Controller;

use Wkqb\Http\Response;
use Wkqb\Password;

/**
 * Password reset in two steps (as in wkstats):
 *  1. /passwort          – request a link by nickname or e-mail address. The request only goes into the
 *                          `reset_requests` queue; cron/password_resets.php looks up the account and sends
 *                          the mail. So the page does the same work whether an account exists or not.
 *  2. /passwort/{token}  – set a new password via the link from the mail.
 * Only the SHA-256 hash of the token is stored; the link is valid for one hour and works once.
 * A successful POST redirects (303) to /passwort?gesendet or ?gespeichert, so reloading doesn't resubmit.
 */
final class PasswordController extends Controller
{
    /** Variables every render of password.html.twig gets, so the template needs no "is defined" checks. */
    private const DEFAULTS = ['form' => null, 'done' => null, 'error' => null, 'token' => null, 'nick' => null, 'minLength' => Password::MIN_LENGTH];

    /** @param array<string, string> $params */
    public function request(array $params): Response
    {
        $done = match (true) {
            isset($_GET['gesendet']) => 'sent',
            isset($_GET['gespeichert']) => 'saved',
            default => null,
        };
        return $this->passwordPage(['form' => $done === null ? 'request' : null, 'done' => $done]);
    }

    /** @param array<string, string> $params */
    public function sendLink(array $params): Response
    {
        $input = trim(self::post('login'));
        if ($input === '') {
            return $this->passwordPage(['form' => 'request', 'error' => 'Bitte gib deinen Nickname oder deine E-Mail-Adresse ein.'], 422);
        }
        // Always exactly one INSERT, whether an account exists or not (no timing differences).
        // The answer is the same in every case, so nobody can find out which nicknames or addresses exist.
        $this->app->db->run('INSERT INTO `reset_requests` (`r_login`, `r_time`) VALUES (?, ?)', [mb_substr($input, 0, 100), time()]);
        return Response::redirect('/passwort?gesendet', 303);
    }

    /** @param array<string, string> $params */
    public function resetForm(array $params): Response
    {
        $token = (string) ($params['token'] ?? '');
        $account = $this->account($token);
        if ($account === null) {
            return $this->invalidLink();
        }
        return $this->resetPage($token, $account);
    }

    /** @param array<string, string> $params */
    public function reset(array $params): Response
    {
        $token = (string) ($params['token'] ?? '');
        $account = $this->account($token);
        if ($account === null) {
            return $this->invalidLink();
        }
        $pass1 = self::post('passwort1');
        $problem = Password::problem($pass1, self::post('passwort2'));
        if ($problem !== null) {
            return $this->resetPage($token, $account, $problem);
        }
        // The token condition makes sure the link can only be used once, even with two parallel submits
        $updated = $this->app->db->run(
            'UPDATE `users` SET `u_pass` = ?, `u_reset_hash` = NULL, `u_reset_expires` = NULL WHERE `u_id` = ? AND `u_reset_hash` = ?',
            [Password::hash($pass1), $account['u_id'], hash('sha256', $token)],
        );
        if ($updated->rowCount() !== 1) {
            return $this->invalidLink();
        }
        return Response::redirect('/passwort?gespeichert', 303);
    }

    /** @return array{u_id: int, u_nick: string}|null account for a valid, unexpired token */
    private function account(string $token): ?array
    {
        if (preg_match('/^[0-9a-f]{64}$/D', $token) !== 1) {
            return null;
        }
        $row = $this->app->db->fetch(
            'SELECT `u_id`, `u_nick` FROM `users` WHERE `u_reset_hash` = ? AND `u_reset_expires` >= ? LIMIT 1',
            [hash('sha256', $token), time()],
        );
        return $row === null ? null : ['u_id' => (int) $row['u_id'], 'u_nick' => (string) $row['u_nick']];
    }

    /** @param array{u_id: int, u_nick: string} $account */
    private function resetPage(string $token, array $account, ?string $error = null): Response
    {
        return $this->passwordPage(['form' => 'reset', 'token' => $token, 'nick' => $account['u_nick'], 'error' => $error], $error === null ? 200 : 422);
    }

    /** @param array<string, mixed> $vars */
    private function passwordPage(array $vars, int $status = 200): Response
    {
        return $this->page('password.html.twig', $vars + self::DEFAULTS, $status);
    }

    private function invalidLink(): Response
    {
        return $this->passwordPage(['form' => null, 'done' => 'invalid'], 404);
    }
}
