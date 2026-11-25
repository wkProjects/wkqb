<?php

declare(strict_types=1);

namespace Wkqb\Bot;

/**
 * Validates five-field cron expressions ("minute hour day-of-month month day-of-week")
 * the way the bot's croniter will evaluate them.
 *
 * Supported per field: "*", numbers, ranges "a-b" (also wrapping like "22-2"), steps
 * "* /n", "a/n" and "a-b/n" (without the space), and comma-separated lists of those. Names like "mon" or "jan" are not
 * supported, as the web interface never produced them.
 *
 * Besides the syntax it checks that the expression can actually match: croniter
 * gives up (and the bot crashes) for expressions like "0 0 31 2 *".
 */
final class CronExpression
{
    /** @var list<array{int, int}> allowed range per field */
    private const RANGES = [[0, 59], [0, 23], [1, 31], [1, 12], [0, 7]];

    /** Days per month, February counted as 29 since the bot looks five years ahead */
    private const DAYS_IN_MONTH = [1 => 31, 2 => 29, 3 => 31, 4 => 30, 5 => 31, 6 => 30,
        7 => 31, 8 => 31, 9 => 30, 10 => 31, 11 => 30, 12 => 31];

    /**
     * Cleans up one field as users type it: "0, 30" → "0,30", " 8 - 16 " → "8-16". Other
     * whitespace stays, so "0 12" doesn't silently become "012" but remains invalid as one field.
     */
    public static function normalizeField(string $field): string
    {
        return (string) preg_replace('/\s*([,\/-])\s*/', '$1', trim($field));
    }

    public static function isValid(string $expression): bool
    {
        $fields = preg_split('/\s+/', trim($expression));
        if ($fields === false || count($fields) !== 5) {
            return false;
        }

        $values = [];
        foreach ($fields as $index => $field) {
            $set = self::parseField($field, ...self::RANGES[$index]);
            if ($set === null) {
                return false;
            }
            $values[] = $set;
        }

        [, , $days, $months, ] = $values;
        // if day-of-week is restricted too, cron matches either of them, so a weekday always works
        if ($fields[2] === '*' || $fields[4] !== '*') {
            return true;
        }
        foreach ($months as $month) {
            if (min($days) <= self::DAYS_IN_MONTH[$month]) {
                return true;
            }
        }
        return false;
    }

    /**
     * @return non-empty-list<int>|null the matching values, null if the field is invalid
     */
    private static function parseField(string $field, int $min, int $max): ?array
    {
        $values = [];
        foreach (explode(',', $field) as $part) {
            if (preg_match('/^(\*|(\d+)(?:-(\d+))?)(?:\/(\d+))?$/', $part, $m) !== 1) {
                return null;
            }
            if ($m[1] === '*') {
                [$from, $to] = [$min, $max];
            } else {
                $from = (int) ($m[2] ?? '');
                $to = ($m[3] ?? '') !== '' ? (int) $m[3] : $from;
                // a single value with a step ("5/10") means "from 5 to the end"
                if (($m[3] ?? '') === '' && ($m[4] ?? '') !== '') {
                    $to = $max;
                }
            }
            $step = ($m[4] ?? '') !== '' ? (int) $m[4] : 1;
            if ($from < $min || $from > $max || $to < $min || $to > $max || $step < 1) {
                return null;
            }
            // croniter allows wrap-around ranges like "22-2" (22, 23, 0, 1, 2)
            $ranges = $from <= $to ? [[$from, $to]] : [[$from, $max], [$min, $to]];
            foreach ($ranges as [$rangeFrom, $rangeTo]) {
                for ($value = $rangeFrom; $value <= $rangeTo; $value += $step) {
                    $values[] = $value;
                }
            }
        }
        return $values === [] ? null : $values;
    }
}
