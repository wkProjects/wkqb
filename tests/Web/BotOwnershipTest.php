<?php

declare(strict_types=1);

namespace Wkqb\Tests\Web;

use Wkqb\Tests\Support\FakeKubernetes;
use Wkqb\Tests\Support\TestDatabase;
use Wkqb\Tests\Support\WebTestCase;

/**
 * The master page (new master, new bot id, delete bot) and handing a bot back as a co-manager.
 * Every test starts with a fresh database. All fields the form sends are posted, because the
 * page needs them (see RegressionTest for what happens without).
 */
final class BotOwnershipTest extends WebTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        TestDatabase::reset();
        $this->loginAs();
    }

    public function testMakeComanagerTheMaster(): void
    {
        $response = $this->browser->submit('admin/master/' . TestDatabase::BOT_PUBLIC_ID, $this->form(['newmaster' => '  comanager ']));

        $this->assertOk($response);
        $this->assertSame(TestDatabase::COMANAGER_ID, (int) $this->botValue('b_master'));
        // the former master is a plain manager now: no master page, but the option to hand the bot back
        $this->assertRedirect($this->browser->get('admin/master/' . TestDatabase::BOT_PUBLIC_ID), '/admin/start');
        $this->assertOk($this->browser->get('admin/removebot/' . TestDatabase::BOT_PUBLIC_ID));
    }

    public function testNewMasterMustExist(): void
    {
        $response = $this->browser->submit('admin/master/' . TestDatabase::BOT_PUBLIC_ID, $this->form(['newmaster' => 'gibtsnicht']));

        $this->assertOk($response);
        $this->assertStringContainsString('Der Nick des neuen Masters ist ungültig', $response->body);
        $this->assertSame(TestDatabase::MASTER_ID, (int) $this->botValue('b_master'));
    }

    public function testMissingAccountUsesTheStoredManagerNameButCannotBecomeMaster(): void
    {
        TestDatabase::run('DELETE FROM `users` WHERE `id` = ?', [TestDatabase::COMANAGER_ID]);
        $this->assertStringContainsString(TestDatabase::COMANAGER, $this->browser->get('admin/master/' . TestDatabase::BOT_PUBLIC_ID)->body);
        $response = $this->browser->submit('admin/master/' . TestDatabase::BOT_PUBLIC_ID, $this->form(['newmaster' => TestDatabase::COMANAGER]));
        $this->assertStringContainsString('Der Nick des neuen Masters ist ungültig', $response->body);
        $this->assertSame(TestDatabase::MASTER_ID, $this->botValue('b_master'));

        $response = $this->browser->submit('admin/master/' . TestDatabase::BOT_PUBLIC_ID, ['managers' => [(string) TestDatabase::COMANAGER_ID]] + $this->form());
        $this->assertStringContainsString('comanager ist kein Verwalter mehr', $response->body);
    }

    public function testNewMasterMustBeAManager(): void
    {
        $response = $this->browser->submit('admin/master/' . TestDatabase::BOT_PUBLIC_ID, $this->form(['newmaster' => 'outsider']));

        $this->assertOk($response);
        $this->assertStringContainsString('Der neue Master ist kein Verwalter des Bots', $response->body);
        $this->assertSame(TestDatabase::MASTER_ID, (int) $this->botValue('b_master'));
    }

    public function testBannedManagerCannotBecomeMaster(): void
    {
        TestDatabase::run('UPDATE `users` SET `banned` = 2 WHERE `id` = ?', [TestDatabase::COMANAGER_ID]);

        $response = $this->browser->submit('admin/master/' . TestDatabase::BOT_PUBLIC_ID, $this->form(['newmaster' => TestDatabase::COMANAGER]));

        $this->assertOk($response);
        $this->assertStringContainsString('Der Nick des neuen Masters ist ungültig', $response->body, 'the ban is not revealed');
        $this->assertSame(TestDatabase::MASTER_ID, $this->botValue('b_master'));
    }

    public function testNewBotId(): void
    {
        TestDatabase::run("INSERT INTO `points` (`b_id`, `p_key`, `p_name`, `p_points`) VALUES (?, 'anna', 'Anna', 7)", [TestDatabase::BOT_ID]);

        $response = $this->browser->submit('admin/master/' . TestDatabase::BOT_PUBLIC_ID, $this->form(['newid' => '1']));

        $this->assertOk($response);
        $this->assertSame(1, (int) (TestDatabase::row('SELECT COUNT(*) AS n FROM `bots`')['n'] ?? 0));
        $newId = (string) (TestDatabase::row('SELECT `b_id` FROM `bots`')['b_id'] ?? '');
        $this->assertNotSame(TestDatabase::BOT_ID, $newId);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{10}$/', $newId);
        $this->assertSame(2, (int) (TestDatabase::row('SELECT COUNT(*) AS n FROM `user_bots` WHERE `b_id` = ?', [$newId])['n'] ?? 0));
        $this->assertNull(TestDatabase::row('SELECT * FROM `user_bots` WHERE `b_id` = ?', [TestDatabase::BOT_ID]));
        $this->assertStringContainsString("Die Bot-ID ist {$newId}", $response->body);
        $this->assertSame(7, (int) TestDatabase::value('SELECT `p_points` FROM `points` WHERE `b_id` = ? AND `p_key` = ?', [$newId, 'anna']), 'points moved to the new id');
        $this->assertSame(0, (int) TestDatabase::value('SELECT COUNT(*) FROM `points` WHERE `b_id` = ?', [TestDatabase::BOT_ID]));
    }

    public function testNewBotIdKeepsLog(): void
    {
        TestDatabase::run("INSERT INTO `system_logs` (`bot`, `level`, `logger`, `message`) VALUES (?, 'INFO', 'Bot', 'Eintrag')", [TestDatabase::BOT_ID]);

        $this->browser->submit('admin/master/' . TestDatabase::BOT_PUBLIC_ID, $this->form(['newid' => '1']));

        $newId = (string) (TestDatabase::row('SELECT `b_id` FROM `bots`')['b_id'] ?? '');
        $this->assertSame('Eintrag', TestDatabase::row('SELECT `message` FROM `system_logs` WHERE `bot` = ?', [$newId])['message'] ?? null);
    }

    public function testRemovingAManagerGivesTheBotANewId(): void
    {
        TestDatabase::run("INSERT INTO `points` (`b_id`, `p_key`, `p_name`, `p_points`) VALUES (?, 'anna', 'Anna', 7)", [TestDatabase::BOT_ID]);

        $response = $this->browser->submit('admin/master/' . TestDatabase::BOT_PUBLIC_ID, ['managers' => [(string) TestDatabase::COMANAGER_ID]] + $this->form(['botha' => 'Frank']));

        $this->assertOk($response);
        $this->assertStringContainsString('comanager ist kein Verwalter mehr', $response->body);
        $this->assertStringContainsString('Der Bot hat eine neue ID bekommen', $response->body);
        $newId = (string) $this->botValue('b_id');
        $this->assertNotSame(TestDatabase::BOT_ID, $newId);
        $this->assertStringContainsString("Die Bot-ID ist {$newId}", $response->body);
        $this->assertSame('Frank', $this->botValue('b_chatmaster'), 'the other settings are saved too');
        $this->assertNull(TestDatabase::row('SELECT * FROM `user_bots` WHERE `u_id` = ?', [TestDatabase::COMANAGER_ID]));
        $this->assertSame($newId, TestDatabase::value('SELECT `b_id` FROM `user_bots` WHERE `u_id` = ?', [TestDatabase::MASTER_ID]), 'the master keeps the bot');
        $this->assertSame(7, TestDatabase::value('SELECT `p_points` FROM `points` WHERE `b_id` = ?', [$newId]), 'points moved to the new id');

        // the removed manager can't come back with the id they know
        $this->browser = new \Wkqb\Tests\Support\Browser($this->server);
        $this->loginAs(TestDatabase::COMANAGER);
        $this->assertStringContainsString('Es gibt keinen Bot mit dieser ID', $this->browser->submit('admin/addbot', ['botid' => TestDatabase::BOT_ID])->body);
    }

    public function testNoManagerIsRemovedWhileRunning(): void
    {
        FakeKubernetes::putBotPod(TestDatabase::BOT_ID);

        $response = $this->browser->submit('admin/master/' . TestDatabase::BOT_PUBLIC_ID, ['managers' => [(string) TestDatabase::COMANAGER_ID]] + $this->form());

        $this->assertOk($response);
        $this->assertStringContainsString('keine neue ID bekommen, solange er eingeloggt ist! Deshalb wurde kein Verwalter entfernt.', $response->body);
        $this->assertStringNotContainsString('ist kein Verwalter mehr', $response->body);
        $this->assertSame(TestDatabase::BOT_ID, $this->botValue('b_id'));
        $this->assertNotNull(TestDatabase::row('SELECT * FROM `user_bots` WHERE `u_id` = ?', [TestDatabase::COMANAGER_ID]));
    }

    public function testNoNewIdWhileRunning(): void
    {
        FakeKubernetes::putBotPod(TestDatabase::BOT_ID);

        $response = $this->browser->submit('admin/master/' . TestDatabase::BOT_PUBLIC_ID, $this->form(['newid' => '1']));

        $this->assertOk($response);
        $this->assertStringContainsString('keine neue ID bekommen, solange er eingeloggt ist', $response->body);
        $this->assertNotNull($this->bot());
    }

    public function testDeleteBot(): void
    {
        TestDatabase::run("INSERT INTO `points` (`b_id`, `p_key`, `p_name`, `p_points`) VALUES (?, 'anna', 'Anna', 7), ('other00000', 'bert', 'Bert', 3)", [TestDatabase::BOT_ID]);
        $response = $this->browser->submit('admin/master/' . TestDatabase::BOT_PUBLIC_ID, $this->form(['delbot' => '1']));

        $this->assertRedirect($response, '/admin/start');
        $this->assertNull($this->bot());
        $this->assertNull(TestDatabase::row('SELECT * FROM `user_bots` WHERE `b_id` = ?', [TestDatabase::BOT_ID]));
        $this->assertNull(TestDatabase::row('SELECT * FROM `points` WHERE `b_id` = ?', [TestDatabase::BOT_ID]), 'points deleted');
        $this->assertNotNull(TestDatabase::row('SELECT * FROM `points` WHERE `b_id` = ?', ['other00000']), 'points of other bots kept');
    }

    public function testNoDeletionWhileRunning(): void
    {
        FakeKubernetes::putBotPod(TestDatabase::BOT_ID);

        $response = $this->browser->submit('admin/master/' . TestDatabase::BOT_PUBLIC_ID, $this->form(['delbot' => '1']));

        $this->assertOk($response);
        $this->assertStringContainsString('nicht gelöscht werden, solange er eingeloggt ist', $response->body);
        $this->assertNotNull($this->bot());
    }

    public function testMainAdminIsSaved(): void
    {
        $response = $this->browser->submit('admin/master/' . TestDatabase::BOT_PUBLIC_ID, $this->form(['botha' => 'Frank']));

        $this->assertOk($response);
        $this->assertSame('Frank', $this->botValue('b_chatmaster'));
    }

    public function testComanagerHandsBackTheBot(): void
    {
        $this->browser = new \Wkqb\Tests\Support\Browser($this->server);
        $this->loginAs(TestDatabase::COMANAGER);

        $page = $this->browser->get('admin/removebot/' . TestDatabase::BOT_PUBLIC_ID);
        $this->assertOk($page);
        $this->assertStringContainsString('TestBot abgeben', $page->body);
        $response = $this->browser->submit('admin/removebot/' . TestDatabase::BOT_PUBLIC_ID, []);

        $this->assertRedirect($response, '/admin/start');
        $this->assertNull(TestDatabase::row('SELECT * FROM `user_bots` WHERE `u_id` = ? AND `b_id` = ?', [TestDatabase::COMANAGER_ID, TestDatabase::BOT_ID]));
        $this->assertSame(TestDatabase::BOT_ID, $this->botValue('b_id'), 'the bot stays, with its id');
        $this->assertNotNull(TestDatabase::row('SELECT * FROM `user_bots` WHERE `u_id` = ?', [TestDatabase::MASTER_ID]));
        $this->assertRedirect($this->browser->get('admin/config/' . TestDatabase::BOT_PUBLIC_ID), '/admin/start');
    }

    public function testMasterCannotHandBackTheBot(): void
    {
        $response = $this->browser->submit('admin/removebot/' . TestDatabase::BOT_PUBLIC_ID, []);

        $this->assertRedirect($response, '/admin/start');
        $this->assertNotNull(TestDatabase::row('SELECT * FROM `user_bots` WHERE `u_id` = ?', [TestDatabase::MASTER_ID]));
    }

    public function testComanagerCannotUseTheMasterPage(): void
    {
        $this->browser = new \Wkqb\Tests\Support\Browser($this->server);
        $this->loginAs(TestDatabase::COMANAGER);

        $response = $this->browser->submit('admin/master/' . TestDatabase::BOT_PUBLIC_ID, $this->form(['newmaster' => 'comanager', 'delbot' => '1']));

        $this->assertRedirect($response, '/admin/start');
        $this->assertSame(TestDatabase::MASTER_ID, (int) $this->botValue('b_master'));
    }

    /**
     * @param array<string, string> $overrides
     * @return array<string, string> all fields of the master form
     */
    private function form(array $overrides = []): array
    {
        return $overrides + ['newmaster' => '', 'botha' => TestDatabase::USER, 'admins' => '', 'mods' => '', 'newid' => '0', 'delbot' => '0'];
    }

    private function botValue(string $column): mixed
    {
        return ($this->bot() ?? [])[$column] ?? null;
    }

    /** @return array<string, mixed>|null */
    private function bot(): ?array
    {
        return TestDatabase::row('SELECT * FROM `bots`');
    }
}
