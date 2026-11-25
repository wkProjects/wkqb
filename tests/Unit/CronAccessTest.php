<?php

declare(strict_types=1);

namespace Wkqb\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Wkqb\CronAccess;

final class CronAccessTest extends TestCase
{
    public function testBearerToken(): void
    {
        self::assertTrue(CronAccess::isAllowed(['HTTP_AUTHORIZATION' => 'Bearer geheim'], [], ['CRON_TOKEN' => 'geheim']));
    }

    public function testQueryToken(): void
    {
        self::assertTrue(CronAccess::isAllowed([], ['token' => 'geheim'], ['CRON_TOKEN' => 'geheim']));
    }

    public function testHeaderTakesPrecedenceOverQuery(): void
    {
        $server = ['HTTP_AUTHORIZATION' => 'Bearer falsch'];

        self::assertFalse(CronAccess::isAllowed($server, ['token' => 'geheim'], ['CRON_TOKEN' => 'geheim']));
    }

    /** @return iterable<string, array{array<string, mixed>, array<string, mixed>}> */
    public static function rejected(): iterable
    {
        yield 'no token given' => [[], []];
        yield 'wrong query token' => [[], ['token' => 'falsch']];
        yield 'wrong bearer token' => [['HTTP_AUTHORIZATION' => 'Bearer falsch'], []];
        yield 'basic auth with the token' => [['HTTP_AUTHORIZATION' => 'Basic geheim'], []];
        yield 'bearer without space' => [['HTTP_AUTHORIZATION' => 'Bearergeheim'], []];
        yield 'empty bearer' => [['HTTP_AUTHORIZATION' => 'Bearer '], []];
        yield 'private ip does not help with a token' => [['REMOTE_ADDR' => '10.0.0.5'], []];
        yield 'prefix of the token' => [[], ['token' => 'gehei']];
    }

    /**
     * @param array<string, mixed> $server
     * @param array<string, mixed> $query
     */
    #[DataProvider('rejected')]
    public function testRejectedWithToken(array $server, array $query): void
    {
        self::assertFalse(CronAccess::isAllowed($server, $query, ['CRON_TOKEN' => 'geheim']));
    }

    /** @return iterable<string, array{string, bool}> */
    public static function addresses(): iterable
    {
        yield '10/8 start' => ['10.0.0.1', true];
        yield '10/8 end' => ['10.255.255.254', true];
        yield '172.16/12 start' => ['172.16.0.1', true];
        yield '172.16/12 end' => ['172.31.255.254', true];
        yield 'just below 172.16' => ['172.15.255.255', false];
        yield 'just above 172.31' => ['172.32.0.1', false];
        yield 'public' => ['203.0.113.7', false];
        yield 'loopback' => ['127.0.0.1', false];
        yield '192.168 is not covered' => ['192.168.1.1', false];
        yield 'ipv6' => ['::1', false];
        yield 'garbage' => ['not-an-ip', false];
        yield 'empty' => ['', false];
    }

    #[DataProvider('addresses')]
    public function testPrivateNetworkWithoutToken(string $ip, bool $allowed): void
    {
        self::assertSame($allowed, CronAccess::isAllowed(['REMOTE_ADDR' => $ip], [], []));
    }

    public function testEmptyTokenSettingCountsAsUnset(): void
    {
        self::assertTrue(CronAccess::isAllowed(['REMOTE_ADDR' => '10.1.2.3'], [], ['CRON_TOKEN' => '']));
        self::assertFalse(CronAccess::isAllowed(['REMOTE_ADDR' => '8.8.8.8'], [], ['CRON_TOKEN' => '']));
    }

    public function testMissingRemoteAddress(): void
    {
        self::assertFalse(CronAccess::isAllowed([], [], []));
    }
}
