<?php

declare(strict_types=1);

namespace Wkqb\Tests\Web;

use Wkqb\Tests\Support\Browser;
use Wkqb\Tests\Support\FakeKubernetes;
use Wkqb\Tests\Support\Response;
use Wkqb\Tests\Support\TestDatabase;
use Wkqb\Tests\Support\WebTestCase;

/**
 * The {id} in the URLs of the bot pages (bots.b_public_id) always means the same bot: a page that is still open in another
 * tab saves, starts and stops the bot it shows, whatever happened to the user's bot list since. The id used to be the
 * position in that list. Every test starts with a fresh database.
 */
final class BotUrlTest extends WebTestCase
{
    /** In the list before TestDatabase::BOT_NAME */
    private const OTHER_ID = 'aaaaaaaaaa';
    private const OTHER_NAME = 'Alpha';

    protected function setUp(): void
    {
        parent::setUp();
        TestDatabase::reset();
        $this->loginAs();
    }

    public function testOpenFormSavesItsBotAfterAnotherOneWasAdded(): void
    {
        $action = $this->quotesFormAction();
        $this->addOtherBot();

        $response = $this->saveQuotes($action);

        $this->assertOk($response);
        $this->assertStringContainsString('für ' . TestDatabase::BOT_NAME, $response->body);
        $this->assertSame('neu', $this->quotes(TestDatabase::BOT_ID));
        $this->assertSame('alt', $this->quotes(self::OTHER_ID));
    }

    public function testOpenFormSavesItsBotAfterAnotherOneWasRemoved(): void
    {
        $this->addOtherBot();
        $action = $this->quotesFormAction();
        $this->removeOtherBot();

        $this->assertOk($this->saveQuotes($action));

        $this->assertSame('neu', $this->quotes(TestDatabase::BOT_ID));
    }

    public function testOpenFormOfARemovedBotSavesNothing(): void
    {
        $this->addOtherBot();
        $action = $this->quotesFormAction(self::OTHER_NAME);
        $this->removeOtherBot();

        $this->assertRedirect($this->saveQuotes($action), '/admin/start');

        $this->assertSame("Erster Spruch\nZweiter Spruch", $this->quotes(TestDatabase::BOT_ID));
        $this->assertSame('alt', $this->quotes(self::OTHER_ID));
    }

    public function testLoginButtonStartsItsBotAfterAnotherOneWasAdded(): void
    {
        $page = $this->browser->get($this->configUrl())->body;
        $id = $this->match('/data-bot-action="login" data-bot="(\d+)"/', $page);
        $this->addOtherBot();

        $this->assertSame('true', $this->browser->submit("js/botlogin.php?id={$id}", [])->body);

        $this->assertNotNull(FakeKubernetes::object('Pod', 'wkqb-' . TestDatabase::BOT_ID));
        $this->assertNull(FakeKubernetes::object('Pod', 'wkqb-' . self::OTHER_ID));
    }

    public function testUrlStaysTheSameWithANewBotId(): void
    {
        $url = $this->configUrl();

        $this->browser->submit('admin/master/' . TestDatabase::BOT_PUBLIC_ID, ['newmaster' => '', 'botha' => '', 'admins' => '', 'mods' => '', 'newid' => '1', 'delbot' => '0']);

        $this->assertNull(TestDatabase::row('SELECT 1 FROM `bots` WHERE `b_id` = ?', [TestDatabase::BOT_ID]));
        $this->assertSame($url, $this->configUrl());
        $this->assertOk($this->browser->get($url));
    }

    public function testUrlIsTheSameForAllManagersAndOnlyThem(): void
    {
        $url = $this->configUrl();

        $comanager = new Browser($this->server);
        $comanager->login(TestDatabase::COMANAGER);
        $this->assertStringContainsString('href="' . $url . '"', $comanager->get('admin/start')->body);
        $this->assertOk($comanager->get($url));

        $outsider = new Browser($this->server);
        $outsider->login(TestDatabase::OUTSIDER);
        $this->assertRedirect($outsider->get($url), '/admin/start');
    }

    public function testUrlStaysTheSameAfterGivingTheBotUpAndAddingItAgain(): void
    {
        $this->addOtherBot();
        $url = $this->configUrl(self::OTHER_NAME);
        $this->removeOtherBot();
        $this->assertRedirect($this->browser->get($url), '/admin/start');

        $this->browser->submit('admin/addbot', ['botid' => self::OTHER_ID]);

        $this->assertSame($url, $this->configUrl(self::OTHER_NAME));
    }

    public function testPositionsFromOldLinksGoToTheBotList(): void
    {
        $this->addOtherBot();

        foreach (['0', '1'] as $position) {
            $this->assertRedirect($this->browser->get("admin/quotes/{$position}"), '/admin/start');
            $this->assertRedirect($this->saveQuotes("admin/quotes/{$position}"), '/admin/start');
        }
        $this->assertSame("Erster Spruch\nZweiter Spruch", $this->quotes(TestDatabase::BOT_ID));
        $this->assertSame('alt', $this->quotes(self::OTHER_ID));
    }

    private function addOtherBot(): void
    {
        TestDatabase::run(
            "INSERT INTO `bots` (`b_id`, `b_server`, `b_cid`, `b_name`, `b_sodium_pw`, `b_sodium_nonce`, `b_master`, `b_quotes`) VALUES (?, '1', 'testchat', ?, '', '', ?, 'alt')",
            [self::OTHER_ID, self::OTHER_NAME, TestDatabase::COMANAGER_ID],
        );
        $this->assertStringContainsString('wurde deinem Account zugeordnet', $this->browser->submit('admin/addbot', ['botid' => self::OTHER_ID])->body);
        $start = $this->browser->get('admin/start')->body;
        $this->assertLessThan(strpos($start, '>' . TestDatabase::BOT_NAME . '</a>'), strpos($start, '>' . self::OTHER_NAME . '</a>'), 'listed first');
    }

    private function removeOtherBot(): void
    {
        $url = str_replace('/config/', '/removebot/', $this->configUrl(self::OTHER_NAME));
        $this->assertRedirect($this->browser->submit($url, []), '/admin/start');
        $this->assertNull(TestDatabase::row('SELECT 1 FROM `user_bots` WHERE `b_id` = ?', [self::OTHER_ID]));
    }

    /** The link of a bot in the navigation */
    private function configUrl(string $botName = TestDatabase::BOT_NAME): string
    {
        return $this->match('~href="(/admin/config/\d+)"[^>]*>' . $botName . '</a>~', $this->browser->get('admin/start')->body);
    }

    /** Opens the quotes page of a bot; returns where its form goes */
    private function quotesFormAction(string $botName = TestDatabase::BOT_NAME): string
    {
        $page = $this->browser->get(str_replace('/config/', '/quotes/', $this->configUrl($botName)))->body;
        $this->assertStringContainsString("für {$botName}", $page);
        return $this->match('~<form method="post" action="(/admin/quotes/\d+)"~', $page);
    }

    private function match(string $pattern, string $page): string
    {
        if (preg_match($pattern, $page, $match) !== 1) {
            self::fail("Not on the page: {$pattern}");
        }
        return $match[1] ?? '';
    }

    private function saveQuotes(string $action): Response
    {
        return $this->browser->submit($action, ['interval' => '0', 'hours' => '*', 'prefix' => '', 'suffix' => '', 'quotes' => 'neu']);
    }

    private function quotes(string $botId): mixed
    {
        return TestDatabase::value('SELECT `b_quotes` FROM `bots` WHERE `b_id` = ?', [$botId]);
    }
}
