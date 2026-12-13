<?php

declare(strict_types=1);

namespace Wkqb\Tests\Web;

use WkProjects\WebCore\Auth;
use WkProjects\WebCore\Password;
use Wkqb\Tests\Support\Browser;
use Wkqb\Tests\Support\TestDatabase;
use Wkqb\Tests\Support\WebTestCase;

final class AccountTest extends WebTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        TestDatabase::reset();
        $this->loginAs();
    }

    public function testChangedataShowsAccount(): void
    {
        $response = $this->browser->get('changedata');

        $this->assertOk($response);
        $this->assertStringContainsString('value="tester"', $response->body);
        $this->assertStringContainsString('value="tester@example.org"', $response->body);
        $this->assertStringNotContainsString('argon2', $response->body, 'the password hash is never shown');
    }

    public function testChangeMail(): void
    {
        $response = $this->browser->submit('changedata', ['username' => 'tester', 'usermail' => 'neu@example.org', 'userpass' => '', 'currentpass' => TestDatabase::PASSWORD]);

        $this->assertOk($response);
        $this->assertStringContainsString('Die Einstellungen wurden gespeichert', $response->body);
        $this->assertSame('neu@example.org', $this->userValue('u_mail'));
        $this->assertStringContainsString('value="neu@example.org"', $this->browser->get('changedata')->body);
    }

    public function testEmptyPasswordFieldKeepsPassword(): void
    {
        $before = $this->userValue('u_pass');

        $this->browser->submit('changedata', ['username' => 'tester', 'usermail' => 'neu@example.org', 'userpass' => '', 'currentpass' => TestDatabase::PASSWORD]);

        $this->assertSame($before, $this->userValue('u_pass'));
    }

    public function testChangePassword(): void
    {
        $second = new Browser($this->server);
        $this->assertSame(302, $second->login()->status);
        $this->assertOk($second->get('changedata'));
        $oldId = $this->browser->cookie('PHPSESSID');

        $response = $this->browser->submit('changedata', ['username' => 'tester', 'usermail' => 'tester@example.org', 'userpass' => 'neues-passwort', 'userpass2' => 'neues-passwort', 'currentpass' => TestDatabase::PASSWORD]);

        $this->assertOk($response);
        $hash = (string) $this->userValue('u_pass');
        $this->assertTrue(password_verify('neues-passwort', $hash));
        $this->assertStringStartsWith('$argon2id$', $hash);

        $this->assertNotSame($oldId, $this->browser->cookie('PHPSESSID'));
        $this->assertOk($this->browser->get('changedata'));
        $this->assertSame(302, $second->get('changedata')->status);

        $other = new Browser($this->server);
        $this->assertSame(302, $other->login('tester', 'neues-passwort')->status);
        $this->assertNotNull($other->cookie('PHPSESSID'));
        $wrong = new Browser($this->server);
        $wrong->login('tester', TestDatabase::PASSWORD);
        $this->assertNull($wrong->cookie('PHPSESSID'));
    }

    /** @return string the token of a reset link for the logged-in account, as the reset mailer sends it */
    private function resetLink(): string
    {
        $token = bin2hex(random_bytes(32));
        TestDatabase::run('UPDATE `users` SET `u_reset_hash` = ?, `u_reset_expires` = ? WHERE `u_id` = ?', [hash('sha256', $token), time() + 3600, TestDatabase::MASTER_ID]);
        return $token;
    }

    public function testPasswordResetEndsAllSessions(): void
    {
        $second = new Browser($this->server);
        $this->assertSame(302, $second->login()->status);
        $token = $this->resetLink();
        $path = "passwort/{$token}";
        $this->assertSame(422, $this->browser->post($path, ['passwort1' => 'kurz', 'passwort2' => 'kurz'])->status);
        $this->assertOk($second->get('changedata'));

        $response = $this->browser->post($path, ['passwort1' => 'neuespasswort', 'passwort2' => 'neuespasswort']);
        $this->assertSame(303, $response->status);
        $this->assertSame(302, $this->browser->get('changedata')->status);
        $this->assertSame(302, $second->get('changedata')->status);
    }

    public function testChangingThePasswordEndsResetLinks(): void
    {
        $token = $this->resetLink();

        $this->browser->submit('changedata', ['username' => 'tester', 'usermail' => 'tester@example.org', 'userpass' => 'neues-passwort', 'userpass2' => 'neues-passwort', 'currentpass' => TestDatabase::PASSWORD]);

        $this->assertNull($this->userValue('u_reset_hash'));
        $this->assertSame(404, $this->browser->get("passwort/{$token}")->status);
        $this->assertSame(404, $this->browser->post("passwort/{$token}", ['passwort1' => 'altes-passwort', 'passwort2' => 'altes-passwort'])->status);
    }

    public function testChangingTheMailAddressEndsResetLinks(): void
    {
        $token = $this->resetLink();

        $this->browser->submit('changedata', ['username' => 'tester', 'usermail' => 'neu@example.org', 'currentpass' => TestDatabase::PASSWORD]);

        $this->assertSame('neu@example.org', $this->userValue('u_mail'));
        $this->assertSame(404, $this->browser->get("passwort/{$token}")->status);
    }

    public function testSavingWithoutNewPasswordKeepsPasswordAndResetLink(): void
    {
        $token = $this->resetLink();
        $before = $this->userValue('u_pass');

        $this->browser->submit('changedata', ['username' => 'Tester2', 'usermail' => 'tester@example.org']);

        $this->assertSame('Tester2', $this->userValue('u_nick'));
        $this->assertSame($before, $this->userValue('u_pass'));
        $this->assertSame(200, $this->browser->get("passwort/{$token}")->status);
    }

    public function testPasswordThatIsTooShortIsRejected(): void
    {
        $before = $this->userValue('u_pass');

        $response = $this->browser->submit('changedata', ['username' => 'tester', 'usermail' => 'neu@example.org', 'userpass' => 'kurz123', 'userpass2' => 'kurz123']);

        $this->assertOk($response);
        $this->assertStringContainsString('Das Passwort muss mindestens ' . Password::MIN_LENGTH . ' Zeichen lang sein.', $response->body);
        $this->assertSame($before, $this->userValue('u_pass'));
        $this->assertSame('tester@example.org', $this->userValue('u_mail'), 'nothing is saved');
    }

    public function testPasswordConfirmationMustMatch(): void
    {
        $before = $this->userValue('u_pass');

        $response = $this->browser->submit('changedata', ['username' => 'tester', 'usermail' => 'neu@example.org', 'userpass' => 'neues-passwort', 'userpass2' => 'anderes-passwort']);

        $this->assertOk($response);
        $this->assertStringContainsString('Die beiden Passwörter sind nicht identisch.', $response->body);
        $this->assertSame($before, $this->userValue('u_pass'));
        $this->assertSame('tester@example.org', $this->userValue('u_mail'), 'nothing is saved');
    }

    public function testPasswordWithoutConfirmationIsRejected(): void
    {
        $before = $this->userValue('u_pass');

        $response = $this->browser->submit('changedata', ['username' => 'tester', 'usermail' => 'tester@example.org', 'userpass' => 'neues-passwort']);

        $this->assertStringContainsString('Die beiden Passwörter sind nicht identisch.', $response->body);
        $this->assertSame($before, $this->userValue('u_pass'));
    }

    public function testConfirmationAloneKeepsPassword(): void
    {
        $before = $this->userValue('u_pass');

        $response = $this->browser->submit('changedata', ['username' => 'tester', 'usermail' => 'tester@example.org', 'userpass' => '', 'userpass2' => 'irgendwas']);

        $this->assertStringContainsString('Die Einstellungen wurden gespeichert', $response->body);
        $this->assertSame($before, $this->userValue('u_pass'));
    }

    public function testChangedataHasPasswordConfirmationField(): void
    {
        $this->assertStringContainsString('name="userpass2"', $this->browser->get('changedata')->body);
    }

    public function testChangingMailNeedsTheCurrentPassword(): void
    {
        foreach (['' => 'missing', 'falsch123' => 'wrong'] as $password => $case) {
            $response = $this->browser->submit('changedata', ['username' => 'tester', 'usermail' => 'neu@example.org', 'currentpass' => $password]);

            $this->assertOk($response, $case);
            $this->assertStringContainsString('Das aktuelle Passwort ist falsch', $response->body, $case);
            $this->assertSame('tester@example.org', $this->userValue('u_mail'), $case);
        }
    }

    public function testChangingPasswordNeedsTheCurrentPassword(): void
    {
        $before = $this->userValue('u_pass');

        $response = $this->browser->submit('changedata', ['username' => 'Tester2', 'usermail' => 'tester@example.org', 'userpass' => 'neues-passwort', 'userpass2' => 'neues-passwort', 'currentpass' => 'falsch123']);

        $this->assertStringContainsString('Das aktuelle Passwort ist falsch', $response->body);
        $this->assertSame($before, $this->userValue('u_pass'));
        $this->assertSame('tester', $this->userValue('u_nick'), 'nothing is saved');
    }

    public function testRenamingNeedsNoPassword(): void
    {
        $response = $this->browser->submit('changedata', ['username' => 'Tester2', 'usermail' => 'tester@example.org']);

        $this->assertStringContainsString('Die Einstellungen wurden gespeichert', $response->body);
        $this->assertSame('Tester2', $this->userValue('u_nick'));
    }

    public function testTakenMailIsOnlyReportedWithTheCurrentPassword(): void
    {
        $response = $this->browser->submit('changedata', ['username' => 'tester', 'usermail' => 'comanager@example.org']);

        $this->assertStringContainsString('Das aktuelle Passwort ist falsch', $response->body);
        $this->assertStringNotContainsString('bereits benutzt', $response->body);
    }

    public function testWrongCurrentPasswordsLockTheAccount(): void
    {
        for ($i = 0; $i < Auth::MAX_FAILURES; $i++) {
            $this->browser->submit('changedata', ['username' => 'tester', 'usermail' => 'neu@example.org', 'currentpass' => 'falsch123']);
        }
        // locked: now even the right password is refused, here and at login
        $response = $this->browser->submit('changedata', ['username' => 'tester', 'usermail' => 'neu@example.org', 'currentpass' => TestDatabase::PASSWORD]);
        $this->assertStringContainsString('Das aktuelle Passwort ist falsch', $response->body);
        $this->assertSame('tester@example.org', $this->userValue('u_mail'));
        $other = new Browser($this->server);
        $other->login();
        $this->assertNull($other->cookie('PHPSESSID'), 'login is locked too');
    }

    public function testRightCurrentPasswordResetsTheFailures(): void
    {
        $this->browser->submit('changedata', ['username' => 'tester', 'usermail' => 'neu@example.org', 'currentpass' => 'falsch123']);
        $this->assertSame(1, (int) $this->userValue('u_login_failures'));

        $this->browser->submit('changedata', ['username' => 'tester', 'usermail' => 'neu@example.org', 'currentpass' => TestDatabase::PASSWORD]);

        $this->assertSame('neu@example.org', $this->userValue('u_mail'));
        $this->assertSame(0, (int) $this->userValue('u_login_failures'));
    }

    public function testChangedataHasCurrentPasswordField(): void
    {
        $this->assertStringContainsString('name="currentpass"', $this->browser->get('changedata')->body);
    }

    public function testMailIsOptional(): void
    {
        $this->browser->submit('changedata', ['username' => 'tester', 'usermail' => '', 'currentpass' => TestDatabase::PASSWORD]);

        $this->assertSame('', $this->userValue('u_mail'));
    }

    public function testRename(): void
    {
        $response = $this->browser->submit('changedata', ['username' => 'Tester2', 'usermail' => 'tester@example.org']);

        $this->assertOk($response);
        $this->assertSame('Tester2', $this->userValue('u_nick'));
        $this->assertSame('Tester2', TestDatabase::row('SELECT `u_name` FROM `user_bots` WHERE `u_id` = ?', [TestDatabase::MASTER_ID])['u_name'] ?? null);
        $this->assertStringContainsString('value="Tester2"', $this->browser->get('changedata')->body);
    }

    public function testRenameToExistingNameIsRejected(): void
    {
        $response = $this->browser->submit('changedata', ['username' => 'comanager', 'usermail' => 'tester@example.org']);

        $this->assertOk($response);
        $this->assertStringContainsString('Dieser Username ist leider schon vergeben', $response->body);
        $this->assertSame('tester', $this->userValue('u_nick'));
    }

    public function testMailOfAnotherUserIsRejected(): void
    {
        $response = $this->browser->submit('changedata', ['username' => 'tester', 'usermail' => 'comanager@example.org', 'currentpass' => TestDatabase::PASSWORD]);

        $this->assertOk($response);
        $this->assertStringContainsString('Diese eMail-Adresse wird bereits benutzt', $response->body);
        $this->assertSame('tester@example.org', $this->userValue('u_mail'));
    }

    public function testOwnAddressInOtherCaseCanBeSaved(): void
    {
        $response = $this->browser->submit('changedata', ['username' => 'tester', 'usermail' => 'Tester@Example.org', 'currentpass' => TestDatabase::PASSWORD]);

        $this->assertStringContainsString('Die Einstellungen wurden gespeichert', $response->body);
        $this->assertSame('Tester@Example.org', $this->userValue('u_mail'));
    }

    public function testAddressOfAnotherUserInOtherCaseIsRejected(): void
    {
        $response = $this->browser->submit('changedata', ['username' => 'tester', 'usermail' => 'ComanaGer@example.org', 'currentpass' => TestDatabase::PASSWORD]);

        $this->assertStringContainsString('Diese eMail-Adresse wird bereits benutzt', $response->body);
        $this->assertSame('tester@example.org', $this->userValue('u_mail'));
    }

    public function testInvalidMailIsRejected(): void
    {
        $response = $this->browser->submit('changedata', ['username' => 'tester', 'usermail' => 'kein-mail']);

        $this->assertOk($response);
        $this->assertStringContainsString('kein gültiges Format', $response->body);
        $this->assertSame('tester@example.org', $this->userValue('u_mail'));
    }

    public function testTooLongMailIsRejected(): void
    {
        // a valid address, but longer than the column (u_mail varchar(100))
        $response = $this->browser->submit('changedata', ['username' => 'tester', 'usermail' => str_repeat('a', 60) . '@' . str_repeat('b', 40) . '.de']);

        $this->assertOk($response);
        $this->assertStringContainsString('höchstens 100 Zeichen', $response->body);
        $this->assertSame('tester@example.org', $this->userValue('u_mail'));
    }

    public function testEmptyUsernameIsRejected(): void
    {
        $response = $this->browser->submit('changedata', ['username' => '', 'usermail' => 'x@example.org']);

        $this->assertOk($response);
        $this->assertStringContainsString('Es wurden nicht alle Felder ausgef', $response->body);
        $this->assertSame('tester@example.org', $this->userValue('u_mail'));
    }

    public function testDeletePageRenders(): void
    {
        $response = $this->browser->get('delete');

        $this->assertOk($response);
        $this->assertStringContainsString('Account löschen', $response->body);
        $this->assertNotNull($this->user(), 'a GET does not delete anything');
    }

    public function testMasterOfABotCannotDeleteTheAccount(): void
    {
        $response = $this->browser->submit('delete', []);

        $this->assertOk($response);
        $this->assertStringContainsString('Du bist noch Master von mind. einem Bot', $response->body);
        $this->assertNotNull($this->user());
    }

    public function testDeleteAccount(): void
    {
        $this->browser = new Browser($this->server);
        $this->loginAs(TestDatabase::COMANAGER);

        $response = $this->browser->submit('delete', []);

        $this->assertRedirect($response, '/start');
        $this->assertNull($this->browser->cookie('PHPSESSID'), 'logged out');
        $this->assertNull(TestDatabase::row('SELECT * FROM `users` WHERE `u_id` = ?', [TestDatabase::COMANAGER_ID]));
        $this->assertNull(TestDatabase::row('SELECT * FROM `user_bots` WHERE `u_id` = ?', [TestDatabase::COMANAGER_ID]));
        $this->assertNotNull(TestDatabase::row('SELECT * FROM `bots` WHERE `b_id` = ?', [TestDatabase::BOT_ID]), 'the bot stays');
        $this->assertNotNull(TestDatabase::row('SELECT * FROM `user_bots` WHERE `u_id` = ?', [TestDatabase::MASTER_ID]));
    }

    public function testLogout(): void
    {
        $this->assertStringContainsString('<form method="post" action="/logout"', $this->browser->get('changedata')->body, 'logout button in the sidebar');
        $response = $this->browser->logout();

        $this->assertRedirect($response, '/start');
        $this->assertNull($this->browser->cookie('PHPSESSID'));
        $this->assertRedirect($this->browser->get('changedata'), '/start');
    }

    public function testLogoutWithoutLogin(): void
    {
        // What a POST from another site looks like with a SameSite=Lax cookie: no cookie. Deleting it anyway would log the visitor out.
        $response = (new Browser($this->server))->logout();
        $this->assertRedirect($response, '/start');
        $this->assertArrayNotHasKey('set-cookie', $response->headers);
    }

    public function testOldLogoutLinkDoesNotLogOut(): void
    {
        $response = $this->browser->get('logout');
        $this->assertSame(301, $response->status);
        $this->assertSame('/start', $response->header('Location'));
        $this->assertOk($this->browser->get('changedata'), 'still logged in');
    }

    public function testOldSessionIsInvalidAfterLogout(): void
    {
        $session = $this->browser->cookie('PHPSESSID');
        $this->assertNotNull($session);
        $this->browser->logout();

        $replay = new Browser($this->server);
        $response = $replay->get('changedata', ['Cookie' => "PHPSESSID={$session}"]);

        $this->assertRedirect($response, '/start');
    }

    public function testLoginRedirectsToStartAndShowsBots(): void
    {
        $other = new Browser($this->server);

        $response = $other->login(TestDatabase::COMANAGER);

        $this->assertRedirect($response, '/admin/start');
        $this->assertStringContainsString('TestBot', $other->get('admin/start')->body);
    }

    public function testSessionIdChangesOnLogin(): void
    {
        $other = new Browser($this->server);
        $other->get('login', ['Cookie' => 'PHPSESSID=fixedbyattacker123']);
        $other->post('login', ['username' => 'tester', 'password' => TestDatabase::PASSWORD], ['Cookie' => 'PHPSESSID=fixedbyattacker123']);

        $this->assertNotSame('fixedbyattacker123', $other->cookie('PHPSESSID'));
    }

    /** @return array<string, mixed>|null */
    private function user(): ?array
    {
        return TestDatabase::row('SELECT * FROM `users` WHERE `u_id` = ?', [TestDatabase::MASTER_ID]);
    }

    private function userValue(string $column): mixed
    {
        return ($this->user() ?? [])[$column] ?? null;
    }

    public function testNickIsTrimmedEverywhere(): void
    {
        $this->loginAs(TestDatabase::COMANAGER);
        try {
            $response = $this->browser->submit('changedata', ['username' => '  neuername  ', 'usermail' => ' comanager@example.org ']);

            $this->assertOk($response);
            $this->assertSame('neuername', TestDatabase::row('SELECT `u_nick` FROM `users` WHERE `u_id` = ?', [TestDatabase::COMANAGER_ID])['u_nick'] ?? null);
            $this->assertSame('comanager@example.org', TestDatabase::row('SELECT `u_mail` FROM `users` WHERE `u_id` = ?', [TestDatabase::COMANAGER_ID])['u_mail'] ?? null);
            $this->assertSame('neuername', TestDatabase::row('SELECT `u_name` FROM `user_bots` WHERE `u_id` = ?', [TestDatabase::COMANAGER_ID])['u_name'] ?? null);
        } finally {
            TestDatabase::run('UPDATE `users` SET `u_nick` = ? WHERE `u_id` = ?', [TestDatabase::COMANAGER, TestDatabase::COMANAGER_ID]);
            TestDatabase::run('UPDATE `user_bots` SET `u_name` = ? WHERE `u_id` = ?', [TestDatabase::COMANAGER, TestDatabase::COMANAGER_ID]);
        }
    }

    public function testTooLongNickIsRejected(): void
    {
        $this->loginAs(TestDatabase::COMANAGER);

        $response = $this->browser->submit('changedata', ['username' => str_repeat('x', 21), 'usermail' => 'comanager@example.org']);

        $this->assertOk($response);
        $this->assertStringContainsString('höchstens 20 Zeichen', $response->body);
        $this->assertSame(TestDatabase::COMANAGER, TestDatabase::row('SELECT `u_nick` FROM `users` WHERE `u_id` = ?', [TestDatabase::COMANAGER_ID])['u_nick'] ?? null);
    }
}
