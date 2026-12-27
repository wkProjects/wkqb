<?php

declare(strict_types=1);

namespace Wkqb\Tests\Unit\Bot;

use PHPUnit\Framework\TestCase;
use Wkqb\Bot\ConfigExporter;
use Wkqb\Bot\ExportedConfig;

final class ConfigExporterTest extends TestCase
{
    /**
     * A bot row as the web interface stores it (see tests/fixtures/dev-seed.sql).
     *
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private static function bot(array $overrides = []): array
    {
        return $overrides + [
            'b_id' => 'abcdef1234',
            'b_guestmode' => 1,
            'b_jointext' => 'Hallo Leute!',
            'b_interval' => '0,30',
            'b_hours' => '*',
            'b_prefix' => '',
            'b_suffix' => '[%THIS%/%TOTAL%]',
            'b_quotes' => "Erster Spruch\r\nZweiter Spruch\r\n\r\n",
            'b_tactiontexts' => null,
            'b_tactiontimes' => null,
            'b_hitext' => 'Hallo %USER%!',
            'b_wbtext' => 'wb %USER%!',
            'b_greetname' => null,
            'b_greethello' => null,
            'b_greetwb' => null,
            'b_chatmaster' => 'Linus',
            'b_admins' => null,
            'b_mods' => null,
            'b_ignored' => null,
            'b_owncmds' => null,
            'b_cmdout' => null,
            'b_cmdfluest' => null,
            'b_cmdlevel' => null,
            'b_kireg' => null,
            'b_kiout' => null,
            'b_kimode' => null,
            'b_kibname' => null,
            'b_kigmode' => null,
            'b_kifluest' => 1,
            'b_hmwords' => null,
            'b_hmshow' => 0,
            'b_wmwords' => null,
            'b_wmshow' => 1,
            'b_quiztitles' => null,
            'b_quizquestions' => null,
            'b_quizanswers' => null,
            'b_quizshow' => 0,
        ];
    }

    /**
     * @param array<string, mixed> $overrides
     */
    private static function export(array $overrides = [], string $now = '2026-11-25 12:00', ?string $siteUrl = 'https://wkqb.de'): ExportedConfig
    {
        return (new ConfigExporter($siteUrl))->export(self::bot($overrides), new \DateTimeImmutable($now));
    }

