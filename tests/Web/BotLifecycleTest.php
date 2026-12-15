<?php

declare(strict_types=1);

namespace Wkqb\Tests\Web;

use Wkqb\Tests\Support\FakeKubernetes;
use Wkqb\Tests\Support\FakeWebkicks;
use Wkqb\Tests\Support\TestDatabase;
use Wkqb\Tests\Support\WebTestCase;

/**
 * Starting and stopping a bot with the buttons (AJAX endpoints), against the fake Webkicks
 * (credential check) and the fake Kubernetes API (Secret and Pod of the bot).
 */
final class BotLifecycleTest extends WebTestCase
{
    private const NAME = 'wkqb-' . TestDatabase::BOT_ID;

    protected function setUp(): void
    {
        parent::setUp();
        $this->loginAs();
    }

    public function testStartCreatesSecretAndPod(): void
    {
        $response = $this->browser->submit('js/botlogin.php?id=' . TestDatabase::BOT_PUBLIC_ID, []);

        $this->assertOk($response);
        $this->assertSame('true', $response->body);

        $secret = FakeKubernetes::object('Secret', self::NAME);
        $this->assertNotNull($secret);
        $this->assertSame(FakeWebkicks::PASSWORD, base64_decode($secret['data']['WK_PASSWORD']));
        $this->assertSame(TestDatabase::BOT_NAME, base64_decode($secret['data']['WK_USERNAME']));
        $this->assertSame('https://server1.webkicks.de/testchat/', base64_decode($secret['data']['WK_CHATURL']));
        $this->assertSame(
            rtrim($this->server->url, '/') . '/api/config.php?b_id=' . TestDatabase::BOT_ID,
            base64_decode($secret['data']['WKQB_CONFIG_URL']),
        );

        $pod = FakeKubernetes::object('Pod', self::NAME);
        $this->assertNotNull($pod);
        $this->assertSame('Never', $pod['spec']['restartPolicy']);
        $container = $pod['spec']['containers'][0];
        $this->assertSame('ghcr.io/wkprojects/wkqb:main', $container['image']);
        $this->assertSame([['secretRef' => ['name' => self::NAME]]], $container['envFrom']);
        $this->assertSame(1, $this->running());

        $this->assertSame('Bot gestartet.', $this->lastLogMessage());
        // the header shows the bot as running (green), its chat as tooltip
        $this->assertStringContainsString('id="bot' . TestDatabase::BOT_PUBLIC_ID . '" class="bot-running" href="/admin/config/' . TestDatabase::BOT_PUBLIC_ID . '" title="server1 / testchat" data-chat="server1 / testchat"', $this->browser->get('admin/config/' . TestDatabase::BOT_PUBLIC_ID)->body);
    }

    public function testStartWhenAlreadyRunning(): void
    {
        FakeKubernetes::putBotPod(TestDatabase::BOT_ID);

        $response = $this->browser->submit('js/botlogin.php?id=' . TestDatabase::BOT_PUBLIC_ID, []);

        $this->assertOk($response);
        $this->assertSame('isloggedin', $response->body);
        $this->assertNull(FakeKubernetes::object('Secret', self::NAME));
    }

    public function testStartWhileTheOldPodIsStillStopping(): void
    {
        FakeKubernetes::putBotPod(TestDatabase::BOT_ID, [], ['deletionTimestamp' => gmdate('Y-m-d\TH:i:s\Z')]);

        $this->assertSame('isloggedin', $this->browser->submit('js/botlogin.php?id=' . TestDatabase::BOT_PUBLIC_ID, [])->body);
    }

    public function testStartReplacesACrashedPod(): void
    {
        FakeKubernetes::putBotPod(TestDatabase::BOT_ID, ['phase' => 'Failed']);

        $this->assertSame('true', $this->browser->submit('js/botlogin.php?id=' . TestDatabase::BOT_PUBLIC_ID, [])->body);

        $this->assertSame('Running', FakeKubernetes::object('Pod', self::NAME)['status']['phase'] ?? null);
    }

    public function testStartWithWrongChatPassword(): void
    {
        $this->setBotPassword('falsch');
        try {
            $response = $this->browser->submit('js/botlogin.php?id=' . TestDatabase::BOT_PUBLIC_ID, []);

            $this->assertOk($response);
            $this->assertSame('wrongdata', $response->body);
            $this->assertSame([], FakeKubernetes::objects());
            $this->assertSame('Chat-Login fehlgeschlagen.', $this->lastLogMessage());
        } finally {
            $this->setBotPassword(FakeWebkicks::PASSWORD);
        }
    }

