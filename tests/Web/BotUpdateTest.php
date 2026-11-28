<?php

declare(strict_types=1);

namespace Wkqb\Tests\Web;

use Wkqb\Tests\Support\FakeKubernetes;
use Wkqb\Tests\Support\FakeRegistry;
use Wkqb\Tests\Support\TestDatabase;
use Wkqb\Tests\Support\WebTestCase;

/**
 * Restarts of bots with an outdated image (Wkqb\Bot\BotController::updateImages()), here by `bin/console bots:update`;
 * cron:supervise-bots does the same after the nightly maintenance (SuperviseBotsCommand::isUpdateTime()).
 */
final class BotUpdateTest extends WebTestCase
{
    private const POD = 'wkqb-' . TestDatabase::BOT_ID;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setBot(running: true, autostart: false);
        TestDatabase::run('DELETE FROM `system_logs`');
        FakeRegistry::setDigest('main', FakeRegistry::digest('neu'));
    }

    public function testRestartsBotWithAnOutdatedImage(): void
    {
        FakeKubernetes::putRunningBotPod(TestDatabase::BOT_ID, 'main', FakeRegistry::digest('alt'));

        $output = $this->runConsole('bots:update');

        $this->assertStringContainsString(TestDatabase::BOT_ID . ': altes Image (main), wird neu gestartet', $output);
        $this->assertSame([], FakeKubernetes::names('Pod'));
        $this->assertSame(['INFO Überwachung: Bot wird für ein Update neu gestartet.'], $this->log());
        $this->assertSame('1', (string) TestDatabase::value('SELECT `b_running` FROM `bots` WHERE `b_id` = ?', [TestDatabase::BOT_ID]));

        // the next supervision run starts it again (with the current image, imagePullPolicy Always)
        $this->runConsole('cron:supervise-bots');
        $this->assertSame([self::POD], FakeKubernetes::names('Pod'));
    }

    public function testLeavesBotWithTheCurrentImageAlone(): void
    {
        FakeKubernetes::putRunningBotPod(TestDatabase::BOT_ID, 'main', FakeRegistry::digest('neu'));

        $this->assertStringContainsString('Alle laufenden Bots haben das aktuelle Image.', $this->runConsole('bots:update'));
        $this->assertSame([self::POD], FakeKubernetes::names('Pod'));
        $this->assertSame([], $this->log());
    }

    public function testComparesWithTheBotsOwnTag(): void
    {
        FakeRegistry::setDigest('next', FakeRegistry::digest('next'));
        FakeKubernetes::putRunningBotPod(TestDatabase::BOT_ID, 'next', FakeRegistry::digest('next'));

        $this->runConsole('bots:update');

        $this->assertSame([self::POD], FakeKubernetes::names('Pod'));
    }

    public function testDryRunOnlyLists(): void
    {
        FakeKubernetes::putRunningBotPod(TestDatabase::BOT_ID, 'main', FakeRegistry::digest('alt'));

        $output = $this->runConsole('bots:update', '--dry-run');

        $this->assertStringContainsString(TestDatabase::BOT_ID . ': altes Image (main)', $output);
        $this->assertStringNotContainsString('wird neu gestartet', $output);
        $this->assertSame([self::POD], FakeKubernetes::names('Pod'));
        $this->assertSame([], $this->log());
    }

    public function testLimit(): void
    {
        FakeKubernetes::putRunningBotPod(TestDatabase::BOT_ID, 'main', FakeRegistry::digest('alt'));

        $this->assertStringContainsString('1 weitere Bots mit altem Image', $this->runConsole('bots:update', '--limit=0'));
        $this->assertSame([self::POD], FakeKubernetes::names('Pod'));
    }

    public function testRegistryOutageRestartsNothing(): void
    {
        FakeKubernetes::putRunningBotPod(TestDatabase::BOT_ID, 'main', FakeRegistry::digest('alt'));
        FakeRegistry::setDown(true);

        $this->assertStringContainsString('Image main: Registry nicht erreichbar, keine Updates', $this->runConsole('bots:update'));
        $this->assertSame([self::POD], FakeKubernetes::names('Pod'));
    }

    public function testUnknownTagRestartsNothing(): void
    {
        FakeKubernetes::putRunningBotPod(TestDatabase::BOT_ID, 'weg', FakeRegistry::digest('alt'));

        $this->assertStringContainsString('Image weg: Registry nicht erreichbar', $this->runConsole('bots:update'));
        $this->assertSame([self::POD], FakeKubernetes::names('Pod'));
    }

    /** Its pod would not come back: supervise() only starts bots that should run. */
    public function testLeavesBotThatShouldNotRunAlone(): void
    {
        $this->setBot(running: false, autostart: false);
        FakeKubernetes::putRunningBotPod(TestDatabase::BOT_ID, 'main', FakeRegistry::digest('alt'));

        $this->runConsole('bots:update');

        $this->assertSame([self::POD], FakeKubernetes::names('Pod'));
    }

    public function testLeavesStartingPodAlone(): void
    {
        FakeKubernetes::putBotPod(TestDatabase::BOT_ID, ['phase' => 'Pending']);

        $this->assertStringContainsString('Alle laufenden Bots haben das aktuelle Image.', $this->runConsole('bots:update'));
        $this->assertSame([self::POD], FakeKubernetes::names('Pod'));
    }

    private function setBot(bool $running, bool $autostart): void
    {
        TestDatabase::run('UPDATE `bots` SET `b_running` = ?, `b_autostart` = ? WHERE `b_id` = ?', [(int) $running, (int) $autostart, TestDatabase::BOT_ID]);
    }

    /** @return list<string> the bot's log, oldest first, as "LEVEL logger: message" */
    private function log(): array
    {
        $statement = TestDatabase::pdo()->prepare('SELECT `level`, `logger`, `message` FROM `system_logs` WHERE `bot` = ? ORDER BY `id`');
        $statement->execute([TestDatabase::BOT_ID]);
        return array_values(array_map(
            static fn (array $row): string => "{$row['level']} {$row['logger']}: {$row['message']}",
            $statement->fetchAll(\PDO::FETCH_ASSOC),
        ));
    }
}
