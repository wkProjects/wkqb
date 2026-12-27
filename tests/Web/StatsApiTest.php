<?php

declare(strict_types=1);

namespace Wkqb\Tests\Web;

use Wkqb\Bot\MessageCounts;
use Wkqb\Tests\Support\TestDatabase;
use Wkqb\Tests\Support\WebServer;
use Wkqb\Tests\Support\WebTestCase;

/** /api/stats.php, the message counts the bots report; the contract is described at ApiController::stats(). */
final class StatsApiTest extends WebTestCase
{
    private const URL = 'api/stats.php?b_id=' . TestDatabase::BOT_ID;

    protected function tearDown(): void
    {
        TestDatabase::run('DELETE FROM `message_counts`');
        parent::tearDown();
    }

    /** @return array<string, int> */
    private static function totals(): array
    {
        $totals = [];
        $rows = TestDatabase::pdo()->query('SELECT `kind`, `total` FROM `message_counts` ORDER BY `kind`');
        foreach ($rows === false ? [] : $rows->fetchAll() as $row) {
            $totals[(string) $row['kind']] = (int) $row['total'];
        }
        return $totals;
    }

    public function testReportsAddUp(): void
    {
        $response = $this->browser->postJson(self::URL, ['messages' => ['custom_command' => 3, 'other' => 120, 'login' => 0]]);

        $this->assertOk($response);
        $this->assertSame('application/json; charset=utf-8', $response->header('Content-Type'));
        $this->assertSame(['ok' => true], json_decode($response->body, true, flags: JSON_THROW_ON_ERROR));
        $this->assertSame(['custom_command' => 3, 'other' => 120], self::totals());

        $this->assertOk($this->browser->postJson(self::URL, ['messages' => ['other' => 5, 'own' => 2]]));
        $this->assertSame(['custom_command' => 3, 'other' => 125, 'own' => 2], self::totals());
    }

    public function testEveryKindIsAccepted(): void
    {
        $this->assertOk($this->browser->postJson(self::URL, ['messages' => array_fill_keys(MessageCounts::KINDS, 1)]));

        $this->assertSame(count(MessageCounts::KINDS), count(self::totals()));
        $this->assertSame(count(MessageCounts::KINDS), array_sum(self::totals()));
    }

    public function testTheTotalsShowOnTheMetricsPage(): void
    {
        $this->browser->postJson(self::URL, ['messages' => ['hangman' => 4]]);
        $this->browser->postJson(self::URL, ['messages' => ['hangman' => 6]]);

        $metrics = $this->browser->get('metrics', ['Authorization' => 'Bearer ' . WebServer::METRICS_TOKEN]);

        $this->assertStringContainsString("wkqb_messages_total{kind=\"hangman\"} 10\n", $metrics->body);
    }

    public function testKindsOfANewerBotAreLeftOut(): void
    {
        $response = $this->browser->postJson(self::URL, ['messages' => ['ki' => 2, 'brand_new' => 9]]);

        $this->assertOk($response);
        $this->assertSame(['ki' => 2], self::totals());
    }

    public function testNothingToAdd(): void
    {
        $this->assertOk($this->browser->postJson(self::URL, ['messages' => new \stdClass()]));
        $this->assertOk($this->browser->postJson(self::URL, ['messages' => ['other' => 0]]));

        $this->assertSame([], self::totals());
    }

    public function testInvalidRequests(): void
    {
        $invalid = [
            'no object' => [1, 2],
            'no messages' => ['other' => 1],
            'a second key' => ['messages' => ['other' => 1], 'reset' => true],
            'a list' => ['messages' => [1, 2]],
            'no number' => ['messages' => ['other' => '5']],
            'a fraction' => ['messages' => ['other' => 1.5]],
            'negative' => ['messages' => ['other' => -1]],
            'too many' => ['messages' => ['other' => MessageCounts::MAX_COUNT + 1]],
            'no kind' => ['messages' => ['Other kind' => 1]],
            'label injection' => ['messages' => ["other\"} 1\nwkqb_bots{state=\"running" => 1]],
            'a valid kind beside an invalid one' => ['messages' => ['ki' => 1, 'other' => -1]],
        ];
        foreach ($invalid as $what => $request) {
            $response = $this->browser->postJson(self::URL, $request);

            $this->assertClean($response);
            $this->assertSame(400, $response->status, $what);
        }
        $response = $this->browser->postRaw(self::URL, '{"messages": {"other": 1}', ['Content-Type' => 'application/json']);
        $this->assertSame(400, $response->status, 'broken JSON');

        $this->assertSame([], self::totals());
    }

    public function testTheLargestCount(): void
    {
        $this->assertOk($this->browser->postJson(self::URL, ['messages' => ['other' => MessageCounts::MAX_COUNT]]));

        $this->assertSame(['other' => MessageCounts::MAX_COUNT], self::totals());
    }

    public function testUnknownAndInvalidBot(): void
    {
        $unknown = $this->browser->postJson('api/stats.php?b_id=0000000000', ['messages' => ['other' => 1]]);
        $this->assertClean($unknown);
        $this->assertSame(404, $unknown->status);

        $this->assertSame(400, $this->browser->postJson('api/stats.php?b_id=../etc', ['messages' => ['other' => 1]])->status);
        $this->assertSame(400, $this->browser->postJson('api/stats.php', ['messages' => ['other' => 1]])->status);

        $this->assertSame([], self::totals());
    }

    public function testOnlyPost(): void
    {
        $this->assertSame(405, $this->browser->get(self::URL)->status);
    }
}
