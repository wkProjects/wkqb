<?php

declare(strict_types=1);

namespace Wkqb\Tests\Web;

use PHPUnit\Framework\Attributes\DataProvider;
use Wkqb\Tests\Support\TestDatabase;
use Wkqb\Tests\Support\WebTestCase;

/** Who may open which bot page; only reads, nothing is changed. */
final class AccessControlTest extends WebTestCase
{
    private const BOT_PAGES = ['config', 'quotes', 'quotelist', 'hangman', 'wordmix', 'points', 'quiz', 'greetings', 'ki', 'cmds', 'calendar', 'log', 'master', 'removebot'];

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        // the hangman page logs a warning in the default "text" mode (see KnownBugsTest), here only access matters
        TestDatabase::run('UPDATE `bots` SET `b_hmout` = ? WHERE `b_id` = ?', ['gerade:ff6600', TestDatabase::BOT_ID]);
    }

    /** @return iterable<string, array{string}> */
    public static function botPages(): iterable
    {
        foreach (self::BOT_PAGES as $page) {
            yield $page => [$page];
        }
    }

    /** @return iterable<string, array{string}> */
    public static function accountPages(): iterable
    {
        foreach (['admin/start', 'admin/addbot', 'changedata', 'delete'] as $page) {
            yield $page => [$page];
        }
    }

    #[DataProvider('botPages')]
    public function testLoggedOutIsRedirectedToStart(string $page): void
    {
        $this->assertRedirect($this->browser->get("admin/{$page}/" . TestDatabase::BOT_PUBLIC_ID), '/start', $page);
    }

    #[DataProvider('accountPages')]
    public function testLoggedOutAccountPagesRedirectToStart(string $page): void
    {
        $this->assertRedirect($this->browser->get($page), '/start', $page);
    }

    #[DataProvider('botPages')]
    public function testOutsiderCannotOpenForeignBot(string $page): void
    {
        $this->loginAs(TestDatabase::OUTSIDER);

        $response = $this->browser->get("admin/{$page}/" . TestDatabase::BOT_PUBLIC_ID);

        $this->assertRedirect($response, '/admin/start', $page);
    }

    #[DataProvider('botPages')]
    public function testOutsiderCannotOpenForeignBotWithOtherNumber(string $page): void
    {
        $this->loginAs(TestDatabase::OUTSIDER);

        $this->assertRedirect($this->browser->get("admin/{$page}/5"), '/admin/start', $page);
    }

    #[DataProvider('botPages')]
    public function testComanagerCanOpenBotPages(string $page): void
    {
        $this->loginAs(TestDatabase::COMANAGER);

        $response = $this->browser->get("admin/{$page}/" . TestDatabase::BOT_PUBLIC_ID);

        if ($page === 'master') {
            $this->assertRedirect($response, '/admin/start', 'only the master gets the master page');
            return;
        }
        $this->assertOk($response, $page);
        $this->assertStringContainsString(TestDatabase::BOT_NAME, $response->body);
    }

    public function testComanagerSeesRemovebotInsteadOfMaster(): void
    {
        $this->loginAs(TestDatabase::COMANAGER);

        $body = $this->browser->get('admin/config/' . TestDatabase::BOT_PUBLIC_ID)->body;

        $this->assertStringContainsString('href="/admin/removebot/' . TestDatabase::BOT_PUBLIC_ID . '"', $body);
        $this->assertStringContainsString('Bot abgeben', $body);
        $this->assertStringNotContainsString('href="/admin/master/', $body);
    }

    public function testMasterSeesMasterInsteadOfRemovebot(): void
    {
        $this->loginAs();

        $body = $this->browser->get('admin/config/' . TestDatabase::BOT_PUBLIC_ID)->body;

        $this->assertStringContainsString('href="/admin/master/' . TestDatabase::BOT_PUBLIC_ID . '"', $body);
        $this->assertStringNotContainsString('href="/admin/removebot/', $body);
    }

    public function testMasterCannotOpenRemovebot(): void
    {
        $this->loginAs();

        $this->assertRedirect($this->browser->get('admin/removebot/' . TestDatabase::BOT_PUBLIC_ID), '/admin/start');
    }

    /** @return iterable<string, array{string}> */
    public static function postPages(): iterable
    {
        foreach (['admin/quotes/' . TestDatabase::BOT_PUBLIC_ID, 'admin/config/' . TestDatabase::BOT_PUBLIC_ID, 'admin/addbot', 'changedata', 'delete', 'admin/removebot/' . TestDatabase::BOT_PUBLIC_ID, 'js/botlogin.php?id=' . TestDatabase::BOT_PUBLIC_ID] as $page) {
            yield $page => [$page];
        }
    }

    #[DataProvider('postPages')]
    public function testPostWithoutCsrfTokenIsForbidden(string $page): void
    {
        $this->loginAs(TestDatabase::COMANAGER);

        $response = $this->browser->post($page, ['quotes' => 'x', 'submit' => '1']);

        $this->assertSame(403, $response->status, $page);
        $this->assertClean($response);
    }

    #[DataProvider('postPages')]
    public function testPostWithWrongCsrfTokenIsForbidden(string $page): void
    {
        $this->loginAs(TestDatabase::COMANAGER);

        $response = $this->browser->post($page, ['token' => str_repeat('0', 64), 'submit' => '1']);

        $this->assertSame(403, $response->status, $page);
    }

    public function testPostWithoutSessionIsForbidden(): void
    {
        $response = $this->browser->post('admin/quotes/' . TestDatabase::BOT_PUBLIC_ID, ['quotes' => 'x', 'token' => 'abc']);

        $this->assertSame(403, $response->status);
        $this->assertSame("Erster Spruch\nZweiter Spruch", TestDatabase::row('SELECT `b_quotes` FROM `bots` WHERE `b_id` = ?', [TestDatabase::BOT_ID])['b_quotes'] ?? null);
    }

    public function testTokenArrayIsRejected(): void
    {
        $this->loginAs();

        $response = $this->browser->post('admin/quotes/' . TestDatabase::BOT_PUBLIC_ID, ['token[]' => 'x']);

        $this->assertSame(403, $response->status);
    }

    /** @return iterable<string, array{string}> */
    public static function ajaxEndpoints(): iterable
    {
        foreach (['botlogin', 'botlogout'] as $name) {
            yield $name => ["js/{$name}.php?id=" . TestDatabase::BOT_PUBLIC_ID];
        }
    }

    public function testReloadEndpointIsGone(): void
    {
        // the reload button never worked (the bot can't be told to reload from here) and was removed
        $this->loginAs();

        $this->assertSame(404, $this->browser->submit('js/botreload.php?id=' . TestDatabase::BOT_PUBLIC_ID, [])->status);
    }

    #[DataProvider('ajaxEndpoints')]
    public function testAjaxEndpointsArePostOnly(string $path): void
    {
        $this->loginAs();

        $this->assertSame(405, $this->browser->get($path)->status);
    }

    #[DataProvider('ajaxEndpoints')]
    public function testAjaxEndpointsRejectPostWithoutCsrfToken(string $path): void
    {
        $this->loginAs();

        $this->assertSame(403, $this->browser->post($path, [])->status);
    }

    #[DataProvider('ajaxEndpoints')]
    public function testAjaxEndpointsWithoutSession(string $path): void
    {
        $this->assertSame(403, $this->browser->post($path, ['token' => 'abc'])->status);
    }

    public function testCronEndpointsAreGone(): void
    {
        // the jobs are console commands now (bin/console), nothing to call from outside
        $this->assertSame(404, $this->browser->get('cronscripts/job.php')->status);
        $this->assertSame(404, $this->browser->get('cronscripts/password_resets.php')->status);
    }

    public function testSecurityHeadersOfLoggedInPages(): void
    {
        $this->loginAs();

        $response = $this->browser->get('admin/start');

        $csp = (string) $response->header('Content-Security-Policy');
        $this->assertStringContainsString("frame-ancestors 'none'", $csp);
        $this->assertStringContainsString("script-src 'self';", $csp, 'no inline scripts allowed');
        $this->assertStringContainsString("style-src 'self';", $csp, 'no inline styles allowed');
        $this->assertSame('nosniff', $response->header('X-Content-Type-Options'));
    }
}
