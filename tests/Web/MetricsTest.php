<?php

declare(strict_types=1);

namespace Wkqb\Tests\Web;

use Wkqb\Tests\Support\FakeKubernetes;
use Wkqb\Tests\Support\Response;
use Wkqb\Tests\Support\TestDatabase;
use Wkqb\Tests\Support\WebServer;
use Wkqb\Tests\Support\WebTestCase;

final class MetricsTest extends WebTestCase
{
    private const KINDS = ['custom_command', 'system', 'quote', 'points', 'hangman', 'wordmix', 'quiz', 'timebomb', 'potato', 'unknown_command', 'ki', 'other', 'login', 'own', 'own_quote', 'own_calendar'];

    protected function tearDown(): void
    {
        TestDatabase::run('DELETE FROM `message_counts`');
        TestDatabase::run("DELETE FROM `bots` WHERE `b_id` <> ?", [TestDatabase::BOT_ID]);
        TestDatabase::run('UPDATE `bots` SET `b_received` = NULL');
        parent::tearDown();
    }

    private function metrics(): Response
    {
        return $this->browser->get('metrics', ['Authorization' => 'Bearer ' . WebServer::METRICS_TOKEN]);
    }

    public function testNoBots(): void
    {
        $response = $this->metrics();

        $this->assertOk($response);
        $this->assertSame('text/plain; version=0.0.4; charset=utf-8', $response->header('Content-Type'));
        $this->assertSame(
            "# HELP wkqb_bots Number of bots by the state of their pod.\n"
            . "# TYPE wkqb_bots gauge\n"
            . "wkqb_bots{state=\"running\"} 0\n"
            . "wkqb_bots{state=\"starting\"} 0\n"
            . "# HELP wkqb_bots_receiving Number of running bots that read something from their chat in the last 5 minutes, keep-alives included.\n"
            . "# TYPE wkqb_bots_receiving gauge\n"
            . "wkqb_bots_receiving 0\n"
            . "# HELP wkqb_messages_total Chat lines all bots read or sent since counting began, by kind.\n"
            . "# TYPE wkqb_messages_total counter\n"
            . implode('', array_map(static fn (string $kind): string => "wkqb_messages_total{kind=\"{$kind}\"} 0\n", self::KINDS)),
            $response->body,
        );
    }

    public function testMessageTotalsByKind(): void
    {
        TestDatabase::run("INSERT INTO `message_counts` (`kind`, `total`) VALUES ('custom_command', 7), ('own', 12345678901), ('gone', 3)");

        $body = $this->metrics()->body;

        $this->assertStringContainsString("wkqb_messages_total{kind=\"custom_command\"} 7\n", $body);
        $this->assertStringContainsString("wkqb_messages_total{kind=\"own\"} 12345678901\n", $body);
        $this->assertStringContainsString("wkqb_messages_total{kind=\"login\"} 0\n", $body);
        $this->assertStringContainsString("wkqb_messages_total{kind=\"own_quote\"} 0\n", $body);
        // a kind that isn't counted any more has no series
        $this->assertStringNotContainsString('gone', $body);
        $this->assertSame(count(self::KINDS), substr_count($body, 'wkqb_messages_total{'));
    }

    public function testCountsBotsByState(): void
    {
        FakeKubernetes::putBotPod('abcdef1234');
        FakeKubernetes::putBotPod('1234567890');
        FakeKubernetes::putBotPod('aaaaaaaaaa', ['phase' => 'Pending']);
        FakeKubernetes::putBotPod('bbbbbbbbbb', ['phase' => 'Failed']);
        FakeKubernetes::putBotPod('cccccccccc', ['phase' => 'Running'], ['deletionTimestamp' => '2026-11-25T12:00:00Z']);

        $body = $this->metrics()->body;

        $this->assertStringContainsString("wkqb_bots{state=\"running\"} 2\n", $body);
        $this->assertStringContainsString("wkqb_bots{state=\"starting\"} 1\n", $body);
    }

    /** A bot like the seeded one, for the tests that need several. */
    private static function addBot(string $botId): void
    {
        TestDatabase::run(
            'INSERT INTO `bots` (`b_id`, `b_server`, `b_cid`, `b_name`, `b_sodium_pw`, `b_sodium_nonce`)
             SELECT ?, `b_server`, `b_cid`, ?, `b_sodium_pw`, `b_sodium_nonce` FROM `bots` WHERE `b_id` = ?',
            [$botId, "Bot{$botId}", TestDatabase::BOT_ID],
        );
    }

    private static function received(string $botId, string $ago): void
    {
        TestDatabase::run("UPDATE `bots` SET `b_received` = NOW() - INTERVAL {$ago} WHERE `b_id` = ?", [$botId]);
    }

    public function testCountsTheRunningBotsThatReceive(): void
    {
        foreach (['1234567890', 'aaaaaaaaaa', 'bbbbbbbbbb', 'cccccccccc', 'dddddddddd'] as $botId) {
            self::addBot($botId);
        }
        FakeKubernetes::putBotPod(TestDatabase::BOT_ID);
        self::received(TestDatabase::BOT_ID, '10 SECOND');
        FakeKubernetes::putBotPod('1234567890');
        self::received('1234567890', '290 SECOND');
        // running, but its chat is gone: the stream is dead or the login fails
        FakeKubernetes::putBotPod('aaaaaaaaaa');
        self::received('aaaaaaaaaa', '310 SECOND');
        // running, but it never reported: just started, or too old to know how
        FakeKubernetes::putBotPod('bbbbbbbbbb');
        // stopped a moment ago, or still starting: what it reported last doesn't count
        self::received('cccccccccc', '10 SECOND');
        FakeKubernetes::putBotPod('dddddddddd', ['phase' => 'Pending']);
        self::received('dddddddddd', '10 SECOND');

        $body = $this->metrics()->body;

        $this->assertStringContainsString("wkqb_bots{state=\"running\"} 4\n", $body);
        $this->assertStringContainsString("wkqb_bots{state=\"starting\"} 1\n", $body);
        $this->assertStringContainsString("wkqb_bots_receiving 2\n", $body);
    }

    public function testNeedsTheToken(): void
    {
        foreach ([[], ['Authorization' => 'Bearer wrong'], ['Authorization' => 'Bearer '], ['Authorization' => WebServer::METRICS_TOKEN]] as $headers) {
            $response = $this->browser->get('metrics', $headers);

            $this->assertSame(401, $response->status);
            $this->assertStringNotContainsString('wkqb_', $response->body);
        }
    }

    public function testKubernetesDownGivesAnErrorInsteadOfZero(): void
    {
        FakeKubernetes::setDown(true);
        try {
            $response = $this->metrics();
        } finally {
            FakeKubernetes::setDown(false);
        }

        $this->assertSame(503, $response->status);
        $this->assertStringNotContainsString('wkqb_', $response->body);
        $this->assertStringContainsString('Kubernetes:', $this->server->newErrors());
    }
}
