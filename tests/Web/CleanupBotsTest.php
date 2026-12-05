<?php

declare(strict_types=1);

namespace Wkqb\Tests\Web;

use Wkqb\Tests\Support\FakeKubernetes;
use Wkqb\Tests\Support\TestDatabase;
use Wkqb\Tests\Support\WebTestCase;

/**
 * `bin/console cron:cleanup-bots` (Wkqb\Command\CleanupBotsCommand), like cron:cleanup-chats of wkstats. It asks the
 * fake Webkicks (tests/Support/FakeWebkicks.php): chats named "gibtsnicht…" don't exist, "gesperrt…" are blocked,
 * "kaputt…" fail with 503, all others exist. Real runs log to the table cron_logs (Wkqb\CronLog).
 */
final class CleanupBotsTest extends WebTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // again before every test: a real run deletes some of them
        foreach ([
            ['0000000901', '3', 'gibtsnichtmehr', 'Weg'],
            ['0000000902', '4', 'gesperrtchat', 'Zu'],
            ['0000000903', '2', 'kaputtchat', 'Kaputt'],
            ['0000000904', '3', 'gibtsnichtlaeuft', 'Laeuft'],
        ] as [$id, $server, $chat, $name]) {
            TestDatabase::run(
                "INSERT IGNORE INTO `bots` (`b_id`, `b_server`, `b_cid`, `b_name`, `b_sodium_pw`, `b_sodium_nonce`, `b_sid`, `b_sid_nonce`, `b_master`) VALUES (?, ?, ?, ?, '', '', '', '', ?)",
                [$id, $server, $chat, $name, TestDatabase::MASTER_ID],
            );
            TestDatabase::run(
                "INSERT IGNORE INTO `user_bots` (`u_id`, `u_name`, `b_id`, `b_name`, `type`) VALUES (?, ?, ?, ?, 'data')",
                [TestDatabase::MASTER_ID, TestDatabase::USER, $id, $name],
            );
        }
        TestDatabase::run('DELETE FROM `cron_logs`');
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
        $this->assertSame([], $this->cronLog(), 'a dry run logs nothing');
    }

    public function testRunDeletesGoneBotsAndLogsIt(): void
    {
        $output = $this->runConsole('cron:cleanup-bots');

        $this->assertSame([
            'cron:cleanup-bots übersprungen, Webkicks antwortet nicht wie erwartet: https://server2.webkicks.de/kaputtchat (Bot 0000000903)',
            'cron:cleanup-bots übersprungen, 404, aber der Bot läuft: https://server3.webkicks.de/gibtsnichtlaeuft (Bot 0000000904)',
            'cron:cleanup-bots gelöscht: https://server3.webkicks.de/gibtsnichtmehr (404), Bot Weg (0000000901)',
            'cron:cleanup-bots gelöscht: https://server4.webkicks.de/gesperrtchat (gesperrt), Bot Zu (0000000902)',
        ], $this->cronLog());
        $this->assertStringContainsString('gelöscht: https://server3.webkicks.de/gibtsnichtmehr (404), Bot Weg (0000000901)', $output);
        $statement = TestDatabase::pdo()->prepare('SELECT `b_id` FROM `bots` ORDER BY `b_id`');
        $statement->execute();
        $this->assertSame(['0000000903', '0000000904', TestDatabase::BOT_ID], $statement->fetchAll(\PDO::FETCH_COLUMN));
    }

    public function testRunDeletesOldLogEntries(): void
    {
        TestDatabase::run("INSERT INTO `cron_logs` (`timestamp`, `command`, `message`) VALUES (NOW() - INTERVAL 91 DAY, 'cron:cleanup-bots', 'alt')");
        TestDatabase::run("INSERT INTO `cron_logs` (`timestamp`, `command`, `message`) VALUES (NOW() - INTERVAL 89 DAY, 'cron:cleanup-bots', 'neu')");

        // aborts before deleting any bot (2 instead of 5), but only after the old entries are gone
        [$exit, $output] = $this->server->runConsole('cron:cleanup-bots', '-v', '--expect=5');

        $this->assertSame(1, $exit, $output);
        $this->assertStringContainsString('1 alte Log-Einträge gelöscht', $output);
        $log = $this->cronLog();
        $this->assertSame('cron:cleanup-bots neu', $log[0]);
        $this->assertNotContains('cron:cleanup-bots alt', $log);
        $this->assertContains('cron:cleanup-bots ABGEBROCHEN, nichts gelöscht: 2 Bots wären gelöscht worden, erwartet waren 5 (--expect)', $log);
        $this->assertSame(5, (int) TestDatabase::value('SELECT COUNT(*) FROM `bots`'), 'nothing deleted');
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

    /** @return list<string> "command message" of the entries in cron_logs, oldest first */
    private function cronLog(): array
    {
        $statement = TestDatabase::pdo()->prepare('SELECT `command`, `message` FROM `cron_logs` ORDER BY `id`');
        $statement->execute();
        return array_values(array_map(
            static fn (array $row): string => "{$row['command']} {$row['message']}",
            $statement->fetchAll(),
        ));
    }
}
