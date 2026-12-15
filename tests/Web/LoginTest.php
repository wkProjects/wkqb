<?php

declare(strict_types=1);

namespace Wkqb\Tests\Web;

use WkProjects\WebCore\Auth;
use WkProjects\WebCore\Session;
use Wkqb\Tests\Support\Browser;
use Wkqb\Tests\Support\TestDatabase;
use Wkqb\Tests\Support\WebTestCase;

final class LoginTest extends WebTestCase
{
    public function testLoginShowsOwnBots(): void
    {
        $this->loginAs();

        $start = $this->browser->get('admin/start');
        $this->assertOk($start);
        $this->assertStringContainsString(TestDatabase::BOT_NAME, $start->body);
    }

    public function testSessionIsStoredInTheDatabase(): void
    {
        // So logins survive a deployment (a new container) instead of living in its /tmp
        $this->loginAs();
        $id = (string) $this->browser->cookie('PHPSESSID');
        $row = TestDatabase::row('SELECT sess_lifetime - UNIX_TIMESTAMP() AS remaining FROM sessions WHERE sess_id = ?', [$id]);
        $this->assertNotNull($row, 'session row after login');
        $this->assertEqualsWithDelta(Session::LIFETIME, $row['remaining'], 5);

        $this->browser->logout();
        $this->assertNull(TestDatabase::row('SELECT 1 FROM sessions WHERE sess_id = ?', [$id]), 'deleted on logout');
    }

    public function testExpiredSessionIsLoggedOut(): void
    {
        $this->loginAs();
        TestDatabase::run('UPDATE sessions SET sess_lifetime = UNIX_TIMESTAMP() - 1 WHERE sess_id = ?', [$this->browser->cookie('PHPSESSID')]);
        $this->assertRedirect($this->browser->get('admin/start'), '/start');
    }

    public function testPagesOfTheSessionAreNotCached(): void
    {
        $this->loginAs();
        $this->assertSame('no-store, private', $this->browser->get('admin/start')->header('Cache-Control'));
        $this->assertSame('no-cache, private', (new Browser($this->server))->get('start')->header('Cache-Control'), 'visitors');
    }

    public function testSessionCookieIsSameSiteLaxAndHttpOnly(): void
    {
        $cookies = $this->browser->login()->headers['set-cookie'] ?? [];
        $session = array_values(array_filter($cookies, fn (string $c): bool => str_starts_with($c, 'PHPSESSID=') && !str_contains($c, 'deleted')));
        $this->assertNotEmpty($session, 'session cookie set on login');
        foreach ($session as $cookie) {
            $this->assertMatchesRegularExpression('/;\s*SameSite=Lax\b/i', $cookie);
            $this->assertMatchesRegularExpression('/;\s*HttpOnly\b/i', $cookie);
            $this->assertMatchesRegularExpression('/;\s*secure\b/i', $cookie);
            $this->assertDoesNotMatchRegularExpression('/;\s*(domain|expires|max-age)=/i', $cookie, 'host-only browser session cookie');
        }
    }

    public function testWrongPassword(): void
    {
        $response = $this->browser->login(TestDatabase::USER, 'falsch');

        $this->assertClean($response);
        $this->assertSame(422, $response->status);
        $this->assertStringContainsString('Nickname oder Passwort ist falsch', $response->body);
        $this->assertNull($this->browser->cookie('PHPSESSID'));
        $this->assertRedirect($this->browser->get('admin/start'), '/start');
    }

    public function testWrongPasswordWithUmlautSuggestsReset(): void
    {
        $plain = $this->browser->login(TestDatabase::USER, 'falsch');
        $this->assertStringNotContainsString('Umlaute', $plain->body, 'no hint for ASCII passwords');

        foreach ([TestDatabase::USER, 'gibtsnicht'] as $nick) {   // the same for unknown nicknames
            $response = $this->browser->login($nick, 'größer');

            $this->assertClean($response);
            $this->assertSame(422, $response->status);
            $this->assertStringContainsString('Nickname oder Passwort ist falsch', $response->body);
            $this->assertStringContainsString('Dein Passwort enthält Umlaute oder andere Sonderzeichen', $response->body);
        }
        TestDatabase::run('UPDATE `users` SET `login_failures` = 0 WHERE `id` = ?', [TestDatabase::MASTER_ID]);
    }

    public function testSessionIdChangesOnLogin(): void
    {
        $this->loginAs();
        $first = $this->browser->cookie('PHPSESSID');
        $this->loginAs();

        $this->assertNotNull($first);
        $this->assertNotSame($first, $this->browser->cookie('PHPSESSID'));
    }

