<?php

declare(strict_types=1);

namespace Wkqb\Controller;

use Symfony\Component\HttpFoundation\Response;
use WkProjects\WebCore\Password;

/**
 * Password reset in two steps (as in wkstats):
 *  1. /passwort          – request a link by nickname or e-mail address. The request only goes into the
 *                          `reset_requests` queue; cron:password-resets looks up the account and sends
 *                          the mail. So the page does the same work whether an account exists or not.
 *  2. /passwort/{token}  – set a new password via the link from the mail.
 * Only the SHA-256 hash of the token is stored; the link is valid for one hour and works once.
 * A successful POST redirects (303) to /passwort?gesendet or ?gespeichert, so reloading doesn't resubmit.
 */
final class PasswordController extends Controller
{
    /** Variables every render of password.html.twig gets, so the template needs no "is defined" checks. */
    private const DEFAULTS = ['form' => null, 'done' => null, 'error' => null, 'token' => null, 'nick' => null, 'minLength' => Password::MIN_LENGTH];

    public function request(): Response
    {
        $done = match (true) {
            $this->request->query->has('gesendet') => 'sent',
            $this->request->query->has('gespeichert') => 'saved',
            default => null,
        };
        return $this->passwordPage(['form' => $done === null ? 'request' : null, 'done' => $done]);
    }

    public function sendLink(): Response
    {
        $input = trim($this->post('login'));
        if ($input === '') {
            return $this->passwordPage(['form' => 'request', 'error' => 'Bitte gib deinen Nickname oder deine E-Mail-Adresse ein.'], 422);
        }
        $this->app->passwordReset()->queueRequest($input);
        return $this->redirectToRoute('password', status: 303, query: 'gesendet');
    }

    public function resetForm(string $token): Response
    {
        $account = $this->app->passwordReset()->accountForToken($token);
        if ($account === null) {
            return $this->invalidLink();
        }
        return $this->resetPage($token, $account);
    }

    public function reset(string $token): Response
    {
        $reset = $this->app->passwordReset();
        $account = $reset->accountForToken($token);
        if ($account === null) {
            return $this->invalidLink();
        }
        $pass1 = $this->post('passwort1');
        $problem = Password::problem($pass1, $this->post('passwort2'));
        if ($problem !== null) {
            return $this->resetPage($token, $account, $problem);
        }
        // Commit session revocation together with consumption of the single-use link.
        $saved = $this->app->db->transaction(static function ($db) use ($reset, $token, $account, $pass1): bool {
            if (!$reset->resetPassword($token, $account['id'], $pass1)) {
                return false;
            }
            $db->query('UPDATE `users` SET `u_password_version` = `u_password_version` + 1 WHERE `u_id` = ?', [$account['id']]);
            return true;
        });
        if (!$saved) {
            return $this->invalidLink();
        }
        return $this->redirectToRoute('password', status: 303, query: 'gespeichert');
    }

    /** @param array{id: int, nick: string} $account */
    private function resetPage(string $token, array $account, ?string $error = null): Response
    {
        return $this->passwordPage(['form' => 'reset', 'token' => $token, 'nick' => $account['nick'], 'error' => $error], $error === null ? 200 : 422);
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
