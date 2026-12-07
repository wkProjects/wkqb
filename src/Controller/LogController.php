<?php

declare(strict_types=1);

namespace Wkqb\Controller;

use Symfony\Component\HttpFoundation\Response;

/**
 * /admin/log/{id}: the system log of the bot (read only), newest first.
 */
final class LogController extends Controller
{
    public function show(string $id): Response
    {
        $bot = $this->ownBot($id);
        if ($bot === null) {
            return $this->redirectToRoute('member_admin_start');
        }
        $logs = [];
        $rows = $this->app->db->all('SELECT UNIX_TIMESTAMP(`timestamp`) AS `time`, `level`, `logger`, `message` FROM `system_logs` WHERE `bot` = ? ORDER BY `timestamp` DESC', [$bot['id']]);
        foreach ($rows as $row) {
            $logs[] = [
                // German time (bootstrap.php); the database session runs in UTC
                'timestamp' => date('Y-m-d H:i:s', (int) $row['time']),
                'level' => (string) $row['level'],
                'class' => strtolower((string) $row['level']),
                'logger' => (string) $row['logger'],
                'message' => (string) $row['message'],
            ];
        }
        return $this->botPage('bots/log.html.twig', $bot, ['logs' => $logs]);
    }
}
