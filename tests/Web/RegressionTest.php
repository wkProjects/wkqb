<?php

declare(strict_types=1);

namespace Wkqb\Tests\Web;

use PHPUnit\Framework\Attributes\DataProvider;
use Wkqb\Tests\Support\Browser;
use Wkqb\Tests\Support\RestoresSeedBot;
use Wkqb\Tests\Support\TestDatabase;
use Wkqb\Tests\Support\WebTestCase;

/**
 * Bugs of the legacy pages that were fixed in step 7, so they stay fixed.
 */
final class RegressionTest extends WebTestCase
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
        TestDatabase::run("INSERT IGNORE INTO `user_bots` (`u_id`, `u_name`, `b_id`, `b_name`, `type`) VALUES (?, ?, ?, ?, 'id')", [TestDatabase::COMANAGER_ID, TestDatabase::COMANAGER, TestDatabase::BOT_ID, TestDatabase::BOT_NAME]);
        $this->loginAs();
    }

    // MasterController

    public function testMasterRemovesAManager(): void
    {
        $response = $this->browser->submit('admin/master/0', $this->masterForm(['managers' => [(string) TestDatabase::COMANAGER_ID]]));

        $this->assertOk($response);
        $this->assertStringContainsString('comanager ist kein Verwalter mehr', $response->body);
        $this->assertNull(TestDatabase::row('SELECT * FROM `user_bots` WHERE `u_id` = ?', [TestDatabase::COMANAGER_ID]));
    }

    public function testMasterSaveKeepsAdminsAndMods(): void
    {
        TestDatabase::run('UPDATE `bots` SET `b_admins` = ?, `b_mods` = ? WHERE `b_id` = ?', ['Anna:Bernd', 'Carl', TestDatabase::BOT_ID]);

        $this->browser->submit('admin/master/0', $this->masterForm(['botha' => 'Frank', 'admins' => "Anna\nBernd", 'mods' => 'Carl']));

        // saved one per line, like the other lists (the old colon format is still read)
        $this->assertSame("Anna\nBernd", $this->bot()['b_admins']);
        $this->assertSame('Carl', $this->bot()['b_mods']);
        $this->assertSame('Frank', $this->bot()['b_chatmaster']);
    }

    public function testMasterEditsTheIgnoreList(): void
    {
        // as the bot's !ignore stores it
        TestDatabase::run('UPDATE `bots` SET `b_ignored` = ? WHERE `b_id` = ?', ["Spam\nAlt", TestDatabase::BOT_ID]);
        $this->assertStringContainsString(">Spam\nAlt</textarea>", $this->browser->get('admin/master/0')->body);

        $this->browser->submit('admin/master/0', $this->masterForm(['ignored' => "Alt\r\n\r\n neu \r\nALT"]));

        $this->assertSame("Alt\nneu", $this->bot()['b_ignored']);
    }

    public function testMasterSaveWithUntickedCheckboxes(): void
    {
        $response = $this->browser->submit('admin/master/0', ['newmaster' => '', 'botha' => 'Frank', 'admins' => '', 'mods' => '']);

        $this->assertOk($response);
        $this->assertSame('Frank', $this->bot()['b_chatmaster']);
    }

    public function testMasterSaveShowsConfirmation(): void
    {
        $response = $this->browser->submit('admin/master/0', $this->masterForm());

        $this->assertStringContainsString('Die Einstellungen wurden gespeichert', $response->body);
    }

    // quiz, cmds, greetings, ki, calendar: saving with nothing left

    public function testQuizWithOnlyRejectedEntries(): void
    {
        $response = $this->browser->submit('admin/quiz/0', ['quiztitles' => ['Kaputt'], 'quizquestions' => ["a\nb"], 'quizanswers' => ['nur eine']]);

        $this->assertOk($response);
        $this->assertStringContainsString('nicht überein', $response->body);
    }

    public function testQuizDeletingAllQuizzes(): void
    {
        $response = $this->browser->submit('admin/quiz/0', ['quiztitles' => [''], 'quizquestions' => [''], 'quizanswers' => ['']]);

        $this->assertOk($response);
        $this->assertSame('', $this->bot()['b_quiztitles']);
    }

    /** @return iterable<string, array{string, array<string, mixed>, list<string>}> */
    public static function emptyLists(): iterable
    {
        yield 'cmds' => ['cmds', ['cmdname' => [''], 'cmdout' => [''], 'cmdfluest' => ['0'], 'cmdlevel' => ['0']], ['b_owncmds', 'b_cmdout']];
        yield 'greetings' => ['greetings', ['hitext' => 'Hi', 'wbtext' => 'WB', 'greetname' => [''], 'greethello' => [''], 'greetwb' => ['']], ['b_greetname', 'b_greethello']];
        yield 'ki' => ['ki', ['kireg' => [''], 'kiout' => [''], 'kimode' => ['0'], 'kibname' => ['0'], 'kigmode' => ['0']], ['b_kireg', 'b_kiout']];
        yield 'calendar' => ['calendar', ['tactiontext' => [''], 'tactionminute' => [''], 'tactionhour' => [''], 'tactionday' => [''], 'tactionmonth' => [''], 'tactionwday' => [''], 'tactionyear' => ['']], ['b_tactiontexts', 'b_tactiontimes']];
    }

    /**
     * @param array<string, mixed> $post
     * @param list<string> $emptied
     */
    #[DataProvider('emptyLists')]
    public function testSavingWithoutAnyEntryEmptiesTheList(string $page, array $post, array $emptied): void
    {
        TestDatabase::run('UPDATE `bots` SET `b_owncmds` = ?, `b_cmdout` = ?, `b_cmdfluest` = ?, `b_cmdlevel` = ?, `b_kireg` = ?, `b_kiout` = ?, `b_kimode` = ?, `b_kibname` = ?, `b_kigmode` = ?, `b_tactiontexts` = ?, `b_tactiontimes` = ? WHERE `b_id` = ?', ['x', 'x', '0', '0', 'x', 'x', '0', '0', '0', 'x', '0 0 1 1 * *', TestDatabase::BOT_ID]);

        $response = $this->browser->submit("admin/{$page}/0", $post);

        $this->assertOk($response);
        foreach ($emptied as $column) {
            $this->assertSame('', $this->bot()[$column], $column);
        }
    }

    // hangman, wordmix

    public function testHangmanWithoutTickedSolution(): void
    {
        TestDatabase::run('UPDATE `bots` SET `b_hmshow` = 1 WHERE `b_id` = ?', [TestDatabase::BOT_ID]);

        $response = $this->browser->submit('admin/hangman/0', ['hmwords' => 'Apfel', 'imgSet' => 'gerade', 'imgColor' => 'ff6600']);

        $this->assertOk($response);
        $this->assertSame(0, (int) $this->bot()['b_hmshow']);
    }

    public function testHangmanPageInTextMode(): void
    {
        $this->assertOk($this->browser->get('admin/hangman/0'));
    }

    public function testHangmanWithEmptyColor(): void
    {
        $response = $this->browser->submit('admin/hangman/0', ['hmshow' => '1', 'hmwords' => 'Apfel', 'imgSet' => 'gerade', 'imgColor' => '']);

        $this->assertOk($response);
        $this->assertSame('gerade:ff6600', $this->bot()['b_hmout']);
    }

    public function testHangmanKeepsUmlauts(): void
    {
        $response = $this->browser->submit('admin/hangman/0', ['hmshow' => '1', 'hmwords' => "Grüne Bohne\nÄpfel", 'imgSet' => 'gerade', 'imgColor' => 'ff6600']);

        $this->assertOk($response);
        $this->assertStringNotContainsString('ungültige Zeichen', $response->body);
        $this->assertSame("Grüne Bohne\nÄpfel", $this->bot()['b_hmwords']);
    }

    public function testWordmixKeepsUmlauts(): void
    {
        $response = $this->browser->submit('admin/wordmix/0', ['wmshow' => '1', 'wmwords' => "Übergang\nMädchenname"]);

        $this->assertOk($response);
        $this->assertStringNotContainsString('ungültige Zeichen', $response->body);
        $this->assertSame("Mädchenname\nÜbergang", $this->bot()['b_wmwords']);
    }

    // polls

    public function testPollCreation(): void
    {
        $response = $this->browser->submit('admin/polls/0', ['newpolltitle' => 'Lieblingsfarbe', 'newpolloptions' => "Rot\r\nBlau"]);

        $this->assertOk($response);
        $this->assertStringContainsString('Die Einstellungen wurden gespeichert', $response->body);
        $bot = $this->bot();
        $this->assertSame('Lieblingsfarbe', $bot['b_polltitles']);
        $this->assertSame('Rot%SEP%Blau', $bot['b_polloptions']);
        $this->assertSame('NONE', $bot['b_pollvotes']);
        $this->assertStringContainsString('value="Lieblingsfarbe"', $response->body);
    }

    public function testPollSaveWithoutNewPoll(): void
    {
        $response = $this->browser->submit('admin/polls/0', ['newpolltitle' => '', 'newpolloptions' => '']);

        $this->assertOk($response);
        $this->assertSame('', $this->bot()['b_polltitles']);
    }

    // account and login

    public function testLoginDoesNotRevealWhichUsersExist(): void
    {
        $unknown = (new Browser($this->server))->post('login', ['username' => 'gibtsnicht', 'password' => 'falsch']);
        $wrong = (new Browser($this->server))->post('login', ['username' => TestDatabase::USER, 'password' => 'falsch']);

        $this->assertSame($this->errorNote($unknown->body), $this->errorNote($wrong->body));
        $this->assertNotSame('', $this->errorNote($wrong->body));
    }

    public function testLongTopLevelDomainsAreAccepted(): void
    {
        $response = $this->browser->submit('changedata', ['username' => 'tester', 'usermail' => 'name@example.photography']);

        $this->assertOk($response);
        $this->assertStringContainsString('Die Einstellungen wurden gespeichert', $response->body);
        $this->assertSame('name@example.photography', TestDatabase::row('SELECT `u_mail` FROM `users` WHERE `u_id` = ?', [TestDatabase::MASTER_ID])['u_mail'] ?? null);
    }

    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed> all fields of the master form
     */
    private function masterForm(array $overrides = []): array
    {
        return $overrides + ['newmaster' => '', 'botha' => TestDatabase::USER, 'admins' => '', 'mods' => '', 'ignored' => '', 'newid' => '0', 'delbot' => '0'];
    }

    private function errorNote(string $body): string
    {
        return preg_match('#<div class="note error">(.*?)</div>#s', $body, $m) === 1 ? $m[1] : '';
    }
}
