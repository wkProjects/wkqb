<?php

declare(strict_types=1);

namespace Wkqb\Tests\Web;

use PHPUnit\Framework\Attributes\DataProvider;
use Wkqb\Tests\Support\FakeWebkicks;
use Wkqb\Tests\Support\RestoresSeedBot;
use Wkqb\Tests\Support\TestDatabase;
use Wkqb\Tests\Support\WebTestCase;

/**
 * The settings pages of the bot as its master: every page renders, and a normal save is
 * written to the database and shown again. The seeded bot is restored before every test.
 * (Saves with empty or missing fields are in KnownBugsTest, the master and removebot pages in BotOwnershipTest.)
 */
final class BotSettingsTest extends WebTestCase
{
    use RestoresSeedBot;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::rememberSeedBot();
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->restoreSeedBot();
        $this->loginAs();
    }

    /** @return iterable<string, array{string}> */
    public static function pages(): iterable
    {
        foreach (['config', 'quotes', 'quotelist', 'hangman', 'wordmix', 'points', 'quiz', 'greetings', 'cmds', 'ki', 'calendar', 'log', 'master'] as $page) {
            yield $page => [$page];
        }
    }

    #[DataProvider('pages')]
    public function testPageRenders(string $page): void
    {
        if ($page === 'hangman') {
            // the default output "text" leaves $color undefined
            TestDatabase::run('UPDATE `bots` SET `b_hmout` = ? WHERE `b_id` = ?', ['gerade:ff6600', TestDatabase::BOT_ID]);
        }

        $response = $this->browser->get("admin/{$page}/" . TestDatabase::BOT_PUBLIC_ID);

        $this->assertOk($response, $page);
        $this->assertStringContainsString('für ' . TestDatabase::BOT_NAME, $response->body);
        if (!in_array($page, ['quotelist', 'log'], true)) {
            $this->assertStringContainsString('name="token"', $response->body);
        }
    }

    public function testConfig(): void
    {
        $response = $this->browser->submit('admin/config/' . TestDatabase::BOT_PUBLIC_ID, [
            'autostart' => '1', 'guestmode' => '2', 'canstartgames' => '3', 'cmdsign' => '?', 'jointext' => 'Hallo zusammen',
        ]);

        $this->assertOk($response);
        $this->assertStringContainsString('Die Einstellungen wurden gespeichert', $response->body);
        $bot = $this->bot();
        $this->assertSame(1, (int) $bot['b_autostart']);
        $this->assertSame(2, (int) $bot['b_guestmode']);
        $this->assertSame(3, (int) $bot['b_canstartgames']);
        $this->assertSame('?', $bot['b_cmdsign']);
        $this->assertSame('Hallo zusammen', $bot['b_jointext']);

        $page = $this->browser->get('admin/config/' . TestDatabase::BOT_PUBLIC_ID)->body;
        $this->assertStringContainsString('value="Hallo zusammen"', $page);
        $this->assertStringContainsString('<option value="2" selected="selected">', $page);
    }

    public function testConfigUncheckedAutostartIsSavedAsZero(): void
    {
        TestDatabase::run('UPDATE `bots` SET `b_autostart` = 1 WHERE `b_id` = ?', [TestDatabase::BOT_ID]);

        $this->browser->submit('admin/config/' . TestDatabase::BOT_PUBLIC_ID, ['guestmode' => '0', 'canstartgames' => '0', 'cmdsign' => '!', 'jointext' => '']);

        $this->assertSame(0, (int) $this->bot()['b_autostart']);
    }

    /** @return iterable<string, array{string, string}> */
    public static function commandSigns(): iterable
    {
        yield 'empty' => ['', '!'];
        yield 'slash is reserved for chat commands' => ['/', '!'];
        yield 'slash with spaces' => [' /x', '!'];
        yield 'dot' => ['.', '.'];
    }

    #[DataProvider('commandSigns')]
    public function testConfigCommandSign(string $given, string $stored): void
    {
        $this->browser->submit('admin/config/' . TestDatabase::BOT_PUBLIC_ID, ['guestmode' => '0', 'canstartgames' => '0', 'cmdsign' => $given, 'jointext' => '']);

        $this->assertSame($stored, $this->bot()['b_cmdsign']);
    }

    public function testConfigNewPasswordIsCheckedAgainstTheChat(): void
    {
        $before = $this->bot();

        $response = $this->browser->submit('admin/config/' . TestDatabase::BOT_PUBLIC_ID, ['newpw' => 'falsch', 'guestmode' => '0', 'canstartgames' => '0', 'cmdsign' => '!', 'jointext' => 'neu']);

        $this->assertOk($response);
        $this->assertStringContainsString('Das angegebene Bot-Passwort ist nicht korrekt', $response->body);
        $this->assertSame($before['b_sodium_pw'], $this->bot()['b_sodium_pw']);
        $this->assertNotSame('neu', $this->bot()['b_jointext']);
    }

    public function testConfigNewPasswordIsEncrypted(): void
    {
        $before = $this->bot();

        $response = $this->browser->submit('admin/config/' . TestDatabase::BOT_PUBLIC_ID, ['newpw' => FakeWebkicks::PASSWORD, 'guestmode' => '0', 'canstartgames' => '0', 'cmdsign' => '!', 'jointext' => '']);

        $this->assertOk($response);
        $this->assertStringContainsString('Die Einstellungen wurden gespeichert', $response->body);
        $after = $this->bot();
        $this->assertNotSame($before['b_sodium_nonce'], $after['b_sodium_nonce']);
        $this->assertNotSame(FakeWebkicks::PASSWORD, $after['b_sodium_pw']);
        $key = (string) base64_decode(\Wkqb\Tests\Support\WebServer::SODIUM_KEY, true);
        $this->assertSame(
            FakeWebkicks::PASSWORD,
            sodium_crypto_stream_xor((string) base64_decode((string) $after['b_sodium_pw']), (string) base64_decode((string) $after['b_sodium_nonce']), $key),
        );
        $this->assertStringNotContainsString(FakeWebkicks::PASSWORD, $response->body);
    }

    public function testQuotes(): void
    {
        $response = $this->browser->submit('admin/quotes/' . TestDatabase::BOT_PUBLIC_ID, [
            'interval' => '0,30', 'hours' => '8-16', 'quotes' => "Eins\r\nZwei\r\nDrei", 'prefix' => '[%THIS%/%TOTAL%] ', 'suffix' => ' :)',
        ]);

        $this->assertOk($response);
        $this->assertStringContainsString('Die Einstellungen wurden gespeichert', $response->body);
        $bot = $this->bot();
        $this->assertSame('0,30', $bot['b_interval']);
        $this->assertSame('8-16', $bot['b_hours']);
        $this->assertSame("Eins\r\nZwei\r\nDrei", $bot['b_quotes']);
        $this->assertSame('[%THIS%/%TOTAL%] ', $bot['b_prefix']);
        $this->assertSame(' :)', $bot['b_suffix']);

        $list = $this->browser->get('admin/quotelist/' . TestDatabase::BOT_PUBLIC_ID);
        $this->assertOk($list);
        $this->assertStringContainsString('<li>Zwei', $list->body);
    }

    public function testQuotesWithoutIntervalAreRejected(): void
    {
        $response = $this->browser->submit('admin/quotes/' . TestDatabase::BOT_PUBLIC_ID, ['interval' => '', 'hours' => '*', 'quotes' => 'neu', 'prefix' => '', 'suffix' => '']);

        $this->assertOk($response);
        $this->assertStringContainsString('Du musst ein Intervall angeben', $response->body);
        $this->assertSame("Erster Spruch\nZweiter Spruch", $this->bot()['b_quotes']);
    }

    public function testQuotelistShowsTheQuotes(): void
    {
        $response = $this->browser->get('admin/quotelist/' . TestDatabase::BOT_PUBLIC_ID);

        $this->assertOk($response);
        $this->assertStringContainsString('<li>Erster Spruch</li>', $response->body);
        $this->assertStringContainsString('<li>Zweiter Spruch</li>', $response->body);
    }

    public function testHangman(): void
    {
        $response = $this->browser->submit('admin/hangman/' . TestDatabase::BOT_PUBLIC_ID, [
            'hmshow' => '1', 'hmwords' => "Kirsche\r\nApfel\r\nBirne 2\r\nApfel\r\nGrosse Bohne\r\n", 'imgSet' => 'handgemalt', 'imgColor' => '#00FF00',
        ]);

        $this->assertOk($response);
        $this->assertStringContainsString('Die Einstellungen wurden gespeichert', $response->body);
        $this->assertStringContainsString('"Birne 2" enthielt ungültige Zeichen', $response->body);
        $bot = $this->bot();
        $this->assertSame("Apfel\nGrosse Bohne\nKirsche", $bot['b_hmwords']);
        $this->assertSame(1, (int) $bot['b_hmshow']);
        $this->assertSame('handgemalt:00ff00', $bot['b_hmout']);
        $this->assertStringContainsString('value="00ff00"', $response->body);
        $this->assertStringContainsString("<option value=\"handgemalt\" selected='selected'>", $response->body);
    }

    public function testHangmanSmilies(): void
    {
        $response = $this->browser->submit('admin/hangman/' . TestDatabase::BOT_PUBLIC_ID, ['hmwords' => 'Apfel', 'imgSet' => 'smilies', 'imgColor' => '']);

        $this->assertOk($response);
        $this->assertSame('smilies', $this->bot()['b_hmout']);
        $this->assertStringContainsString("<option value=\"smilies\" selected='selected'>", $response->body);
    }

    public function testWordmix(): void
    {
        $response = $this->browser->submit('admin/wordmix/' . TestDatabase::BOT_PUBLIC_ID, [
            'wmshow' => '1', 'wmhint' => '1', 'wmwords' => "Spaziergang\r\nHaus\r\nKartoffel\r\nAb12cdefg\r\n",
        ]);

        $this->assertOk($response);
        $this->assertStringContainsString('Die Einstellungen wurden gespeichert', $response->body);
        $this->assertStringContainsString('"Haus" ist zu kurz', $response->body);
        $this->assertStringContainsString('"Ab12cdefg" enthielt ungültige Zeichen', $response->body);
        $bot = $this->bot();
        $this->assertSame("Kartoffel\nSpaziergang", $bot['b_wmwords']);
        $this->assertSame(1, (int) $bot['b_wmshow']);
        $this->assertSame(1, (int) $bot['b_wmhint']);
        $this->assertStringContainsString("name=\"wmhint\" id=\"wmhint\"", $response->body);
    }

    public function testPointsAreEditedOnlyWhereChanged(): void
    {
        TestDatabase::run("INSERT INTO `points` (`b_id`, `p_key`, `p_name`, `p_points`) VALUES (?, 'anna', 'Anna', 22), (?, 'bernd', 'Bernd', 17), (?, 'cleo', 'Cleo', 3)", [TestDatabase::BOT_ID, TestDatabase::BOT_ID, TestDatabase::BOT_ID]);
        try {
            $page = $this->browser->get('admin/points/' . TestDatabase::BOT_PUBLIC_ID);
            $this->assertMatchesRegularExpression('#<td>1\.</td>\s*<td>Anna<#', $page->body);
            $this->assertMatchesRegularExpression('#<td>2\.</td>\s*<td>Bernd<#', $page->body);

            // Anna was shown with 17, the bot has handed out 5 more since: unchanged rows are not written
            $response = $this->browser->submit('admin/points/' . TestDatabase::BOT_PUBLIC_ID, [
                'active' => '1',
                'name' => ['Anna', 'Bernd', 'Cleo'],
                'before' => ['17', '17', '3'],
                'points' => ['17', '20', '3'],
                'delete' => [2 => '1'],
                'newname' => 'Dora',
                'newpoints' => '4',
            ]);

            $this->assertOk($response);
            $this->assertStringContainsString('Die Einstellungen wurden gespeichert', $response->body);
            $this->assertSame(['Anna' => 22, 'Bernd' => 20, 'Dora' => 4], $this->points());
            $this->assertSame(1, (int) $this->bot()['b_pointsactive']);

            // a new entry adds to existing points
            $this->browser->submit('admin/points/' . TestDatabase::BOT_PUBLIC_ID, ['active' => '1', 'newname' => 'DORA', 'newpoints' => '6']);
            $this->assertSame(['Anna' => 22, 'Bernd' => 20, 'DORA' => 10], $this->points());
        } finally {
            TestDatabase::run('DELETE FROM `points`');
        }
    }

    public function testPointsRejectInvalidInput(): void
    {
        TestDatabase::run("INSERT INTO `points` (`b_id`, `p_key`, `p_name`, `p_points`) VALUES (?, 'anna', 'Anna', 5)", [TestDatabase::BOT_ID]);
        try {
            foreach (['abc', '-3', '1.5', '10000000000'] as $value) {
                $response = $this->browser->submit('admin/points/' . TestDatabase::BOT_PUBLIC_ID, ['active' => '1', 'name' => ['Anna'], 'before' => ['5'], 'points' => [$value]]);
                $this->assertStringContainsString('Die Punkte von Anna sind ungültig', $response->body, $value);
            }
            foreach (['Jürgen', 'a b', str_repeat('x', 51)] as $name) {
                $response = $this->browser->submit('admin/points/' . TestDatabase::BOT_PUBLIC_ID, ['active' => '1', 'newname' => $name, 'newpoints' => '3']);
                $this->assertStringContainsString('Der Name ist ungültig', $response->body, $name);
            }
            foreach (['', '0', 'x'] as $value) {
                $response = $this->browser->submit('admin/points/' . TestDatabase::BOT_PUBLIC_ID, ['active' => '1', 'newname' => 'Bernd', 'newpoints' => $value]);
                $this->assertStringContainsString('Die Punkte für Bernd sind ungültig', $response->body, $value);
            }
            // rows with a name that isn't a nick are skipped
            $this->browser->submit('admin/points/' . TestDatabase::BOT_PUBLIC_ID, ['active' => '1', 'name' => ['a b'], 'before' => ['1'], 'points' => ['2']]);
            $this->assertSame(['Anna' => 5], $this->points());
        } finally {
            TestDatabase::run('DELETE FROM `points`');
        }
    }

    public function testPointsCanBeSwitchedOffAndReset(): void
    {
        TestDatabase::run("INSERT INTO `points` (`b_id`, `p_key`, `p_name`, `p_points`) VALUES (?, 'anna', 'Anna', 5), ('other00000', 'bert', 'Bert', 3)", [TestDatabase::BOT_ID]);
        try {
            $response = $this->browser->submit('admin/points/' . TestDatabase::BOT_PUBLIC_ID, []);
            $this->assertSame(0, (int) $this->bot()['b_pointsactive']);
            $this->assertStringNotContainsString("checked='checked' name=\"active\"", $response->body);

            $response = $this->browser->submit('admin/points/' . TestDatabase::BOT_PUBLIC_ID, ['active' => '1', 'reset' => '1', 'newname' => 'Dora', 'newpoints' => '4']);
            $this->assertStringContainsString('Alle Punkte wurden zurückgesetzt', $response->body);
            $this->assertStringContainsString('Bisher hat noch niemand Punkte gesammelt', $response->body);
            $this->assertSame([], $this->points(), 'the reset wins over other changes');
            $this->assertSame(1, (int) $this->bot()['b_pointsactive']);
            $this->assertSame(3, (int) TestDatabase::value('SELECT `p_points` FROM `points` WHERE `b_id` = ?', ['other00000']), 'other bots keep theirs');
        } finally {
            TestDatabase::run('DELETE FROM `points`');
        }
    }

    /** @return array<string, int> the points of the bot by name */
    private function points(): array
    {
        $points = [];
        foreach (TestDatabase::pdo()->query("SELECT `p_name`, `p_points` FROM `points` WHERE `b_id` = '" . TestDatabase::BOT_ID . "' ORDER BY `p_key`") ?: [] as $row) {
            $points[(string) $row['p_name']] = (int) $row['p_points'];
        }
        return $points;
    }

    public function testWordmixCheckboxesOff(): void
    {
        TestDatabase::run('UPDATE `bots` SET `b_wmshow` = 1, `b_wmhint` = 1 WHERE `b_id` = ?', [TestDatabase::BOT_ID]);

        $this->browser->submit('admin/wordmix/' . TestDatabase::BOT_PUBLIC_ID, ['wmwords' => 'Kartoffel']);

        $this->assertSame(0, (int) $this->bot()['b_wmshow']);
        $this->assertSame(0, (int) $this->bot()['b_wmhint']);
    }

    public function testQuiz(): void
    {
        $response = $this->browser->submit('admin/quiz/' . TestDatabase::BOT_PUBLIC_ID, [
            'quiztitles' => ['', 'Hauptstädte', 'Tiere', 'Kaputt'],
            'quizquestions' => ['', "Deutschland?%SEP%Frankreich?", "Hund?\r\nKatze?", "Eins?\r\nZwei?"],
            'quizanswers' => ['', 'Berlin%SEP%Paris', "Wuff\r\nMiau", 'Nur eine'],
            'quizshow' => '1',
        ]);

        $this->assertOk($response);
        $this->assertStringContainsString('stimmt im Quiz "Kaputt" nicht überein', $response->body);
        $this->assertStringContainsString('Die Einstellungen wurden gespeichert', $response->body);
        $bot = $this->bot();
        $this->assertSame("Hauptstädte\nTiere", $bot['b_quiztitles']);
        $this->assertSame("Deutschland?%SEP%Frankreich?\nHund?%SEP%Katze?", $bot['b_quizquestions']);
        $this->assertSame("Berlin%SEP%Paris\nWuff%SEP%Miau", $bot['b_quizanswers']);
        $this->assertSame(1, (int) $bot['b_quizshow']);
        $this->assertStringContainsString('value="Tiere"', $response->body);
        $this->assertStringContainsString(">Hund?\nKatze?</textarea>", $response->body);
    }

    public function testGreetings(): void
    {
        $response = $this->browser->submit('admin/greetings/' . TestDatabase::BOT_PUBLIC_ID, [
            'hitext' => 'Willkommen!', 'wbtext' => 'Schön, dass du wieder da bist',
            'greetname' => ['', 'Frank', 'Anna'],
            'greethello' => ['', 'Hallo Frank!', ''],
            'greetwb' => ['', '', 'Hi Anna'],
        ]);

        $this->assertOk($response);
        $this->assertStringContainsString('Die Einstellungen wurden gespeichert', $response->body);
        $bot = $this->bot();
        $this->assertSame('Willkommen!', $bot['b_hitext']);
        $this->assertSame('Schön, dass du wieder da bist', $bot['b_wbtext']);
        $this->assertSame("Frank\nAnna", $bot['b_greetname']);
        $this->assertSame("Hallo Frank!\nEMPTY", $bot['b_greethello']);
        $this->assertSame("EMPTY\nHi Anna", $bot['b_greetwb']);
        $this->assertStringContainsString('value="Hallo Frank!"', $response->body);
        $this->assertStringNotContainsString('value="EMPTY"', $response->body);
    }

    public function testCmds(): void
    {
        $response = $this->browser->submit('admin/cmds/' . TestDatabase::BOT_PUBLIC_ID, [
            'cmdname' => ['', '!Greet', 'ohneausgabe'],
            'cmdout' => ['', 'Hallo %1!', ''],
            'cmdfluest' => ['0', '1', '0'],
            'cmdlevel' => ['0', '2', '0'],
        ]);

        $this->assertOk($response);
        $this->assertStringContainsString('Die Einstellungen wurden gespeichert', $response->body);
        $bot = $this->bot();
        $this->assertSame('greet', $bot['b_owncmds']);
        $this->assertSame('Hallo %1!', $bot['b_cmdout']);
        $this->assertSame('1', $bot['b_cmdfluest']);
        $this->assertSame('2', $bot['b_cmdlevel']);
        $this->assertStringContainsString('value="greet"', $response->body);
        $this->assertStringContainsString('<option value="2" selected="selected">', $response->body);
    }

    public function testKi(): void
    {
        $response = $this->browser->submit('admin/ki/' . TestDatabase::BOT_PUBLIC_ID, [
            'kifluest' => '1',
            'kireg' => ['', 'hallo bot', '^wie geht.s'],
            'kiout' => ['', 'Hi!', 'Gut, danke'],
            'kimode' => ['0', '0', '1'],
            'kibname' => ['0', '1', '0'],
            'kigmode' => ['0', '0', '1'],
        ]);

        $this->assertOk($response);
        $this->assertStringContainsString('Die Einstellungen wurden gespeichert', $response->body);
        $bot = $this->bot();
        $this->assertSame("hallo bot\n^wie geht.s", $bot['b_kireg']);
        $this->assertSame("Hi!\nGut, danke", $bot['b_kiout']);
        $this->assertSame("0\n1", $bot['b_kimode']);
        $this->assertSame("1\n0", $bot['b_kibname']);
        $this->assertSame("0\n1", $bot['b_kigmode']);
        $this->assertSame(1, (int) $bot['b_kifluest']);
        $this->assertStringContainsString('value="^wie geht.s"', $response->body);
        $this->assertStringContainsString('name="kifluest" id="kifluest"', $response->body);
    }

    /** Text that looks like an HTML entity is stored as typed, not decoded. */
    public function testEntitiesAreStoredAsTyped(): void
    {
        $id = TestDatabase::BOT_PUBLIC_ID;
        $this->browser->submit("admin/greetings/{$id}", ['hitext' => '', 'wbtext' => '', 'greetname' => ['a&amp;b'], 'greethello' => ['&lt;3'], 'greetwb' => ['']]);
        $this->browser->submit("admin/quiz/{$id}", ['quiztitles' => ['&quot;Q&quot;'], 'quizquestions' => ['1 &lt; 2?'], 'quizanswers' => ['ja']]);
        $this->browser->submit("admin/ki/{$id}", ['kireg' => ['&lt;b&gt;'], 'kiout' => ['&amp;'], 'kimode' => ['1'], 'kibname' => ['0'], 'kigmode' => ['0']]);

        $bot = $this->bot();
        $this->assertSame('a&amp;b', $bot['b_greetname']);
        $this->assertSame('&lt;3', $bot['b_greethello']);
        $this->assertSame('&quot;Q&quot;', $bot['b_quiztitles']);
        $this->assertSame('1 &lt; 2?', $bot['b_quizquestions']);
        $this->assertSame('&lt;b&gt;', $bot['b_kireg']);
        $this->assertSame('&amp;', $bot['b_kiout']);
    }

    public function testCalendar(): void
    {
        $response = $this->browser->submit('admin/calendar/' . TestDatabase::BOT_PUBLIC_ID, [
            'tactiontext' => ['', 'Frohe Weihnachten'],
            'tactionminute' => ['', '0'],
            'tactionhour' => ['', '12'],
            'tactionday' => ['', '24'],
            'tactionmonth' => ['', '12'],
            'tactionwday' => ['', '*'],
            'tactionyear' => ['', '*'],
        ]);

        $this->assertOk($response);
        $this->assertStringContainsString('Die Einstellungen wurden gespeichert', $response->body);
        $bot = $this->bot();
        $this->assertSame('Frohe Weihnachten', $bot['b_tactiontexts']);
        $this->assertSame('0 12 24 12 * *', $bot['b_tactiontimes']);
        $this->assertStringContainsString('value="Frohe Weihnachten"', $response->body);
    }

    public function testCalendarRejectsGarbageInTimeFields(): void
    {
        $response = $this->browser->submit('admin/calendar/' . TestDatabase::BOT_PUBLIC_ID, [
            'tactiontext' => ['x'], 'tactionminute' => ['0;DROP'], 'tactionhour' => ['1-5'], 'tactionday' => ['*'],
            'tactionmonth' => ['1,2'], 'tactionwday' => ['a'], 'tactionyear' => ['20x26'],
        ]);

        $this->assertStringContainsString('Der Eintrag "x" hat eine ungültige Zeitangabe', $response->body);
        $this->assertSame('', $this->bot()['b_tactiontimes']);
        $this->assertSame('', $this->bot()['b_tactiontexts']);
    }

    public function testLogShowsEntriesNewestFirst(): void
    {
        TestDatabase::run("INSERT INTO `system_logs` (`timestamp`, `bot`, `level`, `logger`, `message`) VALUES ('2026-01-01 10:00:00', ?, 'INFO', 'Bot', 'Älteste Meldung')", [TestDatabase::BOT_ID]);
        TestDatabase::run("INSERT INTO `system_logs` (`timestamp`, `bot`, `level`, `logger`, `message`) VALUES ('2026-01-02 10:00:00', ?, 'ERROR', 'Admin-Panel', 'Neueste Meldung')", [TestDatabase::BOT_ID]);
        TestDatabase::run("INSERT INTO `system_logs` (`timestamp`, `bot`, `level`, `logger`, `message`) VALUES ('2026-01-03 10:00:00', 'fremder123', 'INFO', 'Bot', 'Fremde Meldung')");

        $response = $this->browser->get('admin/log/' . TestDatabase::BOT_PUBLIC_ID);

        $this->assertOk($response);
        $this->assertStringContainsString('Neueste Meldung', $response->body);
        $this->assertStringContainsString('Älteste Meldung', $response->body);
        $this->assertStringNotContainsString('Fremde Meldung', $response->body);
        $this->assertLessThan(strpos($response->body, 'Älteste Meldung'), strpos($response->body, 'Neueste Meldung'));
        $this->assertStringContainsString('class="logging-error"', $response->body);
        $this->assertStringContainsString('2026-01-02 11:00:00', $response->body, 'German time (CET) of 10:00 UTC');
    }

    public function testQuizPageShowsExistingQuiz(): void
    {
        $response = $this->browser->get('admin/quiz/' . TestDatabase::BOT_PUBLIC_ID);

        $this->assertOk($response);
        $this->assertStringContainsString('value="Hauptstädte"', $response->body);
        $this->assertStringContainsString(">Deutschland?\nFrankreich?</textarea>", $response->body);
    }

    public function testMasterPageShowsBotIdAndManagers(): void
    {
        $response = $this->browser->get('admin/master/' . TestDatabase::BOT_PUBLIC_ID);

        $this->assertOk($response);
        $this->assertStringContainsString('Die Bot-ID ist ' . TestDatabase::BOT_ID, $response->body);
        // managers are listed by their current nick, the checkbox carries the user id; not the master
        $this->assertStringContainsString('name="managers[]" id="manager_' . TestDatabase::COMANAGER_ID . '"', $response->body);
        $this->assertStringContainsString(TestDatabase::COMANAGER . ' (ID)', $response->body);
        $this->assertStringNotContainsString('id="manager_' . TestDatabase::MASTER_ID . '"', $response->body);
    }
}