    public function testGameSettings(): void
    {
        $config = self::export(['b_cmdsign' => ' # ', 'b_canstartgames' => '2', 'b_wmhint' => 1, 'b_kifluest' => 0])->config;

        self::assertSame('#', $config['command_sign']);
        self::assertSame(2, $config['can_start_games']);
        self::assertTrue($config['wordmix']['hint']);
        self::assertFalse($config['pattern']['whisper']);
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function invalidCommandSigns(): iterable
    {
        yield 'empty' => [''];
        yield 'null' => [null];
        yield 'chat command' => ['/x'];
        yield 'too long' => ['123456'];
        yield 'space' => ['a b'];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('invalidCommandSigns')]
    public function testInvalidCommandSignsBecomeTheDefault(mixed $sign): void
    {
        self::assertSame('!', self::export(['b_cmdsign' => $sign])->config['command_sign']);
    }

    public function testCanStartGamesIsALevel(): void
    {
        self::assertSame(4, self::export(['b_canstartgames' => 9])->config['can_start_games']);
        self::assertSame(0, self::export(['b_canstartgames' => -1])->config['can_start_games']);
    }

    public function testHangmanPictures(): void
    {
        self::assertSame(
            '<img src="https://wkqb.de/hangman/gerade/ff6600/hm{n}.gif">',
            self::export(['b_hmout' => 'gerade:ff6600'])->config['hangman']['picture'],
        );
        self::assertSame(':hangman{n}', self::export(['b_hmout' => 'smilies'])->config['hangman']['picture']);
        self::assertNull(self::export(['b_hmout' => 'text'])->config['hangman']['picture']);
        self::assertNull(self::export(['b_hmout' => 'kaputt:ff6600'])->config['hangman']['picture']);
        self::assertNull(self::export(['b_hmout' => 'gerade:"><script>'])->config['hangman']['picture']);
        // without the site URL there are no image URLs, smilies still work
        self::assertNull(self::export(['b_hmout' => 'gerade:ff6600'], siteUrl: null)->config['hangman']['picture']);
        self::assertSame(':hangman{n}', self::export(['b_hmout' => 'smilies'], siteUrl: null)->config['hangman']['picture']);
    }

    public function testMinimalBotHasEverythingTheBotReads(): void
    {
        $export = self::export();
        $config = json_decode($export->toJson(), true, flags: JSON_THROW_ON_ERROR);

        self::assertSame([], $export->warnings);
        self::assertSame(
            ['bot_id', 'api', 'guest_mode', 'command_sign', 'can_start_games', 'jointext', 'quote', 'calendar', 'greeting', 'users', 'commands', 'pattern', 'hangman', 'wordmix', 'quiz', 'points'],
            array_keys($config),
        );
        self::assertSame(1, $config['guest_mode']);
        self::assertSame('Hallo Leute!', $config['jointext']);
        self::assertSame(
            ['cron' => '0,30 * * * *', 'prefix' => '', 'suffix' => '[%THIS%/%TOTAL%]', 'quotes' => ['Erster Spruch', 'Zweiter Spruch']],
            $config['quote'],
        );
        self::assertSame(['entries' => []], $config['calendar']);
        self::assertSame(['master' => 'Linus', 'admins' => [], 'mods' => [], 'ignored' => []], $config['users']);
        self::assertSame(['list' => []], $config['commands']);
        self::assertSame(['whisper' => true, 'list' => []], $config['pattern']);
        self::assertSame(['show_solution' => false, 'words' => [], 'picture' => null], $config['hangman']);
        self::assertSame(['show_solution' => true, 'words' => [], 'hint' => false], $config['wordmix']);
        self::assertSame('!', $config['command_sign']);
        self::assertSame(0, $config['can_start_games']);
        self::assertSame('abcdef1234', $config['bot_id']);
        self::assertSame([
            'ignored' => 'https://wkqb.de/api/ignored.php?b_id=abcdef1234',
            'points' => 'https://wkqb.de/api/points.php?b_id=abcdef1234',
            'stats' => 'https://wkqb.de/api/stats.php?b_id=abcdef1234',
        ], $config['api']);
        self::assertSame(['show_solution' => false, 'quizzes' => []], $config['quiz']);
    }

    public function testPointsActive(): void
    {
        self::assertSame(['active' => true], self::export()->config['points']);
        self::assertSame(['active' => true], self::export(['b_pointsactive' => 1])->config['points']);
        self::assertSame(['active' => false], self::export(['b_pointsactive' => 0])->config['points']);
        self::assertSame(['active' => false], self::export(['b_pointsactive' => '0'])->config['points']);
    }

    public function testApiUrlsAreNullWithoutSiteUrl(): void
    {
        self::assertSame(['ignored' => null, 'points' => null, 'stats' => null], self::export(siteUrl: null)->config['api']);
    }

    public function testCustomGreetingsAreAnObjectEvenWhenEmpty(): void
    {
        self::assertStringContainsString('"custom": {}', self::export()->toJson());
    }

    public function testInvalidQuoteScheduleDisablesQuotes(): void
    {
        $export = self::export(['b_interval' => '*5']);

        self::assertSame(['cron' => '0 0 * * *', 'prefix' => '', 'suffix' => '[%THIS%/%TOTAL%]', 'quotes' => []], $export->config['quote']);
        self::assertCount(1, $export->warnings);
        self::assertStringContainsString('Sprüche deaktiviert', $export->warnings[0]);
    }

    public function testInvalidQuoteScheduleWithoutQuotesIsNoWarning(): void
    {
        $export = self::export(['b_interval' => '', 'b_quotes' => '']);

        self::assertSame('0 0 * * *', $export->config['quote']['cron']);
        self::assertSame([], $export->warnings);
    }

    public function testWhitespaceInQuoteScheduleIsRemoved(): void
    {
        self::assertSame('0,30 8-16 * * *', self::export(['b_interval' => '0, 30', 'b_hours' => ' 8-16 '])->config['quote']['cron']);
    }

    public function testCalendar(): void
    {
        $export = self::export([
            'b_tactiontexts' => "Kaffee!\nNur 2026\nNur 2027\nKaputt\nZu kurz",
            'b_tactiontimes' => "0 12 * * * *\n0 8 24 12 * 2026\n0 8 24 12 * 2027\n*5 * * * * *\n0 12 * *",
        ]);

        self::assertSame(
            [
                ['message' => 'Kaffee!', 'schedule' => '0 12 * * *'],
                ['message' => 'Nur 2026', 'schedule' => '0 8 24 12 *'],
            ],
            $export->config['calendar']['entries'],
        );
        self::assertSame(
            [
                'Kalendereintrag "Kaputt" ignoriert: ungültige Zeitangabe "*5 * * * * *".',
                'Kalendereintrag "Zu kurz" ignoriert: ungültige Zeitangabe "0 12 * *".',
            ],
            $export->warnings,
        );
    }

    public function testCalendarWithFiveFields(): void
    {
        $export = self::export(['b_tactiontexts' => 'Kaffee!', 'b_tactiontimes' => '0 12 * * 1-5']);

        self::assertSame([['message' => 'Kaffee!', 'schedule' => '0 12 * * 1-5']], $export->config['calendar']['entries']);
    }

    public function testCalendarWithMismatchedColumns(): void
    {
        $export = self::export(['b_tactiontexts' => "a\nb", 'b_tactiontimes' => '0 12 * * * *']);

        self::assertSame([], $export->config['calendar']['entries']);
        self::assertCount(1, $export->warnings);
    }

    public function testCustomGreetingsFallBackToDefaultsForEmptyFields(): void
    {
        $export = self::export([
            'b_greetname' => "Frank\nAnna",
            'b_greethello' => "Hallo Frank!\nEMPTY",
            'b_greetwb' => "EMPTY\nwb Anna!",
        ]);

        self::assertEquals(
            (object) [
                'Frank' => ['hello' => 'Hallo Frank!', 'wb' => 'wb %USER%!'],
                'Anna' => ['hello' => 'Hallo %USER%!', 'wb' => 'wb Anna!'],
            ],
            $export->config['greeting']['custom'],
        );
        self::assertSame([], $export->warnings);
    }

    public function testCustomGreetingsWithMismatchedColumns(): void
    {
        $export = self::export(['b_greetname' => "Frank\nAnna", 'b_greethello' => 'Hallo!', 'b_greetwb' => 'wb!']);

        self::assertEquals(new \stdClass(), $export->config['greeting']['custom']);
        self::assertCount(1, $export->warnings);
    }

    public function testUserListsAreOnePerLine(): void
    {
        $export = self::export([
            'b_admins' => "Anna\r\nBernd\n",
            'b_mods' => "Carl\n\nDora\n",
            'b_ignored' => 'Spammer',
        ]);

        self::assertSame(
            ['master' => 'Linus', 'admins' => ['Anna', 'Bernd'], 'mods' => ['Carl', 'Dora'], 'ignored' => ['Spammer']],
            $export->config['users'],
        );
    }

    public function testCommands(): void
    {
        $export = self::export([
            'b_owncmds' => "greet\nmulti\nempty",
            'b_cmdout' => "Hallo %PARAM%!\nZeile 1%NEW%Zeile 2%NEW%\n%NEW%",
            'b_cmdfluest' => "0\n2\n0",
            'b_cmdlevel' => "0\n3\n1",
        ]);

        self::assertSame(
            [
                ['command' => 'greet', 'reaction' => ['Hallo %PARAM%!'], 'whisper_mode' => 0, 'min_level' => 0],
                ['command' => 'multi', 'reaction' => ['Zeile 1', 'Zeile 2'], 'whisper_mode' => 2, 'min_level' => 3],
            ],
            $export->config['commands']['list'],
        );
    }

    public function testCommandsWithMismatchedColumns(): void
    {
        $export = self::export(['b_owncmds' => "a\nb", 'b_cmdout' => "x\ny", 'b_cmdfluest' => '0', 'b_cmdlevel' => "0\n0"]);

        self::assertSame([], $export->config['commands']['list']);
        self::assertCount(1, $export->warnings);
    }

    public function testPatterns(): void
    {
        $export = self::export([
            'b_kireg' => "guten morgen\n\\d{3}\n(kaputt\n\\p{L}+",
            'b_kiout' => "Morgen %USER%!\nZahl!%NEW%Noch eine Zeile\nx\ny",
            'b_kimode' => "0\n1\n1\n1",
            'b_kibname' => "0\n1\n0\n0",
            'b_kigmode' => "1\n0\n0\n0",
        ]);

        self::assertSame(
            [
                ['pattern' => 'guten morgen', 'type' => 'plain', 'reaction' => ['Morgen %USER%!'], 'needs_bot_name' => false, 'guest_reaction' => true],
                ['pattern' => '\d{3}', 'type' => 'regex', 'reaction' => ['Zahl!', 'Noch eine Zeile'], 'needs_bot_name' => true, 'guest_reaction' => false],
            ],
            $export->config['pattern']['list'],
        );
        self::assertSame(
            [
                'KI-Eintrag "(kaputt" ignoriert: ungültiger regulärer Ausdruck.',
                'KI-Eintrag "\p{L}+" ignoriert: ungültiger regulärer Ausdruck.',
            ],
            $export->warnings,
        );
    }

    public function testInvalidRegexInPlainModeIsKept(): void
    {
        $export = self::export([
            'b_kireg' => '(kaputt',
            'b_kiout' => 'x',
            'b_kimode' => '0',
            'b_kibname' => '0',
            'b_kigmode' => '0',
        ]);

        self::assertCount(1, $export->config['pattern']['list']);
        self::assertSame([], $export->warnings);
    }

    public function testPatternsWithMissingBotNameColumn(): void
    {
        $export = self::export([
            'b_kireg' => "a\nb",
            'b_kiout' => "x\ny",
            'b_kimode' => "0\n0",
            'b_kibname' => '0',
            'b_kigmode' => "0\n0",
        ]);

        self::assertSame([], $export->config['pattern']['list']);
        self::assertCount(1, $export->warnings);
    }

    public function testGameWordsWithoutEmptyLines(): void
    {
        $export = self::export(['b_hmwords' => "Haus\r\n\r\nBaum ", 'b_wmwords' => "\n"]);

        self::assertSame(['Haus', 'Baum'], $export->config['hangman']['words']);
        self::assertSame([], $export->config['wordmix']['words']);
    }

    public function testQuizzes(): void
    {
        $export = self::export([
            'b_quiztitles' => "Hauptstädte\nKaputt\nLeer",
            'b_quizquestions' => "Deutschland?%SEP%Frankreich?\nEine?%SEP%Zwei?\n%SEP%",
            'b_quizanswers' => "Berlin%SEP%Paris\nNur eine\n%SEP%",
            'b_quizshow' => 1,
        ]);

        self::assertSame(
            [
                'show_solution' => true,
                'quizzes' => [
                    ['name' => 'Hauptstädte', 'questions' => [
                        ['question' => 'Deutschland?', 'answer' => 'Berlin'],
                        ['question' => 'Frankreich?', 'answer' => 'Paris'],
                    ]],
                ],
            ],
            $export->config['quiz'],
        );
        self::assertSame(
            ['Quiz "Kaputt" ignoriert: die Anzahl von Fragen und Antworten stimmt nicht überein.'],
            $export->warnings,
        );
    }

    public function testInvalidUtf8DoesNotBreakTheJson(): void
    {
        $json = self::export(['b_jointext' => "Hallo \xFF"])->toJson();

        self::assertStringContainsString('"jointext": "Hallo �"', $json);
    }
}
