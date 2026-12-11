<?php

declare(strict_types=1);

namespace Wkqb\Bot;

use WkProjects\WebCore\Database;

/**
 * The points the chatters win in the games of a bot (table `points`), and whether the bot hands them
 * out at all (bots.b_pointsactive). The bot changes them through /api/points.php.
 *
 * Names are compared case-insensitively, as everywhere in the bot: `p_key` is the lower-case name,
 * `p_name` the spelling of the last change. Webkicks nicks only consist of a-z, digits and "_";
 * "-" is reserved for nicks of the Webkicks team, who can join a chat for support. A total never drops below 0, and a chatter without
 * points has no row.
 */
final readonly class Points
{
    public const MAX_NAME_LENGTH = 50;
    /** Points per single change, in either direction */
    public const MAX_CHANGE = 1_000_000;
    private const MAX_TOTAL = 2_000_000_000;

    public function __construct(private Database $db)
    {
    }

    /** A Webkicks nick (see above) */
    public static function isValidName(string $name): bool
    {
        return preg_match('/^[A-Za-z0-9_-]{1,' . self::MAX_NAME_LENGTH . '}$/D', $name) === 1;
    }

    public static function key(string $name): string
    {
        return strtolower($name);
    }

    /** null if the bot doesn't exist */
    public function isActive(string $botId): ?bool
    {
        $active = $this->db->value('SELECT `b_pointsactive` FROM `bots` WHERE `b_id` = ?', [$botId]);
        return $active === null ? null : (bool) $active;
    }

    public function setActive(string $botId, bool $active): void
    {
        $this->db->query('UPDATE `bots` SET `b_pointsactive` = ? WHERE `b_id` = ?', [(int) $active, $botId]);
    }

    /**
     * The best chatters, most points first. Equal points share a rank, the next rank follows without a gap
     * (1, 1, 2), as in the old bot.
     *
     * @return list<array{rank: int, name: string, points: int}>
     */
    public function toplist(string $botId, int $limit): array
    {
        $limit = max(1, $limit);
        $rows = $this->db->all(
            "SELECT DENSE_RANK() OVER (ORDER BY `p_points` DESC) AS `rank`, `p_name`, `p_points` FROM `points`
             WHERE `b_id` = ? ORDER BY `p_points` DESC, `p_key` LIMIT {$limit}",
            [$botId],
        );
        return array_map(
            static fn (array $row): array => ['rank' => (int) $row['rank'], 'name' => (string) $row['p_name'], 'points' => (int) $row['p_points']],
            $rows,
        );
    }

    /**
     * The points of one chatter and their rank in the toplist (null without points).
     *
     * @return array{name: string, points: int, rank: int|null}
     */
    public function of(string $botId, string $name): array
    {
        $row = $this->db->one('SELECT `p_name`, `p_points` FROM `points` WHERE `b_id` = ? AND `p_key` = ?', [$botId, self::key($name)]);
        if ($row === null) {
            return ['name' => $name, 'points' => 0, 'rank' => null];
        }
        $points = (int) $row['p_points'];
        $better = (int) $this->db->value('SELECT COUNT(DISTINCT `p_points`) FROM `points` WHERE `b_id` = ? AND `p_points` > ?', [$botId, $points]);
        return ['name' => (string) $row['p_name'], 'points' => $points, 'rank' => $better + 1];
    }

    /**
     * Adds (or, if negative, takes away) points; the caller validates names and amounts.
     *
     * @param array<string, int> $changes name => points
     * @return array<string, int> name => new total, for every name of $changes
     */
    public function add(string $botId, array $changes): array
    {
        return $this->db->transaction(static function (Database $db) use ($botId, $changes): array {
            $totals = [];
            foreach ($changes as $name => $points) {
                $name = (string) $name;
                $db->query(
                    'INSERT INTO `points` (`b_id`, `p_key`, `p_name`, `p_points`) VALUES (?, ?, ?, LEAST(GREATEST(?, 0), ?))
                     ON DUPLICATE KEY UPDATE `p_name` = VALUES(`p_name`), `p_points` = LEAST(GREATEST(`p_points` + ?, 0), ?)',
                    [$botId, self::key($name), $name, $points, self::MAX_TOTAL, $points, self::MAX_TOTAL],
                );
            }
            foreach (array_keys($changes) as $name) {
                $totals[(string) $name] = (int) $db->value('SELECT `p_points` FROM `points` WHERE `b_id` = ? AND `p_key` = ?', [$botId, self::key((string) $name)]);
            }
            $db->query('DELETE FROM `points` WHERE `b_id` = ? AND `p_points` = 0', [$botId]);
            return $totals;
        });
    }

    /** Sets the points of one chatter; 0 removes them from the toplist. */
    public function set(string $botId, string $name, int $points): void
    {
        $points = max(0, min(self::MAX_TOTAL, $points));
        if ($points === 0) {
            $this->db->query('DELETE FROM `points` WHERE `b_id` = ? AND `p_key` = ?', [$botId, self::key($name)]);
            return;
        }
        $this->db->query(
            'INSERT INTO `points` (`b_id`, `p_key`, `p_name`, `p_points`) VALUES (?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE `p_name` = VALUES(`p_name`), `p_points` = VALUES(`p_points`)',
            [$botId, self::key($name), $name, $points],
        );
    }

    /** @return int number of chatters who lost their points */
    public function reset(string $botId): int
    {
        return $this->db->query('DELETE FROM `points` WHERE `b_id` = ?', [$botId])->rowCount();
    }
}
