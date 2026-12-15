<?php

declare(strict_types=1);

namespace Wkqb\Tests\Web;

use Closure;
use Wkqb\Tests\Support\Browser;
use Wkqb\Tests\Support\Response;
use Wkqb\Tests\Support\TestDatabase;
use Wkqb\Tests\Support\WebTestCase;

/**
 * Two requests changing who manages a bot at the same time. A trigger pauses the first one in the middle of its
 * transaction until the second one waits for its row locks; then both continue.
 */
final class BotOwnershipRaceTest extends WebTestCase
{
    private const PAUSE = 'wkqb_test.pause';
    private const PAUSE_TRANSFER = 'CREATE TRIGGER pause BEFORE UPDATE ON bots FOR EACH ROW
        IF NEW.b_master <> OLD.b_master THEN DO GET_LOCK("' . self::PAUSE . '", 20), RELEASE_LOCK("' . self::PAUSE . '"); END IF';
    private const PAUSE_NEW_ID = 'CREATE TRIGGER pause BEFORE UPDATE ON bots FOR EACH ROW
        IF NEW.b_id <> OLD.b_id THEN DO GET_LOCK("' . self::PAUSE . '", 20), RELEASE_LOCK("' . self::PAUSE . '"); END IF';
    private const PAUSE_ACCOUNT_DELETION = 'CREATE TRIGGER pause BEFORE DELETE ON users FOR EACH ROW
        DO GET_LOCK("' . self::PAUSE . '", 20), RELEASE_LOCK("' . self::PAUSE . '")';

    private Browser $comanager;

    protected function setUp(): void
    {
        parent::setUp();
        TestDatabase::reset();
        $this->loginAs();
        $this->comanager = new Browser($this->server);
        $this->assertRedirect($this->comanager->login(TestDatabase::COMANAGER), '/admin/start');
    }

    protected function tearDown(): void
    {
        TestDatabase::value('SELECT RELEASE_LOCK(?)', [self::PAUSE]);
        parent::tearDown();
    }

    public function testNewMasterGivingUpTheBotDuringTheTransferKeepsIt(): void
    {
        [$transfer, $removal] = $this->race(
            self::PAUSE_TRANSFER,
            fn (): Closure => $this->transfer(),
            fn (): Closure => $this->comanager->submitInBackground('admin/removebot/' . TestDatabase::BOT_PUBLIC_ID, []),
        );

        $this->assertOk($transfer);
        $this->assertRedirect($removal, '/admin/start');
        $this->assertComanagerIsMasterAndManager();
    }

    public function testRemovingTheNewMasterInAnotherTabDuringTheTransferKeepsThem(): void
    {
        $otherTab = new Browser($this->server);
        $this->assertRedirect($otherTab->login(), '/admin/start');

        [$transfer, $removal] = $this->race(
            self::PAUSE_TRANSFER,
            fn (): Closure => $this->transfer(),
            fn (): Closure => $otherTab->submitInBackground('admin/master/' . TestDatabase::BOT_PUBLIC_ID, $this->form(['managers' => [(string) TestDatabase::COMANAGER_ID]])),
        );

        $this->assertOk($transfer);
        $this->assertOk($removal);
        $this->assertStringContainsString('comanager ist jetzt Master des Bots', $removal->body);
        $this->assertStringNotContainsString('ist kein Verwalter mehr', $removal->body);
        $this->assertStringNotContainsString('Die Einstellungen wurden gespeichert', $removal->body);
        $this->assertComanagerIsMasterAndManager();
    }

    public function testRemovingAManagerTwiceGivesTheBotOneNewId(): void
    {
        $otherTab = new Browser($this->server);
        $this->assertRedirect($otherTab->login(), '/admin/start');
        $form = $this->form(['managers' => [(string) TestDatabase::COMANAGER_ID]]);

        [$first, $second] = $this->race(
            self::PAUSE_NEW_ID,
            fn (): Closure => $this->browser->submitInBackground('admin/master/' . TestDatabase::BOT_PUBLIC_ID, $form),
            fn (): Closure => $otherTab->submitInBackground('admin/master/' . TestDatabase::BOT_PUBLIC_ID, $form),
        );

        $newId = (string) TestDatabase::value('SELECT `b_id` FROM `bots`');
        $this->assertNotSame(TestDatabase::BOT_ID, $newId);
        $this->assertOk($first);
        $this->assertStringContainsString("Die Bot-ID ist {$newId}", $first->body);
        $this->assertRedirect($second, '/admin/master/' . TestDatabase::BOT_PUBLIC_ID);
        $this->assertSame([TestDatabase::MASTER_ID, $newId], array_values(TestDatabase::row('SELECT `u_id`, `b_id` FROM `user_bots`') ?? []));
        $this->assertSame(1, TestDatabase::value('SELECT COUNT(*) FROM `user_bots`'));
    }

