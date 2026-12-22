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

    public function testIgnoreListIsManagedByTheBot(): void
    {
        $url = 'api/ignored.php?b_id=' . TestDatabase::BOT_ID;
        $before = TestDatabase::row('SELECT `b_ignored` FROM `bots` WHERE `b_id` = ?', [TestDatabase::BOT_ID])['b_ignored'] ?? null;
        try {
            TestDatabase::run('UPDATE `bots` SET `b_ignored` = ? WHERE `b_id` = ?', ["Spam\nAlt", TestDatabase::BOT_ID]);

            $response = $this->browser->post($url, ['add' => 'Neu']);
            $this->assertOk($response);
            $this->assertSame(['ignored' => ['Spam', 'Alt', 'Neu']], json_decode($response->body, true, flags: JSON_THROW_ON_ERROR));

            // case-insensitive: adding again changes nothing but the spelling
            $this->assertSame(['ignored' => ['Spam', 'Alt', 'neu']], json_decode($this->browser->post($url, ['add' => 'neu'])->body, true));
            $this->assertSame(['ignored' => ['Alt', 'neu']], json_decode($this->browser->post($url, ['remove' => 'SPAM'])->body, true));
            $this->assertSame(['ignored' => ['Alt', 'neu']], json_decode($this->browser->post($url, ['remove' => 'gibtsnicht'])->body, true));

            $stored = TestDatabase::row('SELECT `b_ignored` FROM `bots` WHERE `b_id` = ?', [TestDatabase::BOT_ID])['b_ignored'] ?? null;
            $this->assertSame("Alt\nneu", $stored);
            $config = json_decode($this->browser->get('api/config.php?b_id=' . TestDatabase::BOT_ID)->body, true, flags: JSON_THROW_ON_ERROR);
            $this->assertSame(['Alt', 'neu'], $config['users']['ignored']);
        } finally {
            TestDatabase::run('UPDATE `bots` SET `b_ignored` = ? WHERE `b_id` = ?', [$before, TestDatabase::BOT_ID]);
        }
    }

    public function testInvalidIgnoreRequests(): void
    {
        $url = 'api/ignored.php?b_id=' . TestDatabase::BOT_ID;
        foreach ([[], ['add' => ' '], ['add' => 'a', 'remove' => 'b'], ['add' => 'a b'], ['add' => 'a:b'], ['add' => str_repeat('x', 51)]] as $data) {
            $response = $this->browser->post($url, $data);
            $this->assertClean($response);
            $this->assertSame(400, $response->status, json_encode($data) ?: '');
        }
        $this->assertSame(400, $this->browser->post('api/ignored.php?b_id=../etc', ['add' => 'x'])->status);
        $this->assertSame(404, $this->browser->post('api/ignored.php?b_id=0000000000', ['add' => 'x'])->status);
        $this->assertSame(405, $this->browser->get($url)->status);
    }
}
