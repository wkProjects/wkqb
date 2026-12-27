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
