<?php

declare(strict_types=1);

namespace Wkqb\Tests\Web;

use Wkqb\Tests\Support\FakeKubernetes;
use Wkqb\Tests\Support\FakeWebkicks;
use Wkqb\Tests\Support\TestDatabase;
use Wkqb\Tests\Support\WebTestCase;

/**
 * The supervision by `bin/console cron:supervise-bots` (Wkqb\Bot\BotController::supervise()): starts bots that should run,
 * restarts them after crashes (at most 3 within 24 hours) and evictions, migrates Deployments.
 */
final class BotSupervisionTest extends WebTestCase
{
    private const POD = 'wkqb-' . TestDatabase::BOT_ID;
    private const CRASHED = ['phase' => 'Failed', 'containerStatuses' => [['state' => ['terminated' => ['exitCode' => 1, 'reason' => 'Error']]]]];

    protected function setUp(): void
    {
        parent::setUp();
        $this->setBot(running: false, autostart: false);
        TestDatabase::run('DELETE FROM `system_logs`');
    }

    public function testStartsBotThatShouldRun(): void
    {
        $this->setBot(running: true, autostart: false);

        $this->runCron();

        $this->assertSame([self::POD], FakeKubernetes::names('Pod'));
        $this->assertSame(['INFO Überwachung: Bot gestartet.'], $this->log());
    }

    public function testStartsAutostartBot(): void
    {
        $this->setBot(running: false, autostart: true);

        $this->runCron();

        $this->assertSame([self::POD], FakeKubernetes::names('Pod'));
        $this->assertSame([1, 1], $this->flags());
    }

    public function testLeavesStoppedBotAlone(): void
    {
        $this->runCron();

        $this->assertSame([], FakeKubernetes::objects());
        $this->assertSame([], $this->log());
    }

    public function testLeavesRunningBotAlone(): void
    {
        $this->setBot(running: true, autostart: false);
        FakeKubernetes::putBotPod(TestDatabase::BOT_ID);
        $before = FakeKubernetes::object('Pod', self::POD);

        $this->runCron();

        $this->assertSame($before, FakeKubernetes::object('Pod', self::POD));
        $this->assertSame([], $this->log());
    }

    public function testRestartsAfterCrash(): void
    {
        $this->setBot(running: true, autostart: false);
        FakeKubernetes::putBotPod(TestDatabase::BOT_ID, self::CRASHED);

        $this->runCron();

        $this->assertSame('Running', FakeKubernetes::object('Pod', self::POD)['status']['phase'] ?? null);
        $this->assertSame([
            'WARN Absturz: Bot abgestürzt (Exit-Code 1, Error).',
            'INFO Überwachung: Bot nach Absturz neu gestartet.',
        ], $this->log());
    }

    public function testStopsAfterThirdCrashWithin24Hours(): void
    {
        $this->setBot(running: true, autostart: true);
        $this->addCrashLog('NOW() - INTERVAL 20 HOUR');
        $this->addCrashLog('NOW() - INTERVAL 1 HOUR');
        FakeKubernetes::putBotPod(TestDatabase::BOT_ID, self::CRASHED);

        $this->runCron();

        $this->assertSame([], FakeKubernetes::names('Pod'));
        $this->assertSame([0, 0], $this->flags());
        $log = $this->log();
        $this->assertSame('WARN Absturz: Bot abgestürzt (Exit-Code 1, Error).', $log[2]);
        $this->assertStringStartsWith('ERROR Überwachung: Der Bot ist innerhalb von 24 Stunden 3-mal abgestürzt', $log[3]);

        // and stays off
        $this->runCron();
        $this->assertSame([], FakeKubernetes::names('Pod'));
    }

    public function testOlderCrashesDontCount(): void
    {
        $this->setBot(running: true, autostart: false);
        $this->addCrashLog('NOW() - INTERVAL 2 DAY');
        $this->addCrashLog('NOW() - INTERVAL 25 HOUR');
        FakeKubernetes::putBotPod(TestDatabase::BOT_ID, self::CRASHED);

        $this->runCron();

        $this->assertSame([self::POD], FakeKubernetes::names('Pod'));
        $this->assertSame([1, 0], $this->flags());
    }

    public function testRestartsAfterEvictionWithoutCountingACrash(): void
    {
        $this->setBot(running: true, autostart: false);
        FakeKubernetes::putBotPod(TestDatabase::BOT_ID, ['phase' => 'Failed', 'reason' => 'Evicted']);

        $this->runCron();

        $this->assertSame('Running', FakeKubernetes::object('Pod', self::POD)['status']['phase'] ?? null);
        $this->assertSame([
            'INFO Überwachung: Bot wurde vom Cluster beendet (Evicted).',
            'INFO Überwachung: Bot gestartet.',
        ], $this->log());
    }

    public function testBotThatEndedItselfStaysOff(): void
    {
        $this->setBot(running: true, autostart: false);
        FakeKubernetes::putBotPod(TestDatabase::BOT_ID, ['phase' => 'Succeeded']);

        $this->runCron();

        $this->assertSame([], FakeKubernetes::names('Pod'));
        $this->assertSame([0, 0], $this->flags());
        $this->assertSame(['INFO Überwachung: Bot hat sich beendet.'], $this->log());
    }

