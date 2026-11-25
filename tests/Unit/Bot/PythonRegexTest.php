<?php

declare(strict_types=1);

namespace Wkqb\Tests\Unit\Bot;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Wkqb\Bot\PythonRegex;

/**
 * Expected results were checked against Python's re module.
 */
final class PythonRegexTest extends TestCase
{
    /** @return iterable<string, array{string}> */
    public static function valid(): iterable
    {
        yield 'plain' => ['hallo'];
        yield 'digits' => ['\d{3}'];
        yield 'word boundary' => ['\bhallo\b'];
        yield 'alternation' => ['(guten )?(morgen|abend)'];
        yield 'python named group' => ['(?P<gruss>hallo|hi)'];
        yield 'lookbehind' => ['(?<=x)y'];
        yield 'negative lookbehind' => ['(?<!x)y'];
        yield 'flags at start' => ['(?i)hallo'];
        yield 'scoped flags' => ['a(?i:b)'];
        yield 'escaped backslash before letter' => ['a\\\\p'];
        yield 'umlauts' => ['grüße'];
        yield 'possessive' => ['a++'];
        yield 'slash and tilde' => ['a/b~c'];
        yield 'anchors' => ['^\Ahallo\Z$'];
    }

    /** @return iterable<string, array{string}> */
    public static function invalid(): iterable
    {
        yield 'unbalanced' => ['(hallo'];
        yield 'nothing to repeat' => ['*hallo'];
        yield 'unicode property' => ['\p{L}+'];
        yield 'horizontal space' => ['a\hb'];
        yield 'keep out' => ['a\Kb'];
        yield 'quoting' => ['\Qa.b\E'];
        yield 'escape char' => ['\e'];
        yield 'pcre named group' => ['(?<name>a)'];
        yield 'recursion' => ['a(?R)?b'];
        yield 'flags not at start' => ['a(?i)b'];
        yield 'empty (Python accepts it, but it would match every message)' => [''];
    }

    #[DataProvider('valid')]
    public function testValid(string $pattern): void
    {
        self::assertTrue(PythonRegex::isValid($pattern));
    }

    #[DataProvider('invalid')]
    public function testInvalid(string $pattern): void
    {
        self::assertFalse(PythonRegex::isValid($pattern));
    }
}