    public function testLockAfterFiveFailures(): void
    {
        try {
            for ($i = 0; $i < 5; $i++) {
                $this->assertSame(422, $this->browser->login(TestDatabase::OUTSIDER, 'falsch')->status);
            }
            $this->assertNotNull(TestDatabase::row('SELECT 1 FROM `users` WHERE `id` = ? AND `login_locked_until` > UNIX_TIMESTAMP()', [TestDatabase::OUTSIDER_ID]));

            // even the right password doesn't help during the lock, and the answer is the same
            $locked = $this->browser->login(TestDatabase::OUTSIDER);
            $this->assertSame(422, $locked->status);
            $this->assertStringContainsString('Nickname oder Passwort ist falsch', $locked->body);
            $this->assertNull($this->browser->cookie('PHPSESSID'));

            // other accounts are not affected
            $this->loginAs(TestDatabase::USER);
        } finally {
            TestDatabase::run('UPDATE `users` SET `login_failures` = 0, `login_locked_until` = NULL WHERE `id` = ?', [TestDatabase::OUTSIDER_ID]);
        }
    }

    public function testSuccessfulLoginResetsFailures(): void
    {
        $this->browser->login(TestDatabase::OUTSIDER, 'falsch');
        $this->assertSame(1, $this->failures());

        $this->loginAs(TestDatabase::OUTSIDER);

        $this->assertSame(0, $this->failures());
    }

    public function testLoginIsRecorded(): void
    {
        TestDatabase::run('UPDATE `users` SET `last_login` = NULL WHERE `id` = ?', [TestDatabase::OUTSIDER_ID]);

        $this->browser->login(TestDatabase::OUTSIDER, 'falsch');
        $this->assertNull($this->lastLogin(), 'a failed attempt is no login');

        $this->loginAs(TestDatabase::OUTSIDER);
        $this->assertNotNull($this->lastLogin());
        $this->assertLessThan(60, abs((int) TestDatabase::value('SELECT TIMESTAMPDIFF(SECOND, `last_login`, CURRENT_TIMESTAMP) FROM `users` WHERE `id` = ?', [TestDatabase::OUTSIDER_ID])));
    }

    public function testDeletedAccountIsLoggedOut(): void
    {
        $this->loginAs(TestDatabase::OUTSIDER);
        TestDatabase::run('DELETE FROM `users` WHERE `id` = ?', [TestDatabase::OUTSIDER_ID]);
        try {
            $this->assertRedirect($this->browser->get('admin/start'), '/start');
            $this->assertNull($this->browser->cookie('PHPSESSID'), 'session ended, not just ignored');
        } finally {
            TestDatabase::reset();
        }
    }

    public function testBanEndsAnExistingSessionAndBlocksLoginButKeepsTheBotApiAvailable(): void
    {
        $this->loginAs("  tester\t");
        TestDatabase::run('UPDATE `users` SET `banned` = 2 WHERE `id` = ?', [TestDatabase::MASTER_ID]);
        try {
            $this->assertRedirect($this->browser->get('admin/start'), '/start');
            $this->assertNull($this->browser->cookie('PHPSESSID'));
            $this->assertStringContainsString(Auth::ERROR, $this->browser->login(TestDatabase::USER, 'falsch')->body);
            $denied = $this->browser->login();
            $this->assertSame(422, $denied->status);
            $this->assertStringContainsString(Auth::BANNED, $denied->body);
            $this->assertNull($this->browser->cookie('PHPSESSID'));
            $this->assertOk($this->browser->get('api/config.php?b_id=' . TestDatabase::BOT_ID));
        } finally {
            TestDatabase::run('UPDATE `users` SET `banned` = 0 WHERE `id` = ?', [TestDatabase::MASTER_ID]);
        }
        $this->loginAs();
    }

    public function testLogout(): void
    {
        $this->loginAs();

        $this->assertClean($this->browser->logout());

        $this->assertRedirect($this->browser->get('admin/start'), '/start');
    }

    public function testPostWithoutCsrfTokenIsRejected(): void
    {
        $this->loginAs();

        $response = $this->browser->post('admin/quotes/' . TestDatabase::BOT_PUBLIC_ID, ['interval' => '0', 'hours' => '*', 'quotes' => 'gehackt']);

        $this->assertSame(403, $response->status);
        $this->assertSame("Erster Spruch\nZweiter Spruch", TestDatabase::row('SELECT `b_quotes` FROM `bots` WHERE `b_id` = ?', [TestDatabase::BOT_ID])['b_quotes'] ?? null);
    }

    private function lastLogin(): mixed
    {
        return TestDatabase::value('SELECT `last_login` FROM `users` WHERE `id` = ?', [TestDatabase::OUTSIDER_ID]);
    }

    private function failures(): mixed
    {
        return TestDatabase::row('SELECT `login_failures` FROM `users` WHERE `id` = ?', [TestDatabase::OUTSIDER_ID])['login_failures'] ?? null;
    }
}
