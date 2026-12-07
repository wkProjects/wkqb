<?php

declare(strict_types=1);

namespace Wkqb;

use Closure;

use function Symfony\Component\Clock\now;

/**
 * Processes the password reset requests queued by /passwort (Controller\PasswordController): looks up the
 * account by nickname or e-mail address, creates a one-time token (only its SHA-256 hash is stored) and
 * mails the link. Run every minute by the console command cron:password-resets.
 */
final readonly class PasswordResetMailer
{
    /** A link is valid for one hour */
    public const VALIDITY = 60 * 60;
    /** No new mail while a link is younger than 10 minutes */
    private const RESEND_AFTER = 10 * 60;
    /** Requests per run, so a flood can't make one run endless */
    private const BATCH_SIZE = 100;

    /** @param Closure(string, array<string, string|int>): string $path path of a named route (App::path()) */
    public function __construct(private Database $db, private Mail $mail, private string $siteUrl, private Closure $path)
    {
    }

    /** @return array{requests: int, sent: int} */
    public function sendLinks(): array
    {
        $requests = $this->db->all('SELECT `r_id`, `r_login` FROM `reset_requests` ORDER BY `r_id` LIMIT ' . self::BATCH_SIZE);
        $done = [];
        $sent = 0;
        foreach ($requests as $request) {
            // remove first: a request that fails is not retried forever (the user can simply ask again)
            $this->db->query('DELETE FROM `reset_requests` WHERE `r_id` = ?', [$request['r_id']]);

            $login = trim(is_string($request['r_login']) ? $request['r_login'] : '');
            $key = mb_strtolower($login);
            if ($login === '' || isset($done[$key])) {
                continue;   // same nickname/address requested several times in this batch
            }
            $done[$key] = true;

            $column = str_contains($login, '@') ? 'u_mail' : 'u_nick';
            $accounts = $this->db->all("SELECT `u_id`, `u_nick`, `u_mail`, `u_reset_expires` FROM `users` WHERE `{$column}` = ? AND `u_mail` != ''", [$login]);
            foreach ($accounts as $account) {
                // a link was sent less than RESEND_AFTER ago: don't send another one
                $expires = $account['u_reset_expires'];
                if (is_numeric($expires) && (int) $expires - self::VALIDITY + self::RESEND_AFTER > now()->getTimestamp()) {
                    continue;
                }
                $token = bin2hex(random_bytes(32));
                $this->db->query('UPDATE `users` SET `u_reset_hash` = ?, `u_reset_expires` = ? WHERE `u_id` = ?', [hash('sha256', $token), now()->getTimestamp() + self::VALIDITY, $account['u_id']]);
                $nick = is_string($account['u_nick']) ? $account['u_nick'] : '';
                $text = "Hallo {$nick},\n\n"
                    . "für deinen Account auf {$this->siteUrl}/ wurde ein neues Passwort angefordert.\n"
                    . "Über diesen Link kannst du innerhalb der nächsten Stunde ein neues Passwort festlegen:\n\n"
                    . $this->siteUrl . ($this->path)('password_form', ['token' => $token]) . "\n\n"
                    . 'Der Link funktioniert nur einmal. Wenn du kein neues Passwort angefordert hast, kannst du diese Mail ignorieren – dein bisheriges Passwort bleibt gültig.';
                try {
                    $this->mail->send(is_string($account['u_mail']) ? $account['u_mail'] : '', 'Neues Passwort für wkQB.de', $text);
                    $sent++;
                } catch (\Throwable $e) {
                    error_log("password reset: mail for u_id {$account['u_id']} failed: " . $e->getMessage());
                }
            }
        }
        return ['requests' => count($requests), 'sent' => $sent];
    }
}
