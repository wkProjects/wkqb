<?php

declare(strict_types=1);

namespace Wkqb\Tests\Web;

use Wkqb\Tests\Support\TestDatabase;
use Wkqb\Tests\Support\WebTestCase;

/** Password reset by link (PasswordController, bin/console cron:password-resets), as in wkstats. */
final class PasswordResetTest extends WebTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        TestDatabase::run('DELETE FROM `reset_requests`');
        TestDatabase::run('UPDATE `users` SET `reset_hash` = NULL, `reset_expires` = NULL');
    }

    public function testRequestIsQueuedAndProcessedByCron(): void
    {
        $response = $this->browser->post('passwort', ['login' => TestDatabase::USER]);
        $this->assertSame(303, $response->status, 'redirect after POST');
        $this->assertSame('/passwort?gesendet', $response->header('Location'));
        $this->assertNotNull(TestDatabase::row('SELECT `id` FROM `reset_requests` WHERE `login` = ?', [TestDatabase::USER]));

        $sent = $this->browser->get('passwort?gesendet');
        $this->assertOk($sent);
        $this->assertStringContainsString('Falls ein Account', $sent->body);
        $this->assertStringNotContainsString('<form method="post" action="/passwort">', $sent->body);

        $this->runCron();
        $this->assertNull(TestDatabase::row('SELECT `id` FROM `reset_requests`'));
        $this->assertNotNull(TestDatabase::row('SELECT `reset_hash` FROM `users` WHERE `id` = ? AND `reset_hash` IS NOT NULL', [TestDatabase::MASTER_ID]));
    }

    public function testRequestByMailAddress(): void
    {
        $this->browser->post('passwort', ['login' => 'comanager@example.org']);

        $this->runCron();

        $this->assertNotNull(TestDatabase::row('SELECT `reset_hash` FROM `users` WHERE `id` = ? AND `reset_hash` IS NOT NULL', [TestDatabase::COMANAGER_ID]));
        $this->assertNull(TestDatabase::row('SELECT `reset_hash` FROM `users` WHERE `id` = ? AND `reset_hash` IS NOT NULL', [TestDatabase::MASTER_ID]));
    }

    public function testNoNewLinkWithinTenMinutes(): void
    {
        $this->browser->post('passwort', ['login' => TestDatabase::USER]);
        $this->runCron();
        $first = TestDatabase::row('SELECT `reset_hash` FROM `users` WHERE `id` = ?', [TestDatabase::MASTER_ID])['reset_hash'] ?? null;

        $this->browser->post('passwort', ['login' => TestDatabase::USER]);
        $this->runCron();

        $this->assertNotNull($first);
        $this->assertSame($first, TestDatabase::row('SELECT `reset_hash` FROM `users` WHERE `id` = ?', [TestDatabase::MASTER_ID])['reset_hash'] ?? null);
    }

    public function testSameAnswerForUnknownAccounts(): void
    {
        $known = $this->browser->post('passwort', ['login' => TestDatabase::USER]);
        $unknown = $this->browser->post('passwort', ['login' => 'niemand@example.org']);
        $this->assertSame([$known->status, $known->header('Location'), $known->body], [$unknown->status, $unknown->header('Location'), $unknown->body]);
    }

    public function testEmptyRequestShowsError(): void
    {
        $response = $this->browser->post('passwort', ['login' => '  ']);
        $this->assertSame(422, $response->status);
        $this->assertStringContainsString('Bitte gib deinen Nickname', $response->body);
        $this->assertStringContainsString('<form method="post" action="/passwort">', $response->body);
        $this->assertNull(TestDatabase::row('SELECT `id` FROM `reset_requests`'), 'nothing queued');
    }

    public function testSetNewPasswordWithLink(): void
    {
        $token = bin2hex(random_bytes(32));
        // a locked account (Auth) is unlocked by the new password
        TestDatabase::run('UPDATE `users` SET `reset_hash` = ?, `reset_expires` = ?, `login_failures` = 2, `login_locked_until` = ? WHERE `id` = ?', [hash('sha256', $token), time() + 3600, time() + 600, TestDatabase::OUTSIDER_ID]);

        $this->assertOk($form = $this->browser->get("passwort/{$token}"));
        $this->assertStringContainsString('Hallo ' . TestDatabase::OUTSIDER, $form->body);
        $this->assertStringContainsString('action="/passwort/' . $token . '"', $form->body);

        $tooShort = $this->browser->post("passwort/{$token}", ['passwort1' => 'kurz', 'passwort2' => 'kurz']);
        $this->assertSame(422, $tooShort->status);
        $this->assertStringContainsString('mindestens 8 Zeichen', $tooShort->body);

        $mismatch = $this->browser->post("passwort/{$token}", ['passwort1' => 'neuespasswort', 'passwort2' => 'anderespasswort']);
        $this->assertSame(422, $mismatch->status);
        $this->assertStringContainsString('nicht identisch', $mismatch->body);

        $done = $this->browser->post("passwort/{$token}", ['passwort1' => 'neuespasswort', 'passwort2' => 'neuespasswort']);
        $this->assertSame(303, $done->status);
        $this->assertSame('/passwort?gespeichert', $done->header('Location'));
        $this->assertStringContainsString('Dein neues Passwort ist gespeichert', $this->browser->get('passwort?gespeichert')->body);
        $this->assertSame(302, $this->browser->login(TestDatabase::OUTSIDER, 'neuespasswort')->status);

        // the link works only once
        $again = $this->browser->get("passwort/{$token}");
        $this->assertSame(404, $again->status);
        $this->assertStringContainsString('ungültig oder abgelaufen', $again->body);
        $this->assertSame(404, $this->browser->post("passwort/{$token}", ['passwort1' => 'nochmal1234', 'passwort2' => 'nochmal1234'])->status);

        TestDatabase::run('UPDATE `users` SET `password` = (SELECT `password` FROM (SELECT `password` FROM `users` WHERE `id` = ?) AS master) WHERE `id` = ?', [TestDatabase::MASTER_ID, TestDatabase::OUTSIDER_ID]);
    }

    public function testOldPasswordStaysValidUntilTheLinkIsUsed(): void
    {
        $this->browser->post('passwort', ['login' => TestDatabase::USER]);
        $this->runCron();

        $this->assertSame(302, $this->browser->login()->status);
    }

    public function testMalformedAndExpiredLinks(): void
    {
        $this->assertStringContainsString('ungültig oder abgelaufen', $this->browser->get('passwort/kein-token')->body);

        $token = bin2hex(random_bytes(32));
        TestDatabase::run('UPDATE `users` SET `reset_hash` = ?, `reset_expires` = ? WHERE `id` = ?', [hash('sha256', $token), time() - 1, TestDatabase::OUTSIDER_ID]);
        $this->assertSame(404, $this->browser->get("passwort/{$token}")->status);
    }

    private function runCron(): void
    {
        $this->runConsole('cron:password-resets');
    }
}
