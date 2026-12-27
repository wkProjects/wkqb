<?php

declare(strict_types=1);

namespace Wkqb\Tests\Web;

use WkProjects\WebCore\Database;
use Wkqb\Bot\MessageCounts;
use Wkqb\Tests\Support\FakeKubernetes;
use Wkqb\Tests\Support\TestDatabase;
use Wkqb\Tests\Support\TestEnv;
use Wkqb\Tests\Support\WebServer;
use Wkqb\Tests\Support\WebTestCase;

/** /api/stats.php, the message counts and the sign of life the bots report; the contract is described at ApiController::stats(). */
final class StatsApiTest extends WebTestCase
{
    private const URL = 'api/stats.php?b_id=' . TestDatabase::BOT_ID;

    protected function tearDown(): void
    {
        TestDatabase::run('DELETE FROM `message_counts`');
        TestDatabase::run('DELETE FROM `message_counts_daily`');
        TestDatabase::run('UPDATE `bots` SET `b_received` = NULL');
        parent::tearDown();
    }

    /** @return array<string, array<string, int>> the counts by day and kind */
    private static function daily(): array
    {
        $daily = [];
        $rows = TestDatabase::pdo()->query('SELECT `day`, `kind`, `count` FROM `message_counts_daily` ORDER BY `day`, `kind`');
        foreach ($rows === false ? [] : $rows->fetchAll() as $row) {
            $daily[(string) $row['day']][(string) $row['kind']] = (int) $row['count'];
        }
        return $daily;
    }

