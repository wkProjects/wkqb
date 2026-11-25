<?php

declare(strict_types=1);

namespace Wkqb\Tests\Web;

use Wkqb\Tests\Support\FakeKubernetes;
use Wkqb\Tests\Support\WebTestCase;

final class CountBotsTest extends WebTestCase
{
    public function testNoBotRunning(): void
    {
        $response = $this->browser->get('countbots.php');

        $this->assertOk($response);
        $this->assertSame('0', $response->body);
    }

    public function testCountsRunningBots(): void
    {
        FakeKubernetes::putBotPod('abcdef1234');
        FakeKubernetes::putBotPod('1234567890');

        $this->assertSame('2', $this->browser->get('countbots.php')->body);
    }

    public function testCrashedPodIsNotCounted(): void
    {
        FakeKubernetes::putBotPod('abcdef1234');
        FakeKubernetes::putBotPod('1234567890', ['phase' => 'Failed']);

        $this->assertSame('1', $this->browser->get('countbots.php')->body);
    }

    public function testNeedsNoLogin(): void
    {
        $this->assertSame(200, $this->browser->get('countbots.php')->status);
    }

    public function testPostIsNotAllowed(): void
    {
        $this->assertSame(405, $this->browser->post('countbots.php', [])->status);
    }

    public function testFooterShowsTheNumber(): void
    {
        FakeKubernetes::putBotPod('abcdef1234');

        $this->assertStringContainsString('Von den 1 registrierten Bots laufen im Moment 1', $this->browser->get('start')->body);
    }
}
