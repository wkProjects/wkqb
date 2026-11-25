<?php

declare(strict_types=1);

namespace Wkqb\Controller;

use Wkqb\Http\Response;

/**
 * The cron jobs, called over HTTP by the scheduler (route option "cron", see Wkqb\CronAccess).
 * Both answer with a plain text report.
 */
final class CronController extends Controller
{
    /** A password reset link is valid for one hour */
    private const RESET_VALIDITY = 60 * 60;
    /** No new mail while a link is younger than 10 minutes */
    private const RESET_RESEND_AFTER = 10 * 60;
    /** Requests per run, so a flood can't make one run endless */
    private const RESET_BATCH_SIZE = 100;

    /**
     * /cronscripts/job.php, every few minutes: brings the bots' pods in line with what should run
     * (Wkqb\Bot\BotController::supervise()) and removes log entries older than 30 days.
     *
     * @param array<string, string> $params
     */
    public function job(array $params): Response
    {
        // the Webkicks servers restart at night; bots are left alone meanwhile
        $now = new \DateTimeImmutable();
        if ($now->format('H') === '04' && (int) $now->format('i') >= 25 && (int) $now->format('i') < 35) {
            return self::text("Nächtlicher Neustart der Chatserver, nichts zu tun.\n");
        }

        $start = hrtime(true);
        $output = "Supervising Bots...\n";
        foreach ($this->app->bots->supervise($now) as $line) {
            $output .= $line . "\n";
        }
        $times = ['supervise' => hrtime(true)];

        $output .= "Cleaning Logs...\n";
        $this->app->db->run('DELETE FROM system_logs WHERE timestamp < CURRENT_DATE() - INTERVAL 30 DAY');

        $times['total'] = hrtime(true);
        foreach ($times as $name => $time) {
            $output .= sprintf("%s: %.2f Sekunden\n", $name, ($time - $start) / 1e9);
        }
        return self::text($output);
    }

    /**
     * /cronscripts/password_resets.php, every minute: processes the password reset requests queued by
     * /passwort (PasswordController): looks up the account, creates a one-time token (only its SHA-256
     * hash is stored) and mails the link.
     *
     * @param array<string, string> $params
     */
    public function passwordResets(array $params): Response
    {
        ignore_user_abort(true);
        $db = $this->app->db;
        $baseUrl = $this->app->baseUrl;

        $requests = $db->fetchAll('SELECT `r_id`, `r_login` FROM `reset_requests` ORDER BY `r_id` LIMIT ' . self::RESET_BATCH_SIZE);
        $done = [];
        $sent = 0;
        foreach ($requests as $request) {
            // remove first: a request that fails is not retried forever (the user can simply ask again)
            $db->run('DELETE FROM `reset_requests` WHERE `r_id` = ?', [$request['r_id']]);

            $login = trim((string) $request['r_login']);
            $key = mb_strtolower($login);
            if ($login === '' || isset($done[$key])) {
                continue;   // same nickname/address requested several times in this batch
            }
            $done[$key] = true;

            $column = str_contains($login, '@') ? 'u_mail' : 'u_nick';
            $accounts = $db->fetchAll("SELECT `u_id`, `u_nick`, `u_mail`, `u_reset_expires` FROM `users` WHERE `{$column}` = ? AND `u_mail` != ''", [$login]);
            foreach ($accounts as $account) {
                // a link was sent less than RESET_RESEND_AFTER ago: don't send another one
                if ($account['u_reset_expires'] !== null && (int) $account['u_reset_expires'] - self::RESET_VALIDITY + self::RESET_RESEND_AFTER > time()) {
                    continue;
                }
                $token = bin2hex(random_bytes(32));
                $db->run('UPDATE `users` SET `u_reset_hash` = ?, `u_reset_expires` = ? WHERE `u_id` = ?', [hash('sha256', $token), time() + self::RESET_VALIDITY, $account['u_id']]);
                $text = "Hallo {$account['u_nick']},\n\n"
                    . "für deinen Account auf {$baseUrl}/ wurde ein neues Passwort angefordert.\n"
                    . "Über diesen Link kannst du innerhalb der nächsten Stunde ein neues Passwort festlegen:\n\n"
                    . "{$baseUrl}/passwort/{$token}\n\n"
                    . 'Der Link funktioniert nur einmal. Wenn du kein neues Passwort angefordert hast, kannst du diese Mail ignorieren – dein bisheriges Passwort bleibt gültig.';
                if ($this->app->mail->send((string) $account['u_mail'], 'Neues Passwort für wkqb.de', $text)) {
                    $sent++;
                } else {
                    error_log("password_resets: mail for u_id {$account['u_id']} failed");
                }
            }
        }
        return self::text(count($requests) . " requests, {$sent} mails sent\n");
    }

    private static function text(string $body): Response
    {
        return new Response($body, 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }
}
