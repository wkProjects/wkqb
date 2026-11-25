<?php

declare(strict_types=1);

namespace Wkqb\Tests\Web;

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

    public function testWrongPassword(): void
    {
        $response = $this->browser->login(TestDatabase::USER, 'falsch');

        $this->assertOk($response);
        $this->assertNull($this->browser->cookie('PHPSESSID'));
        $this->assertRedirect($this->browser->get('admin/start'), '/start');
    }

    public function testLogout(): void
    {
        $this->loginAs();

        $this->assertClean($this->browser->get('logout'));

        $this->assertRedirect($this->browser->get('admin/start'), '/start');
    }

    public function testPostWithoutCsrfTokenIsRejected(): void
    {
        $this->loginAs();

        $response = $this->browser->post('admin/quotes/0', ['interval' => '0', 'hours' => '*', 'quotes' => 'gehackt']);

        $this->assertSame(403, $response->status);
        $this->assertSame("Erster Spruch\nZweiter Spruch", TestDatabase::row('SELECT `b_quotes` FROM `bots` WHERE `b_id` = ?', [TestDatabase::BOT_ID])['b_quotes'] ?? null);
    }
}
