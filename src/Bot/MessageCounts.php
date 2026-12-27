<?php

declare(strict_types=1);

namespace Wkqb\Bot;

use WkProjects\WebCore\Database;

/**
 * What the bots read in their chats and what they send, counted by kind (table message_counts): running totals of all
 * bots together, shown on /metrics as wkqb_messages_total. The bots report what they counted since their last report
 * (/api/stats.php, see Wkqb\Controller\ApiController::stats()); only numbers, no texts or names.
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

    public function __construct(private Database $db)
    {
    }

    /**
     * Adds to the totals. Kinds that aren't in KINDS are left out, so a newer bot can report more than this
     * version shows.
     *
     * @param array<string, int> $counts
     */
    public function add(array $counts): void
    {
        $counts = array_filter(array_intersect_key($counts, array_flip(self::KINDS)), static fn (int $count): bool => $count > 0);
        if ($counts === []) {
            return;
        }
        // always in the same order, so two reports at once can't lock each other out
        ksort($counts);
        $params = [];
        foreach ($counts as $kind => $count) {
            array_push($params, $kind, $count);
        }
        $this->db->query(
            'INSERT INTO `message_counts` (`kind`, `total`) VALUES ' . implode(', ', array_fill(0, count($counts), '(?, ?)'))
            . ' ON DUPLICATE KEY UPDATE `total` = `total` + VALUES(`total`)',
            $params,
        );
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
