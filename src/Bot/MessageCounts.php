<?php

declare(strict_types=1);

namespace Wkqb\Bot;

use WkProjects\WebCore\Database;

/**
 * What the bots read in their chats and what they send, counted by kind: running totals of all bots together (table
 * message_counts), shown on /metrics as wkqb_messages_total, and the same counts per day (table message_counts_daily),
 * because the monitoring only keeps its history for some days. The days are for looking back at a month or a year:
 *
 *     SELECT `kind`, SUM(`count`) FROM `message_counts_daily` WHERE `day` BETWEEN '2027-01-01' AND '2027-12-31' GROUP BY `kind`;
 *
 * The bots report what they counted since their last report (/api/stats.php, see
 * Wkqb\Controller\ApiController::stats()); only numbers, no texts or names. Nothing is kept per bot.
 */
final readonly class MessageCounts
{
    /**
     * The kinds, as wkqb-python counts them (wkqb.stats there). Every chat line of others a bot reads counts as
     * exactly one kind, and so does every line a bot sends (the "own" kinds). The commands count whether or not the
     * sender was allowed to use them.
     */
    public const KINDS = [
        'custom_command',  // a command the managers entered in the web interface
        'system',          // !ping, !reload, !level, !ignore, …
        'quote',           // !quote, !zitat, !suche
        'points',          // !mypoints, !toplist, and the commands that manage the points
        'hangman',
        'wordmix',
        'quiz',            // !quiz, and right answers sent as normal messages
        'timebomb',        // !zeitbombe, !schneide, !cheat
        'potato',          // !kartoffel, !wurf
        'unknown_command',
        'ki',              // a KI entry reacted
        'other',           // messages, whispers and /me lines the bot did nothing with
        'login',           // somebody else logged in
        'own',             // what the bot sent: answers, greetings, game lines, …; not the two below, no chat commands
        'own_quote',       // a quote the bot sent by its schedule (not the answer to !quote)
        'own_calendar',    // a calendar message
    ];

    /** Per kind in one report; a bot reports about once a minute */
    public const MAX_COUNT = 1_000_000;

    /** The days are days in this time zone, which is also the bots' (Wkqb\Kubernetes\BotManifests::pod()) */
    private const TIMEZONE = 'Europe/Berlin';

    public function __construct(private Database $db)
    {
    }

    /**
     * Adds to the totals and to the day of $at, which is when the report arrived: a bot reports about once a minute,
     * so that is the day of the messages, give or take a minute at midnight. Kinds that aren't in KINDS are left
     * out, so a newer bot can report more than this version shows.
     *
     * @param array<string, int> $counts
     */
    public function add(array $counts, \DateTimeImmutable $at): void
    {
        $counts = array_filter(array_intersect_key($counts, array_flip(self::KINDS)), static fn (int $count): bool => $count > 0);
        if ($counts === []) {
            return;
        }
        // always in the same order, so two reports at once can't lock each other out
        ksort($counts);
        $day = $at->setTimezone(new \DateTimeZone(self::TIMEZONE))->format('Y-m-d');
        $total = [];
        $daily = [];
        foreach ($counts as $kind => $count) {
            array_push($total, $kind, $count);
            array_push($daily, $day, $kind, $count);
        }
        // both or neither: the days add up to the totals
        $this->db->transaction(static function (Database $db) use ($counts, $total, $daily): void {
            $db->query(
                'INSERT INTO `message_counts` (`kind`, `total`) VALUES ' . implode(', ', array_fill(0, count($counts), '(?, ?)'))
                . ' ON DUPLICATE KEY UPDATE `total` = `total` + VALUES(`total`)',
                $total,
            );
            $db->query(
                'INSERT INTO `message_counts_daily` (`day`, `kind`, `count`) VALUES ' . implode(', ', array_fill(0, count($counts), '(?, ?, ?)'))
                . ' ON DUPLICATE KEY UPDATE `count` = `count` + VALUES(`count`)',
                $daily,
            );
        });
    }

    /**
     * The totals of all kinds, 0 for those nothing was reported for yet.
     *
     * @return array<string, int>
     */
    public function totals(): array
    {
        $totals = array_fill_keys(self::KINDS, 0);
        foreach ($this->db->all('SELECT `kind`, `total` FROM `message_counts`') as $row) {
            if (array_key_exists((string) $row['kind'], $totals)) {
                $totals[(string) $row['kind']] = (int) $row['total'];
            }
        }
        return $totals;
    }
}
