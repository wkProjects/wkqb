<?php

declare(strict_types=1);

namespace Wkqb\Tests\Web;

use Wkqb\Tests\Support\FakeKubernetes;
use Wkqb\Tests\Support\TestDatabase;
use Wkqb\Tests\Support\WebTestCase;

/**
 * While the Kubernetes API can't be reached the web interface keeps working: the running status is shown
 * as unknown, only starting/stopping bots and changes that need the status are refused.
 */
final class KubernetesDownTest extends WebTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        FakeKubernetes::setDown(true);
    }

    protected function tearDown(): void
    {
        FakeKubernetes::setDown(false);
        // the failed requests are logged, which is intended here
        $this->assertStringContainsString('Kubernetes:', $this->server->newErrors());
        parent::tearDown();
    }

    public function testPublicPagesWork(): void
    {
        $response = $this->browser->get('start');

        $this->assertOk($response);
        $this->assertStringContainsString('wie viele gerade laufen, lässt sich im Moment nicht feststellen', $response->body);
    }

    public function testLoggedInPagesShowTheStatusAsUnknown(): void
    {
        $this->loginAs();

        $response = $this->browser->get('admin/config/' . TestDatabase::BOT_PUBLIC_ID);

        $this->assertOk($response);
        $this->assertStringContainsString('class="bot-unknown" href="/admin/config/' . TestDatabase::BOT_PUBLIC_ID . '" title="server1 / testchat – Status gerade unbekannt"', $response->body);
    }

    public function testSavingSettingsWorks(): void
    {
        $this->loginAs();

        $response = $this->browser->submit('admin/quotes/' . TestDatabase::BOT_PUBLIC_ID, ['interval' => '0,30', 'hours' => '*', 'prefix' => '', 'suffix' => '', 'quotes' => "Erster Spruch\nZweiter Spruch"]);

        $this->assertOk($response);
        $this->assertStringContainsString('Die Einstellungen wurden gespeichert', $response->body);
    }

    public function testStartAndStopReportAnError(): void
    {
        $this->loginAs();

        $this->assertSame('false', $this->browser->submit('js/botlogin.php?id=' . TestDatabase::BOT_PUBLIC_ID, [])->body);
        $this->assertSame('false', $this->browser->submit('js/botlogout.php?id=' . TestDatabase::BOT_PUBLIC_ID, [])->body);
    }

    public function testMasterPageRefusesDeletionWithoutStatus(): void
    {
        $this->loginAs();

        $response = $this->browser->submit('admin/master/' . TestDatabase::BOT_PUBLIC_ID, ['newmaster' => '', 'botha' => TestDatabase::USER, 'admins' => '', 'mods' => '', 'delbot' => '1']);

        $this->assertOk($response);
        $this->assertStringContainsString('Der Bot kann gerade nicht gelöscht werden, weil sich nicht prüfen lässt, ob er läuft', $response->body);
        $this->assertNotNull(TestDatabase::row('SELECT `b_id` FROM `bots` WHERE `b_id` = ?', [TestDatabase::BOT_ID]));
    }

    public function testCountBotsAnswers503(): void
    {
        $this->assertSame(503, $this->browser->get('countbots.php')->status);
    }
}
