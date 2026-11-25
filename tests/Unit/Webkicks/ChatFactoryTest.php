<?php

declare(strict_types=1);

namespace Wkqb\Tests\Unit\Webkicks;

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

    public function testServersConstant(): void
    {
        self::assertSame(['1', '2', '3', '4'], ChatFactory::SERVERS);
    }
}
