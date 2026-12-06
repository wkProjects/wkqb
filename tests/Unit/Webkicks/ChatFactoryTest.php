<?php

declare(strict_types=1);

namespace Wkqb\Tests\Unit\Webkicks;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Wkqb\Webkicks\ChatFactory;

final class ChatFactoryTest extends TestCase
{
    /** @return iterable<string, array{mixed, bool}> */
    public static function servers(): iterable
    {
        yield '1' => ['1', true];
        yield '4' => ['4', true];
        yield 'int 2' => [2, true];
        yield '0' => ['0', false];
        yield '5' => ['5', false];
        yield 'empty' => ['', false];
        yield 'leading zero' => ['01', false];
        yield 'host injection' => ['1.evil.com', false];
        yield 'with space' => [' 1', false];
        yield 'null' => [null, false];
        yield 'array' => [['1'], false];
        yield 'float' => [1.5, false];
        yield 'bool true' => [true, true];   // (string) true === '1'
    }

    #[DataProvider('servers')]
    public function testIsValidServer(mixed $server, bool $valid): void
    {
        self::assertSame($valid, ChatFactory::isValidServer($server));
    }

    /** @return iterable<string, array{string}> */
    public static function invalidServers(): iterable
    {
        yield '5' => ['5'];
        yield 'host' => ['1.evil.com'];
        yield 'empty' => [''];
    }

    #[DataProvider('invalidServers')]
    public function testChatRejectsInvalidServers(string $server): void
    {
        $this->expectException(\InvalidArgumentException::class);

        (new ChatFactory())->chat($server, 'testchat');
    }

    public function testFromEnvReadsFetchUrl(): void
    {
        self::assertInstanceOf(ChatFactory::class, ChatFactory::fromEnv([]));
        self::assertInstanceOf(ChatFactory::class, ChatFactory::fromEnv(['WEBKICKS_FETCH_URL' => 'http://127.0.0.1/{server}/']));
    }

    /** @return iterable<string, array{list<Response|\Throwable>, string}> answers as recorded on Webkicks */
    public static function chatStates(): iterable
    {
        $toChat = new Response(301, ['Location' => 'https://server2.webkicks.de/testchat/']);
        $toStart = new Response(301, ['Location' => 'https://www.webkicks.de/']);
        yield 'known chat' => [[$toChat, new Response(200, [], '<title>testchat</title>')], 'ok'];
        yield 'locked' => [[$toChat, new Response(200, [], 'Chat gesperrt.')], 'locked'];
        yield 'unknown chat' => [[new Response(404)], 'missing'];
        yield 'redirect to the start page' => [[$toStart, new Response(200, [], '<title>Webkicks</title>')], 'missing'];
        yield 'server error' => [[new Response(503)], 'unknown'];
        yield 'network error' => [[new ConnectException('timeout', new Request('GET', '/'))], 'unknown'];
    }

    /** @param list<Response|\Throwable> $answers */
    #[DataProvider('chatStates')]
    public function testChatState(array $answers, string $state): void
    {
        $http = new Client(['handler' => HandlerStack::create(new MockHandler($answers))]);

        self::assertSame($state, (new ChatFactory('', $http))->chatState('2', 'testchat'));
    }

    public function testChatStateAsksInLowerCase(): void
    {
        $mock = new MockHandler([
            new Response(301, ['Location' => 'https://server2.webkicks.de/testchat/']),
            new Response(200, [], '<title>testchat</title>'),
        ]);
        $http = new Client(['handler' => HandlerStack::create($mock)]);

        self::assertSame('ok', (new ChatFactory('', $http))->chatState('2', 'TestChat'));
        self::assertSame('/testchat/', (string) $mock->getLastRequest()?->getUri()->getPath());
    }

    public function testChatUsesLowerCase(): void
    {
        $mock = new MockHandler([new Response(301, ['Location' => 'https://server2.webkicks.de/testchat/']), new Response(200)]);
        $http = new Client(['handler' => HandlerStack::create($mock)]);

        self::assertSame('testchat', (new ChatFactory('', $http))->chat('2', 'TestChat')->getCid());
    }

    public function testServersConstant(): void
    {
        self::assertSame(['1', '2', '3', '4'], ChatFactory::SERVERS);
    }
}
