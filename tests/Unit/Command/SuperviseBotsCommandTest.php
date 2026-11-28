<?php

declare(strict_types=1);

namespace Wkqb\Tests\Unit\Command;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Wkqb\Command\SuperviseBotsCommand;

final class SuperviseBotsCommandTest extends TestCase
{
    /** @return iterable<string, array{string, bool}> */
    public static function times(): iterable
    {
        yield 'during the maintenance' => ['04:30', false];
        yield 'before' => ['04:34', false];
        yield 'first run after' => ['04:35', true];
        yield 'later' => ['05:55', true];
        yield 'morning' => ['06:00', false];
        yield 'day' => ['14:40', false];
    }

    #[DataProvider('times')]
    public function testUpdateTime(string $time, bool $expected): void
    {
        self::assertSame($expected, SuperviseBotsCommand::isUpdateTime(new \DateTimeImmutable("2026-11-28 {$time}:00")));
    }
}