    public function testPodThatDoesntStartCountsAsCrash(): void
    {
        $this->setBot(running: true, autostart: false);
        FakeKubernetes::putBotPod(
            TestDatabase::BOT_ID,
            ['phase' => 'Pending', 'containerStatuses' => [['state' => ['waiting' => ['reason' => 'ImagePullBackOff']]]]],
            ['creationTimestamp' => gmdate('Y-m-d\TH:i:s\Z', time() - 20 * 60)],
        );

        $this->runCron();

        $this->assertSame('WARN Absturz: Bot konnte nicht starten (ImagePullBackOff).', $this->log()[0]);
        $this->assertSame('Running', FakeKubernetes::object('Pod', self::POD)['status']['phase'] ?? null);
    }

    public function testRecentlyCreatedPendingPodIsLeftAlone(): void
    {
        $this->setBot(running: true, autostart: false);
        FakeKubernetes::putBotPod(TestDatabase::BOT_ID, ['phase' => 'Pending']);

        $this->runCron();

        $this->assertSame('Pending', FakeKubernetes::object('Pod', self::POD)['status']['phase'] ?? null);
        $this->assertSame([], $this->log());
    }

    public function testStoppingPodIsLeftAlone(): void
    {
        $this->setBot(running: true, autostart: false);
        FakeKubernetes::putBotPod(TestDatabase::BOT_ID, [], ['deletionTimestamp' => gmdate('Y-m-d\TH:i:s\Z')]);

        $this->runCron();

        $this->assertSame([self::POD], FakeKubernetes::names('Pod'));
        $this->assertSame([], $this->log());
    }

    public function testMigratesDeploymentToPod(): void
    {
        FakeKubernetes::putBotDeployment(TestDatabase::BOT_ID);

        // first run: the Deployment goes, its pod is still stopping
        $this->runCron();
        $this->assertSame([], FakeKubernetes::names('Deployment'));
        $this->assertSame([1, 0], $this->flags());

        // the old pod is gone: second run starts the bot as a Pod
        FakeKubernetes::remove('Pod', 'wkqb-' . TestDatabase::BOT_ID . '-7d9f8b6c5-x2x4q');
        $this->runCron();
        $this->assertSame([self::POD], FakeKubernetes::names('Pod'));
        $this->assertSame('Never', FakeKubernetes::object('Pod', self::POD)['spec']['restartPolicy'] ?? null);
    }

    public function testRemovesPodsOfUnknownBots(): void
    {
        FakeKubernetes::putBotPod('0000000000');
        FakeKubernetes::put(['kind' => 'Secret', 'metadata' => ['name' => 'wkqb-0000000000', 'namespace' => 'wkqb']]);

        $this->runCron();

        $this->assertSame([], FakeKubernetes::objects());
    }

    public function testWrongChatPasswordStopsAutostartAfterThreeRuns(): void
    {
        $this->setBot(running: true, autostart: true);
        $this->setBotPassword('falsch');
        try {
            $this->runCron();
            $this->runCron();

            $this->assertSame([], FakeKubernetes::objects());
            $this->assertSame([1, 1], $this->flags());
            $this->assertSame(['WARN Chat-Login: Chat-Login fehlgeschlagen.', 'WARN Chat-Login: Chat-Login fehlgeschlagen.'], $this->log());

            $this->runCron();

            $this->assertSame([0, 0], $this->flags());
            $this->assertSame('ERROR Überwachung: Chat-Login 3-mal fehlgeschlagen, der Bot wird nicht mehr automatisch gestartet. Bitte prüfe die Zugangsdaten.', $this->log()[3] ?? null);
        } finally {
            $this->setBotPassword(FakeWebkicks::PASSWORD);
        }
    }

    public function testOlderLoginFailuresDontCount(): void
    {
        $this->setBot(running: true, autostart: true);
        foreach ([1, 2] as $i) {
            TestDatabase::run(
                "INSERT INTO `system_logs` (`timestamp`, `bot`, `level`, `logger`, `message`) VALUES (NOW() - INTERVAL 31 MINUTE, ?, 'WARN', 'Chat-Login', 'Chat-Login fehlgeschlagen.')",
                [TestDatabase::BOT_ID],
            );
        }
        $this->setBotPassword('falsch');
        try {
            $this->runCron();

            $this->assertSame([1, 1], $this->flags());
        } finally {
            $this->setBotPassword(FakeWebkicks::PASSWORD);
        }
    }

    /** After a crash without logout (e.g. the chat server's nightly restart) the account can still be logged in. */
    public function testStartsBotWhoseChatAccountIsStillLoggedIn(): void
    {
        $this->setBot(running: true, autostart: true);
        TestDatabase::run('UPDATE `bots` SET `b_cid` = ? WHERE `b_id` = ?', ['eingeloggtchat', TestDatabase::BOT_ID]);
        try {
            $this->runCron();

            $this->assertSame([self::POD], FakeKubernetes::names('Pod'));
            $this->assertSame([1, 1], $this->flags());
            $this->assertSame(['INFO Überwachung: Bot gestartet.'], $this->log());
        } finally {
            TestDatabase::run('UPDATE `bots` SET `b_cid` = ? WHERE `b_id` = ?', [TestDatabase::BOT_CHAT, TestDatabase::BOT_ID]);
        }
    }

