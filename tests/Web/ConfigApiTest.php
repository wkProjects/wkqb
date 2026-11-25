<?php

declare(strict_types=1);

namespace Wkqb\Tests\Web;

use Wkqb\Tests\Support\TestDatabase;
use Wkqb\Tests\Support\WebTestCase;

/** The config download of the bots; the export itself is covered by tests/Unit/Bot. */
final class ConfigApiTest extends WebTestCase
{
    public function testConfigOfKnownBot(): void
    {
        $response = $this->browser->get('api/config.php?b_id=' . TestDatabase::BOT_ID);

        $this->assertOk($response);
        $this->assertSame('application/json; charset=utf-8', $response->header('Content-Type'));
        $config = json_decode($response->body, true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame(['Erster Spruch', 'Zweiter Spruch'], $config['quote']['quotes']);
        $this->assertSame('Hauptstädte', $config['quiz']['quizzes'][0]['name']);
    }

    public function testUnknownBot(): void
    {
        $response = $this->browser->get('api/config.php?b_id=0000000000');

        $this->assertClean($response);
        $this->assertSame(404, $response->status);
    }

    public function testInvalidBotId(): void
    {
        $response = $this->browser->get('api/config.php?b_id=../etc');

        $this->assertClean($response);
        $this->assertSame(400, $response->status);
    }

    public function testWarningsGoToTheBotLog(): void
    {
        TestDatabase::run('UPDATE `bots` SET `b_interval` = ? WHERE `b_id` = ?', ['*5', TestDatabase::BOT_ID]);
        try {
            $this->assertOk($this->browser->get('api/config.php?b_id=' . TestDatabase::BOT_ID));

            $log = TestDatabase::row('SELECT `level`, `logger`, `message` FROM `system_logs` WHERE `bot` = ? ORDER BY `id` DESC LIMIT 1', [TestDatabase::BOT_ID]);
            $this->assertSame('WARN', $log['level'] ?? null);
            $this->assertSame('Konfiguration', $log['logger'] ?? null);
            $this->assertStringContainsString('Sprüche deaktiviert', (string) ($log['message'] ?? ''));
        } finally {
            TestDatabase::run('UPDATE `bots` SET `b_interval` = ? WHERE `b_id` = ?', ['0,10,20,30,40,50', TestDatabase::BOT_ID]);
        }
    }
}