    /** The day a report of right now belongs to (a test that runs at midnight in Berlin may see two). */
    private static function today(): string
    {
        return new \DateTimeImmutable('now', new \DateTimeZone('Europe/Berlin'))->format('Y-m-d');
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

    /** How many seconds ago the bot last received something, as stored; null if it never reported that. */
    private static function receivedSecondsAgo(): ?int
    {
        $ago = TestDatabase::value('SELECT TIMESTAMPDIFF(SECOND, `b_received`, NOW()) FROM `bots` WHERE `b_id` = ?', [TestDatabase::BOT_ID]);
        return $ago === null ? null : (int) $ago;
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

    public function testReportsAreAlsoKeptForTheirDay(): void
    {
        $before = self::today();
        $this->assertOk($this->browser->postJson(self::URL, ['messages' => ['custom_command' => 3, 'other' => 120, 'login' => 0, 'brand_new' => 9]]));
        $this->assertOk($this->browser->postJson(self::URL, ['messages' => ['other' => 5, 'own' => 2]]));
        $days = array_unique([$before, self::today()]);

        $daily = self::daily();
        $this->assertContains(array_keys($daily), [[$days[0]], $days]);
        $sum = [];
        foreach ($daily as $counts) {
            foreach ($counts as $kind => $count) {
                $sum[$kind] = ($sum[$kind] ?? 0) + $count;
            }
        }
        ksort($sum);
        // the days add up to the totals
        $this->assertSame(['custom_command' => 3, 'other' => 125, 'own' => 2], $sum);
        $this->assertSame(self::totals(), $sum);
    }

    public function testEarlierDaysStayAsTheyWere(): void
    {
        TestDatabase::run("INSERT INTO `message_counts` (`kind`, `total`) VALUES ('other', 40), ('ki', 1)");
        TestDatabase::run("INSERT INTO `message_counts_daily` (`day`, `kind`, `count`) VALUES ('2020-02-29', 'other', 40), ('2020-02-29', 'ki', 1)");

        $this->assertOk($this->browser->postJson(self::URL, ['messages' => ['other' => 2]]));

        $daily = self::daily();
        $this->assertSame(['ki' => 1, 'other' => 40], $daily['2020-02-29']);
        unset($daily['2020-02-29']);
        $this->assertSame([['other' => 2]], array_values($daily));
        $this->assertSame(['ki' => 1, 'other' => 42], self::totals());
    }

    /** The day is the one in Berlin when the report arrived, in winter and in summer. */
    public function testADayEndsAtMidnightInBerlin(): void
    {
        $counts = new MessageCounts(new Database(['sslCaFile' => null] + TestEnv::database()));
        $utc = new \DateTimeZone('UTC');

        $counts->add(['quote' => 1], new \DateTimeImmutable('2026-12-31 22:59:59', $utc));
        $counts->add(['quote' => 10, 'own' => 5], new \DateTimeImmutable('2026-12-31 23:00:00', $utc));
        $counts->add(['quote' => 100], new \DateTimeImmutable('2027-01-01 22:59:59', $utc));
        $counts->add(['quote' => 1000], new \DateTimeImmutable('2027-06-30 21:59:59', $utc));
        $counts->add(['quote' => 10000], new \DateTimeImmutable('2027-06-30 22:00:00', $utc));
        $counts->add(['quote' => 100000, 'gone' => 7, 'ki' => 0], new \DateTimeImmutable('2027-07-01 12:00:00', new \DateTimeZone('America/New_York')));

        $this->assertSame([
            '2026-12-31' => ['quote' => 1],
            '2027-01-01' => ['own' => 5, 'quote' => 110],
            '2027-06-30' => ['quote' => 1000],
            '2027-07-01' => ['quote' => 110000],
        ], self::daily());
        $this->assertSame(['own' => 5, 'quote' => 111111], self::totals());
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
        $this->assertSame([], self::daily());
    }

    public function testTheSignOfLifeIsKeptForTheBot(): void
    {
        $this->assertNull(self::receivedSecondsAgo());

        // a quiet chat: nothing counted, but the keep-alives arrive
        $this->assertOk($this->browser->postJson(self::URL, ['messages' => new \stdClass(), 'received_seconds_ago' => 0]));
        $this->assertEqualsWithDelta(0, self::receivedSecondsAgo(), 5);
        $this->assertSame([], self::totals());

        // the chat is gone: the time stands still, the reports go on
        $this->assertOk($this->browser->postJson(self::URL, ['messages' => ['own' => 1], 'received_seconds_ago' => 1000]));
        $this->assertEqualsWithDelta(1000, self::receivedSecondsAgo(), 5);
        $this->assertSame(['own' => 1], self::totals());

        $this->assertOk($this->browser->postJson(self::URL, ['messages' => new \stdClass(), 'received_seconds_ago' => 2_592_000]));
        $this->assertEqualsWithDelta(2_592_000, self::receivedSecondsAgo(), 5);
    }

    /** A bot that has read nothing since its start, or an older bot: what was reported before stays. */
    public function testAReportWithoutTheSignOfLifeLeavesItAlone(): void
    {
        $this->assertOk($this->browser->postJson(self::URL, ['messages' => ['other' => 1]]));
        $this->assertNull(self::receivedSecondsAgo());

        $this->assertOk($this->browser->postJson(self::URL, ['messages' => ['other' => 1], 'received_seconds_ago' => 100]));
        $this->assertOk($this->browser->postJson(self::URL, ['messages' => ['other' => 1]]));
        $this->assertOk($this->browser->postJson(self::URL, ['messages' => ['other' => 1], 'received_seconds_ago' => null]));

        $this->assertEqualsWithDelta(100, self::receivedSecondsAgo(), 5);
        $this->assertSame(['other' => 4], self::totals());
    }

    public function testTheBotsThatReceiveShowOnTheMetricsPage(): void
    {
        FakeKubernetes::putBotPod(TestDatabase::BOT_ID);
        $metrics = fn (): string => $this->browser->get('metrics', ['Authorization' => 'Bearer ' . WebServer::METRICS_TOKEN])->body;
        $this->assertStringContainsString("wkqb_bots_receiving 0\n", $metrics());

        $this->browser->postJson(self::URL, ['messages' => new \stdClass(), 'received_seconds_ago' => 61]);
        $this->assertStringContainsString("wkqb_bots_receiving 1\n", $metrics());

        $this->browser->postJson(self::URL, ['messages' => new \stdClass(), 'received_seconds_ago' => 600]);
        $this->assertStringContainsString("wkqb_bots{state=\"running\"} 1\n", $metrics());
        $this->assertStringContainsString("wkqb_bots_receiving 0\n", $metrics());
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
            'only the sign of life' => ['received_seconds_ago' => 5],
            'a third key' => ['messages' => ['other' => 1], 'received_seconds_ago' => 5, 'reset' => true],
            'seconds as text' => ['messages' => ['other' => 1], 'received_seconds_ago' => '5'],
            'a fraction of a second' => ['messages' => ['other' => 1], 'received_seconds_ago' => 1.5],
            'in the future' => ['messages' => ['other' => 1], 'received_seconds_ago' => -1],
            'too long ago' => ['messages' => ['other' => 1], 'received_seconds_ago' => 2_592_001],
        ];
        foreach ($invalid as $what => $request) {
            $response = $this->browser->postJson(self::URL, $request);

            $this->assertClean($response);
            $this->assertSame(400, $response->status, $what);
        }
        $response = $this->browser->postRaw(self::URL, '{"messages": {"other": 1}', ['Content-Type' => 'application/json']);
        $this->assertSame(400, $response->status, 'broken JSON');

        $this->assertSame([], self::totals());
        $this->assertSame([], self::daily());
        $this->assertNull(self::receivedSecondsAgo());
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
