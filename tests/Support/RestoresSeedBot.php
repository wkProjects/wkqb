<?php

declare(strict_types=1);

namespace Wkqb\Tests\Support;

/**
 * For web tests that change columns of the seeded bot: remembers the seeded row once per class
 * and writes it back (and empties the log) before every test, which is much cheaper than
 * recreating the database. Call restoreSeedBot() from setUp() and rememberSeedBot() from setUpBeforeClass().
 */
trait RestoresSeedBot
{
    /** @var array<string, mixed> */
    private static array $seedBot = [];

    private static function rememberSeedBot(): void
    {
        self::$seedBot = TestDatabase::row('SELECT * FROM `bots` WHERE `b_id` = ?', [TestDatabase::BOT_ID]) ?? [];
    }

    private function restoreSeedBot(): void
    {
        $columns = array_keys(self::$seedBot);
        TestDatabase::run(
            'UPDATE `bots` SET ' . implode(', ', array_map(static fn (string $c): string => "`{$c}` = ?", $columns)) . ' WHERE `b_id` = ?',
            [...array_values(self::$seedBot), TestDatabase::BOT_ID],
        );
        TestDatabase::run('DELETE FROM `system_logs`');
    }

    /** @return array<string, mixed> the current row of the seeded bot */
    private function bot(): array
    {
        return TestDatabase::row('SELECT * FROM `bots` WHERE `b_id` = ?', [TestDatabase::BOT_ID]) ?? [];
    }
}