    public function testUnknownWebkicksAnswerKeepsTheBotScheduled(): void
    {
        $this->setBot(running: true, autostart: true);
        TestDatabase::run('UPDATE `bots` SET `b_cid` = ? WHERE `b_id` = ?', ['wartungchat', TestDatabase::BOT_ID]);
        try {
            $this->runCron();

            $this->assertSame([], FakeKubernetes::objects());
            $this->assertSame([1, 1], $this->flags());
            $this->assertSame(['ERROR Überwachung: Webkicks ist nicht erreichbar, neuer Versuch beim nächsten Lauf.'], $this->log());
            $this->assertStringContainsString('Webkicks: unknown user status', $this->server->newErrors());
        } finally {
            TestDatabase::run('UPDATE `bots` SET `b_cid` = ? WHERE `b_id` = ?', [TestDatabase::BOT_CHAT, TestDatabase::BOT_ID]);
        }
    }

    public function testWebkicksOutageKeepsTheBotScheduled(): void
    {
        $this->setBot(running: true, autostart: true);
        TestDatabase::run('UPDATE `bots` SET `b_cid` = ? WHERE `b_id` = ?', ['kaputtchat', TestDatabase::BOT_ID]);
        try {
            $this->runCron();

            $this->assertSame([], FakeKubernetes::objects());
            $this->assertSame([1, 1], $this->flags());
            $this->assertSame(['ERROR Überwachung: Webkicks ist nicht erreichbar, neuer Versuch beim nächsten Lauf.'], $this->log());
            $this->assertStringContainsString('Webkicks:', $this->server->newErrors());
        } finally {
            TestDatabase::run('UPDATE `bots` SET `b_cid` = ? WHERE `b_id` = ?', [TestDatabase::BOT_CHAT, TestDatabase::BOT_ID]);
        }
    }

    public function testOldLogEntriesAreRemoved(): void
    {
        TestDatabase::run("INSERT INTO `system_logs` (`timestamp`, `bot`, `level`, `logger`, `message`) VALUES (NOW() - INTERVAL 31 DAY, ?, 'INFO', 'Bot', 'alt')", [TestDatabase::BOT_ID]);
        TestDatabase::run("INSERT INTO `system_logs` (`timestamp`, `bot`, `level`, `logger`, `message`) VALUES (NOW() - INTERVAL 2 DAY, ?, 'INFO', 'Bot', 'neu')", [TestDatabase::BOT_ID]);

        $this->assertStringContainsString('1 alte Log-Einträge gelöscht', $this->runConsole('cron:supervise-bots', '-v'));

        $this->assertSame(['INFO Bot: neu'], $this->log());
    }

    /** The scheduler (Coolify) runs it in the container; there is no HTTP endpoint any more. */
    private function runCron(): void
    {
        $this->runConsole('cron:supervise-bots');
    }

    private function setBotPassword(string $password): void
    {
        $encrypted = TestDatabase::encrypt($password);
        TestDatabase::run('UPDATE `bots` SET `b_sodium_pw` = ?, `b_sodium_nonce` = ? WHERE `b_id` = ?', [$encrypted['password'], $encrypted['nonce'], TestDatabase::BOT_ID]);
    }

    private function setBot(bool $running, bool $autostart): void
    {
        TestDatabase::run('UPDATE `bots` SET `b_running` = ?, `b_autostart` = ? WHERE `b_id` = ?', [(int) $running, (int) $autostart, TestDatabase::BOT_ID]);
    }

    /** @return array{int, int} b_running, b_autostart */
    private function flags(): array
    {
        $row = TestDatabase::row('SELECT `b_running`, `b_autostart` FROM `bots` WHERE `b_id` = ?', [TestDatabase::BOT_ID]);
        return [(int) ($row['b_running'] ?? -1), (int) ($row['b_autostart'] ?? -1)];
    }

    private function addCrashLog(string $timestampSql): void
    {
        TestDatabase::run(
            "INSERT INTO `system_logs` (`timestamp`, `bot`, `level`, `logger`, `message`) VALUES ({$timestampSql}, ?, 'WARN', 'Absturz', 'Bot abgestürzt (Exit-Code 1, Error).')",
            [TestDatabase::BOT_ID],
        );
    }

    /** @return list<string> the bot's log, oldest first, as "LEVEL logger: message" */
    private function log(): array
    {
        $statement = TestDatabase::pdo()->prepare('SELECT `level`, `logger`, `message` FROM `system_logs` WHERE `bot` = ? ORDER BY `id`');
        $statement->execute([TestDatabase::BOT_ID]);
        return array_values(array_map(
            static fn (array $row): string => "{$row['level']} {$row['logger']}: {$row['message']}",
            $statement->fetchAll(),
        ));
    }
}
