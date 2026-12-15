<?php

declare(strict_types=1);

namespace Wkqb\Tests\Web;

use PHPUnit\Framework\Attributes\DataProvider;
use Wkqb\Tests\Support\FakeKubernetes;
use Wkqb\Tests\Support\FakeWebkicks;
use Wkqb\Tests\Support\TestDatabase;
use Wkqb\Tests\Support\WebServer;
use Wkqb\Tests\Support\WebTestCase;

/** /admin/addbot as the user without bots: by bot id or with the chat credentials. */
final class AddBotTest extends WebTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        TestDatabase::reset();
        $this->loginAs(TestDatabase::OUTSIDER);
    }

    public function testPageRenders(): void
    {
        $response = $this->browser->get('admin/addbot');

        $this->assertOk($response);
        $this->assertStringContainsString('name="botid"', $response->body);
        foreach (['1', '2', '3', '4'] as $server) {
            $this->assertStringContainsString("<option value=\"{$server}\">server{$server}</option>", $response->body);
        }
    }

    public function testAddExistingBotById(): void
    {
        $response = $this->browser->submit('admin/addbot', ['botid' => TestDatabase::BOT_ID]);

        $this->assertOk($response);
        $this->assertStringContainsString('Der Bot wurde deinem Account zugeordnet', $response->body);
        $row = $this->userBot();
        $this->assertNotNull($row);
        $this->assertSame('id', $row['type']);
        $this->assertSame(TestDatabase::OUTSIDER, $row['u_name']);
        $this->assertSame(TestDatabase::BOT_NAME, $row['b_name']);
        $this->assertSame(TestDatabase::MASTER_ID, (int) (TestDatabase::row('SELECT `b_master` FROM `bots` WHERE `b_id` = ?', [TestDatabase::BOT_ID])['b_master'] ?? 0));
        // the bot is in the list of the user now
        $this->assertOk($this->browser->get('admin/config/' . TestDatabase::BOT_PUBLIC_ID));
        $this->assertStringContainsString(TestDatabase::BOT_NAME, $this->browser->get('admin/start')->body);
    }

    public function testAddingTheSameBotTwice(): void
    {
        $this->browser->submit('admin/addbot', ['botid' => TestDatabase::BOT_ID]);

        $response = $this->browser->submit('admin/addbot', ['botid' => TestDatabase::BOT_ID]);

        $this->assertStringContainsString('Dieser Bot ist dir bereits zugeordnet', $response->body);
        $this->assertSame(1, $this->countUserBots());
    }

    public function testUnknownBotIdAddsNothing(): void
    {
        $response = $this->browser->submit('admin/addbot', ['botid' => 'ffffffffff']);

        $this->assertOk($response);
        $this->assertStringContainsString('Es gibt keinen Bot mit dieser ID', $response->body);
        $this->assertNull($this->userBot());
        $this->assertSame(0, $this->countUserBots());
    }

    public function testBotIdWithQuotesIsHarmless(): void
    {
        $response = $this->browser->submit('admin/addbot', ['botid' => "' OR '1'='1"]);

        $this->assertOk($response);
        $this->assertSame(0, $this->countUserBots());
    }

    public function testAddExistingBotWithItsCredentials(): void
    {
        $response = $this->browser->submit('admin/addbot', $this->credentials(['chatname' => 'TestChat']));

        $this->assertOk($response);
        $this->assertStringContainsString('Der Bot wurde deinem Account zugeordnet', $response->body);
        $this->assertSame('data', $this->userBot()['type'] ?? null);
        $this->assertSame(1, (int) (TestDatabase::row('SELECT COUNT(*) AS n FROM `bots`')['n'] ?? 0), 'no second bot');
    }

    public function testCreateNewBot(): void
    {
        $response = $this->browser->submit('admin/addbot', $this->credentials(['chatname' => 'NeuerChat', 'botname' => 'NeuBot', 'chatserver' => '3']));

        $this->assertOk($response);
        $this->assertStringContainsString('Der Bot wurde deinem Account zugeordnet', $response->body);
        $bot = TestDatabase::row('SELECT * FROM `bots` WHERE `b_name` = ?', ['NeuBot']);
        $this->assertNotNull($bot);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{10}$/', (string) $bot['b_id']);
        $this->assertSame('3', $bot['b_server']);
        $this->assertSame('neuerchat', $bot['b_cid']);
        $this->assertSame(TestDatabase::OUTSIDER_ID, (int) $bot['b_master']);
        $key = (string) base64_decode(WebServer::SODIUM_KEY, true);
        $decrypt = static fn (string $value, string $nonce): string => sodium_crypto_stream_xor((string) base64_decode($value), (string) base64_decode($nonce), $key);
        $this->assertNotSame(FakeWebkicks::PASSWORD, $bot['b_sodium_pw']);
        $this->assertSame(FakeWebkicks::PASSWORD, $decrypt((string) $bot['b_sodium_pw'], (string) $bot['b_sodium_nonce']));
        $link = TestDatabase::row('SELECT * FROM `user_bots` WHERE `b_id` = ? AND `u_id` = ?', [$bot['b_id'], TestDatabase::OUTSIDER_ID]);
        $this->assertSame('data', $link['type'] ?? null);
        $this->assertSame('NeuBot', $link['b_name'] ?? null);
        $this->assertStringNotContainsString(FakeWebkicks::PASSWORD, $response->body);
        $this->assertSame([], FakeKubernetes::objects(), 'adding does not start the bot');
    }

    public function testUnknownChat(): void
    {
        $response = $this->browser->submit('admin/addbot', $this->credentials(['chatname' => 'gibtsnicht1']));

        $this->assertOk($response);
        $this->assertStringContainsString('Der Chat konnte nicht gefunden werden', $response->body);
        $this->assertSame(1, (int) (TestDatabase::row('SELECT COUNT(*) AS n FROM `bots`')['n'] ?? 0));
        $this->assertSame(0, $this->countUserBots());
    }

    /** @return iterable<string, array{string}> */
    public static function chatAddresses(): iterable
    {
        yield 'address' => ['https://server3.webkicks.de/NeuerChat/'];
        yield 'address with path' => ['server3.webkicks.de/neuerchat/chat_st/'];
        yield 'name with path' => ['/neuerchat/chat_st'];
    }

    #[DataProvider('chatAddresses')]
    public function testChatAddressIsAccepted(string $address): void
    {
        $response = $this->browser->submit('admin/addbot', $this->credentials(['chatname' => $address, 'botname' => 'NeuBot', 'chatserver' => '3']));

        $this->assertOk($response);
        $this->assertStringContainsString('Der Bot wurde deinem Account zugeordnet', $response->body);
        $bot = TestDatabase::row('SELECT * FROM `bots` WHERE `b_name` = ?', ['NeuBot']);
        $this->assertSame('3', $bot['b_server'] ?? null);
        $this->assertSame('neuerchat', $bot['b_cid'] ?? null);
    }

    public function testChatAddressOnAnotherServerIsRejected(): void
    {
        $response = $this->browser->submit('admin/addbot', $this->credentials(['chatname' => 'https://server2.webkicks.de/neuerchat/', 'botname' => 'NeuBot', 'chatserver' => '3']));

        $this->assertOk($response);
        $this->assertStringContainsString('Die Adresse gehört zu Server 2, ausgewählt ist aber Server 3.', $response->body);
        $this->assertSame(0, $this->countUserBots());
        $this->assertSame([], FakeWebkicks::requests());
    }

    /** @return iterable<string, array{string}> not Webkicks chat names: 3 to 20 characters, letters, digits, "-", "_" */
    public static function invalidChatNames(): iterable
    {
        yield 'too short' => ['ab'];
        yield 'too long' => [str_repeat('a', 21)];
        yield 'starts with a dash' => ['-kaffee'];
        yield 'ends with an underscore' => ['kaffee_'];
        yield 'dot' => ['kaffee.klatsch'];
        yield 'slash inside' => ['ka/ffee'];
        yield 'other site' => ['https://example.org/kaffee'];
    }

    #[DataProvider('invalidChatNames')]
    public function testInvalidChatNameIsRejected(string $chatName): void
    {
        $response = $this->browser->submit('admin/addbot', $this->credentials(['chatname' => $chatName, 'botname' => 'NeuBot']));

        $this->assertOk($response);
        $this->assertStringContainsString('Der Chat konnte nicht gefunden werden', $response->body);
        $this->assertSame(0, $this->countUserBots());
        $this->assertSame([], FakeWebkicks::requests());
    }

    public function testWrongChatPassword(): void
    {
        $response = $this->browser->submit('admin/addbot', $this->credentials(['passwort' => 'falsch']));

        $this->assertOk($response);
        $this->assertStringContainsString('Diese Bot-Daten stimmen nicht', $response->body);
        $this->assertSame(0, $this->countUserBots());
        $this->assertNull(TestDatabase::row('SELECT * FROM `bots` WHERE `b_name` = ?', ['NeuBot']));
    }

    /** @return iterable<string, array{string}> */
    public static function invalidServers(): iterable
    {
        yield 'out of range' => ['5'];
        yield 'host' => ['1.evil.com'];
        yield 'with path' => ['1/../../x'];
        yield 'negative' => ['-1'];
    }

    #[DataProvider('invalidServers')]
    public function testInvalidServerIsRejected(string $server): void
    {
        $response = $this->browser->submit('admin/addbot', $this->credentials(['chatserver' => $server, 'botname' => 'NeuBot']));

        $this->assertOk($response);
        $this->assertStringContainsString('Der Chat konnte nicht gefunden werden', $response->body);
        $this->assertNull(TestDatabase::row('SELECT * FROM `bots` WHERE `b_name` = ?', ['NeuBot']));
        $this->assertSame(0, $this->countUserBots());
        $this->assertSame([], FakeWebkicks::requests());
    }

    /** @return iterable<string, array{string}> */
    public static function missingFields(): iterable
    {
        foreach (['chatname', 'botname', 'passwort'] as $field) {
            yield $field => [$field];
        }
    }

    #[DataProvider('missingFields')]
    public function testMissingFieldIsRejected(string $field): void
    {
        $response = $this->browser->submit('admin/addbot', $this->credentials([$field => '']));

        $this->assertOk($response);
        $this->assertStringContainsString('Es wurden nicht alle Felder ausgefüllt', $response->body);
        $this->assertSame(0, $this->countUserBots());
    }

    public function testWebkicksDownIsReportedAsSuch(): void
    {
        $response = $this->browser->submit('admin/addbot', $this->credentials(['chatname' => 'kaputtchat', 'botname' => 'NeuBot']));

        $this->assertOk($response);
        $this->assertStringContainsString('Webkicks ist gerade nicht erreichbar', $response->body);
        $this->assertNull(TestDatabase::row('SELECT * FROM `bots` WHERE `b_name` = ?', ['NeuBot']));
        $this->assertStringContainsString('Webkicks:', $this->server->newErrors());   // logged, which the test expects
    }

    /**
     * @param array<string, string> $overrides
     * @return array<string, string>
     */
    private function credentials(array $overrides = []): array
    {
        return $overrides + [
            'botid' => '',
            'chatserver' => '1',
            'chatname' => TestDatabase::BOT_CHAT,
            'botname' => TestDatabase::BOT_NAME,
            'passwort' => FakeWebkicks::PASSWORD,
        ];
    }

    /** @return array<string, mixed>|null */
    private function userBot(): ?array
    {
        return TestDatabase::row('SELECT * FROM `user_bots` WHERE `u_id` = ? AND `b_id` = ?', [TestDatabase::OUTSIDER_ID, TestDatabase::BOT_ID]);
    }

    private function countUserBots(): int
    {
        return (int) (TestDatabase::row('SELECT COUNT(*) AS n FROM `user_bots` WHERE `u_id` = ?', [TestDatabase::OUTSIDER_ID])['n'] ?? 0);
    }
}
