<?php

declare(strict_types=1);

namespace Wkqb\Tests\Unit\Bot;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Wkqb\Bot\CronExpression;

/**
 * Expected results were checked against croniter (the bot's cron library).
 */
final class CronExpressionTest extends TestCase
{
    /** @return iterable<string, array{string}> */
    public static function valid(): iterable
    {
        yield 'list' => ['0,10,20 * * * *'];
        yield 'step' => ['*/5 * * * *'];
        yield 'start with step' => ['5/10 * * * *'];
        yield 'range with step' => ['0-30/10 8-16 * * *'];
        yield 'wrapping range' => ['30-10 * * * *'];
        yield 'sunday as 7' => ['0 0 * * 7'];
        yield 'leading zeros' => ['00 08 * * *'];
        yield 'leap day' => ['0 0 29 2 *'];
        yield 'impossible day but weekday given' => ['0 0 31 2 1'];
        yield 'day exists in one of the months' => ['0 0 31 4,5 *'];
        yield 'surrounding whitespace' => ['  0 12 * * *  '];
    }

    /** @return iterable<string, array{string}> */
    public static function invalid(): iterable
    {
        yield 'never matches' => ['0 0 31 2 *'];
        yield 'never matches either' => ['0 0 30 2 *'];
        yield 'minute out of range' => ['60 * * * *'];
        yield 'hour out of range' => ['* 24 * * *'];
        yield 'day 0' => ['0 0 0 * *'];
        yield 'month 13' => ['0 0 1 13 *'];
        yield 'weekday 8' => ['0 0 * * 8'];
        yield 'step 0' => ['*/0 * * * *'];
        yield 'four fields' => ['0 * * *'];
        yield 'six fields (croniter reads them as seconds, the bot config has five)' => ['0 * * * * *'];
        yield 'slash stripped' => ['*5 * * * *'];
        yield 'empty list item' => ['0, * * * *'];
        yield 'only comma' => [', * * * *'];
        yield 'double range' => ['1-5-7 * * * *'];
        yield 'names (croniter knows them, the web interface never produces them)' => ['0 0 * * mon'];
        yield 'empty' => [''];
    }

    #[DataProvider('valid')]
    public function testValid(string $expression): void
    {
        self::assertTrue(CronExpression::isValid($expression));
    }

    #[DataProvider('invalid')]
    public function testInvalid(string $expression): void
    {
        self::assertFalse(CronExpression::isValid($expression));
    }

    public function testNormalizeField(): void
    {
        self::assertSame('0,30', CronExpression::normalizeField(' 0, 30 '));
        self::assertSame('8-16', CronExpression::normalizeField('8 - 16'));
        self::assertSame('*/5', CronExpression::normalizeField('* / 5'));
        self::assertSame('0 12', CronExpression::normalizeField('0 12'));
    }
}
