<?php

declare(strict_types=1);

namespace Wkqb\Bot;

use WkProjects\WebCore\Database;

/**
 * The log of a bot (table system_logs), shown to its managers on the "Log" page.
 */
final readonly class BotLog
{
    public const LEVELS = ['DEBUG', 'INFO', 'WARN', 'ERROR'];

    public function __construct(private Database $db)
    {
    }

    public function write(string $botId, string $level, string $logger, string $message): void
    {
        $level = strtoupper($level);
        if (!in_array($level, self::LEVELS, true)) {
            throw new \InvalidArgumentException("Invalid log level '{$level}'.");
        }
        $this->db->query(
            'INSERT INTO system_logs (`bot`, `logger`, `level`, `message`) VALUES (?, ?, ?, ?)',
            [$botId, mb_substr($logger, 0, 64), $level, mb_strimwidth($message, 0, 255, '…')],
        );
    }

    /**
     * Number of entries of the logger in the last $seconds, e.g. crashes in the last 24 hours.
     * The database computes the window, as it also sets the timestamps.
     */
    public function countRecent(string $botId, string $logger, int $seconds): int
    {
        $row = $this->db->one(
            'SELECT COUNT(*) AS `count` FROM system_logs WHERE `bot` = ? AND `logger` = ? AND `timestamp` >= NOW() - INTERVAL ? SECOND',
            [$botId, $logger, $seconds],
        );
        return (int) ($row['count'] ?? 0);
    }

    /** @return int number of deleted entries */
    public function deleteOlderThan(int $days): int
    {
        return $this->db->query('DELETE FROM system_logs WHERE `timestamp` < CURRENT_DATE() - INTERVAL ? DAY', [$days])->rowCount();
    }
}
