<?php

declare(strict_types=1);

namespace Wkqb\Controller;

use Wkqb\Http\Response;

/**
 * /admin/log/{id}: the system log of the bot (read only), newest first.
 */
final class LogController extends Controller
{
    /** @param array<string, string> $params */
    public function show(array $params): Response
    {
        $bot = $this->ownBot($params['id'] ?? null);
        if ($bot === null) {
            return Response::redirect('/admin/start');
        }
        $logs = [];
        foreach ($this->app->db->fetchAll('SELECT `timestamp`, `level`, `logger`, `message` FROM `system_logs` WHERE `bot` = ? ORDER BY `timestamp` DESC', [$bot['id']]) as $row) {
            $logs[] = [
                'timestamp' => (string) $row['timestamp'],
                'level' => (string) $row['level'],
                'class' => strtolower((string) $row['level']),
                'logger' => (string) $row['logger'],
                'message' => (string) $row['message'],
            ];
        }
        return $this->botPage('bots/log.html.twig', $bot, ['logs' => $logs]);
    }
}