    public function testTransferToAnAccountBeingDeletedIsRefusedWithoutDeadlock(): void
    {
        [$deletion, $transfer] = $this->race(
            self::PAUSE_ACCOUNT_DELETION,
            fn (): Closure => $this->comanager->submitInBackground('delete', []),
            fn (): Closure => $this->transfer(),
        );

        $this->assertRedirect($deletion, '/start');
        $this->assertOk($transfer);
        $this->assertStringContainsString('Der Nick des neuen Masters ist ungültig', $transfer->body);
        $this->assertSame(TestDatabase::MASTER_ID, $this->master());
        $this->assertNull(TestDatabase::row('SELECT 1 FROM `users` WHERE `id` = ?', [TestDatabase::COMANAGER_ID]));
        $this->assertFalse($this->comanagerManagesTheBot());
    }

    /**
     * @param Closure(): (Closure(): Response) $first  starts the request the trigger pauses
     * @param Closure(): (Closure(): Response) $second starts the request that has to wait for the first one
     * @return array{Response, Response}
     */
    private function race(string $trigger, Closure $first, Closure $second): array
    {
        TestDatabase::run($trigger);
        $this->assertSame(1, TestDatabase::value('SELECT GET_LOCK(?, 0)', [self::PAUSE]));
        $finishFirst = $first();
        $this->waitFor('SELECT 1 FROM information_schema.PROCESSLIST WHERE DB = DATABASE() AND STATE = "User lock"', 'the first request is paused');
        $finishSecond = $second();
        $this->waitFor(
            'SELECT 1 FROM information_schema.INNODB_TRX t JOIN information_schema.PROCESSLIST p ON p.ID = t.trx_mysql_thread_id
             WHERE p.DB = DATABASE() AND t.trx_state = "LOCK WAIT"',
            'the second request waits for the first',
        );
        TestDatabase::value('SELECT RELEASE_LOCK(?)', [self::PAUSE]);
        return [$finishFirst(), $finishSecond()];
    }

    private function waitFor(string $sql, string $what): void
    {
        for ($i = 0; $i < 50; $i++) {
            if (TestDatabase::value($sql) !== null) {
                return;
            }
            usleep(200_000);   // INNODB_TRX is only refreshed if it wasn't read for 100 ms
        }
        $this->fail("Timeout: {$what}");
    }

    /** @return Closure(): Response */
    private function transfer(): Closure
    {
        return $this->browser->submitInBackground('admin/master/' . TestDatabase::BOT_PUBLIC_ID, $this->form(['newmaster' => TestDatabase::COMANAGER]));
    }

    /**
     * @param array<string, mixed> $fields
     * @return array<string, mixed>
     */
    private function form(array $fields): array
    {
        return $fields + ['newmaster' => '', 'botha' => TestDatabase::USER, 'admins' => '', 'mods' => '', 'newid' => '0', 'delbot' => '0'];
    }

    private function assertComanagerIsMasterAndManager(): void
    {
        $this->assertSame(TestDatabase::COMANAGER_ID, $this->master());
        $this->assertTrue($this->comanagerManagesTheBot(), 'the master still manages the bot');
        $this->assertOk($this->comanager->get('admin/master/' . TestDatabase::BOT_PUBLIC_ID));
    }

    private function master(): mixed
    {
        return TestDatabase::value('SELECT `b_master` FROM `bots` WHERE `b_id` = ?', [TestDatabase::BOT_ID]);
    }

    private function comanagerManagesTheBot(): bool
    {
        return TestDatabase::value('SELECT 1 FROM `user_bots` WHERE `u_id` = ? AND `b_id` = ?', [TestDatabase::COMANAGER_ID, TestDatabase::BOT_ID]) !== null;
    }
}