    public function testStartWhileTheChatAccountIsStillLoggedIn(): void
    {
        TestDatabase::run('UPDATE `bots` SET `b_cid` = ? WHERE `b_id` = ?', ['eingeloggtchat', TestDatabase::BOT_ID]);
        try {
            $response = $this->browser->submit('js/botlogin.php?id=' . TestDatabase::BOT_PUBLIC_ID, []);

            $this->assertOk($response);
            $this->assertSame('true', $response->body);
            $this->assertSame([self::NAME], FakeKubernetes::names('Pod'));
        } finally {
            TestDatabase::run('UPDATE `bots` SET `b_cid` = ? WHERE `b_id` = ?', [TestDatabase::BOT_CHAT, TestDatabase::BOT_ID]);
        }
    }

    public function testStartWithUnknownWebkicksAnswer(): void
    {
        TestDatabase::run('UPDATE `bots` SET `b_cid` = ? WHERE `b_id` = ?', ['wartungchat', TestDatabase::BOT_ID]);
        try {
            $response = $this->browser->submit('js/botlogin.php?id=' . TestDatabase::BOT_PUBLIC_ID, []);

            $this->assertOk($response);
            $this->assertSame('false', $response->body);
            $this->assertSame([], FakeKubernetes::objects());
            $this->assertStringContainsString('Webkicks: unknown user status', $this->server->newErrors());
        } finally {
            TestDatabase::run('UPDATE `bots` SET `b_cid` = ? WHERE `b_id` = ?', [TestDatabase::BOT_CHAT, TestDatabase::BOT_ID]);
        }
    }

    public function testStartWhileWebkicksIsDown(): void
    {
        TestDatabase::run('UPDATE `bots` SET `b_cid` = ? WHERE `b_id` = ?', ['kaputtchat', TestDatabase::BOT_ID]);
        try {
            $response = $this->browser->submit('js/botlogin.php?id=' . TestDatabase::BOT_PUBLIC_ID, []);

            $this->assertOk($response);
            $this->assertSame('false', $response->body);
            $this->assertSame([], FakeKubernetes::objects());
            $this->assertStringContainsString('Webkicks:', $this->server->newErrors());
        } finally {
            TestDatabase::run('UPDATE `bots` SET `b_cid` = ? WHERE `b_id` = ?', [TestDatabase::BOT_CHAT, TestDatabase::BOT_ID]);
        }
    }

    public function testStopDeletesSecretAndPod(): void
    {
        $this->assertSame('true', $this->browser->submit('js/botlogin.php?id=' . TestDatabase::BOT_PUBLIC_ID, [])->body);

        $response = $this->browser->submit('js/botlogout.php?id=' . TestDatabase::BOT_PUBLIC_ID, []);

        $this->assertOk($response);
        $this->assertSame('true', $response->body);
        $this->assertSame([], FakeKubernetes::objects());
        $this->assertSame('Bot ausgeloggt.', $this->lastLogMessage());
        $this->assertSame(0, $this->running());
    }

    public function testStopWhenNotRunning(): void
    {
        $response = $this->browser->submit('js/botlogout.php?id=' . TestDatabase::BOT_PUBLIC_ID, []);

        $this->assertOk($response);
        $this->assertSame('notloggedin', $response->body);
    }

    public function testOnlyOwnBots(): void
    {
        $this->browser = new \Wkqb\Tests\Support\Browser($this->server);
        $this->loginAs(TestDatabase::OUTSIDER);

        $response = $this->browser->submit('js/botlogin.php?id=' . TestDatabase::BOT_PUBLIC_ID, []);

        $this->assertOk($response);
        $this->assertSame('false', $response->body);
        $this->assertSame([], FakeKubernetes::objects());
    }

    private function setBotPassword(string $password): void
    {
        $encrypted = TestDatabase::encrypt($password);
        TestDatabase::run(
            'UPDATE `bots` SET `b_sodium_pw` = ?, `b_sodium_nonce` = ? WHERE `b_id` = ?',
            [$encrypted['password'], $encrypted['nonce'], TestDatabase::BOT_ID],
        );
    }

    private function running(): int
    {
        return (int) (TestDatabase::row('SELECT `b_running` FROM `bots` WHERE `b_id` = ?', [TestDatabase::BOT_ID])['b_running'] ?? -1);
    }

    private function lastLogMessage(): ?string
    {
        $row = TestDatabase::row('SELECT `message` FROM `system_logs` WHERE `bot` = ? ORDER BY `id` DESC LIMIT 1', [TestDatabase::BOT_ID]);
        return $row['message'] ?? null;
    }
}
