<?php

declare(strict_types=1);

namespace Wkqb\Tests\Web;

use Wkqb\Tests\Support\FakeKubernetes;
use Wkqb\Tests\Support\TestDatabase;
use Wkqb\Tests\Support\WebTestCase;

/**
 * `bin/console cron:cleanup-bots` (Wkqb\Command\CleanupBotsCommand), like cron:cleanup-chats of wkstats. It asks the
 * fake Webkicks (tests/Support/FakeWebkicks.php): chats named "gibtsnicht…" don't exist, "gesperrt…" are blocked,
 * "kaputt…" fail with 503, all others exist. Only dry runs: a real run would write to log/ of the project.
 */
final class CleanupBotsTest extends WebTestCase
{
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        foreach ([
            ['0000000901', '3', 'gibtsnichtmehr', 'Weg'],
            ['0000000902', '4', 'gesperrtchat', 'Zu'],
            ['0000000903', '2', 'kaputtchat', 'Kaputt'],
            ['0000000904', '3', 'gibtsnichtlaeuft', 'Laeuft'],
        ] as [$id, $server, $chat, $name]) {
            TestDatabase::run(
                "INSERT INTO `bots` (`b_id`, `b_server`, `b_cid`, `b_name`, `b_sodium_pw`, `b_sodium_nonce`, `b_sid`, `b_sid_nonce`, `b_master`) VALUES (?, ?, ?, ?, '', '', '', '', ?)",
                [$id, $server, $chat, $name, TestDatabase::MASTER_ID],
            );
            TestDatabase::run(
                "INSERT INTO `user_bots` (`u_id`, `u_name`, `b_id`, `b_name`, `type`) VALUES (?, ?, ?, ?, 'data')",
                [TestDatabase::MASTER_ID, TestDatabase::USER, $id, $name],
            );
        }
    }

    protected function setUp(): void
    {
        parent::setUp();
        FakeKubernetes::putBotPod('0000000904');
    }

    public function testDryRunListsGoneBotsAndDeletesNothing(): void
    {
        $output = $this->runConsole('cron:cleanup-bots', '--dry-run');

        $this->assertStringContainsString('[dry-run] würde löschen: https://server3.webkicks.de/gibtsnichtmehr (404), Bot Weg (0000000901)', $output);
        // the real Webkicks wouldn't say "gesperrt" here: only the fake is asked
        $this->assertStringContainsString('[dry-run] würde löschen: https://server4.webkicks.de/gesperrtchat (gesperrt), Bot Zu (0000000902)', $output);
        $this->assertStringContainsString('übersprungen, Webkicks antwortet nicht wie erwartet: https://server2.webkicks.de/kaputtchat (Bot 0000000903)', $output);
        $this->assertStringContainsString('übersprungen, 404, aber der Bot läuft: https://server3.webkicks.de/gibtsnichtlaeuft (Bot 0000000904)', $output);
        $this->assertStringNotContainsString(TestDatabase::BOT_CHAT, $output, 'existing chats are not mentioned');
        $this->assertSame(5, (int) TestDatabase::value('SELECT COUNT(*) FROM `bots`'), 'nothing deleted');
        $this->assertSame(['wkqb-0000000904'], FakeKubernetes::names('Pod'), 'the running bot is left alone');
    }

    public function testExpectMismatchAborts(): void
    {
        [$exit, $output] = $this->server->runConsole('cron:cleanup-bots', '--dry-run', '--expect=5');

        $this->assertSame(1, $exit, $output);
        $this->assertStringContainsString('ABGEBROCHEN, nichts gelöscht: 2 Bots wären gelöscht worden, erwartet waren 5', $output);

        // option values are checked by the console
        [$exit, $output] = $this->server->runConsole('cron:cleanup-bots', '--dry-run', '--expect=zwei');
        $this->assertNotSame(0, $exit, $output);
    }

    public function testNothingIsDeletedWhileKubernetesIsDown(): void
    {
        FakeKubernetes::setDown(true);
        try {
            [$exit, $output] = $this->server->runConsole('cron:cleanup-bots', '--dry-run');
        } finally {
            FakeKubernetes::setDown(false);
        }

        $this->assertSame(1, $exit, $output);
        $this->assertStringContainsString('ABGEBROCHEN, nichts gelöscht: Kubernetes nicht erreichbar', $output);
        $this->assertStringNotContainsString('würde löschen', $output);
    }

    public function testIsListed(): void
    {
        $this->assertStringContainsString('cron:cleanup-bots', $this->runConsole('list'));
    }
}
