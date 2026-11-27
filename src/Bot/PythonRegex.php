<?php

declare(strict_types=1);

namespace Wkqb\Bot;

/**
 * Best-effort check whether the bot can compile a regex entered in the web interface. The bot uses
 * Python's regex module, which accepts everything Python's re does; this checks for re, so it is a
 * little stricter than needed. Invalid patterns are left out of the exported config (the bot would
 * skip them, too, with a warning).
 *
 * The pattern has to compile with PCRE, and must not use PCRE features Python rejects:
 * escapes like \p{L}, \h, \K, \Q…\E or \e, "(?<name>…)" groups and recursion.
 * Rarer incompatibilities can still slip through.
 */
final class PythonRegex
{
    /** Letters Python's re accepts after a backslash (Python 3.13) */
    private const ESCAPE_LETTERS = 'aAbBdDfnNrsStuUvwWxZ';

    public static function isValid(string $pattern): bool
    {
        if ($pattern === '' || str_contains($pattern, "\x01")) {
            return false;
        }

        $length = strlen($pattern);
        for ($i = 0; $i < $length; $i++) {
            if ($pattern[$i] !== '\\') {
                continue;
            }
            $next = $pattern[$i + 1] ?? '';
            if (ctype_alpha($next) && !str_contains(self::ESCAPE_LETTERS, $next)) {
                return false;
            }
            $i++; // skip the escaped character, so "\\p" is a literal backslash and a "p"
        }

        // named groups need the (?P<name>…) syntax in Python; (?<= and (?<! are lookbehinds
        if (preg_match('/(?<!\\\\)\(\?(?:<(?![=!])|R\)|[+-]?\d+\)|&)/', $pattern) === 1) {
            return false;
        }

        // inline flags like (?i) are only allowed at the very start in Python; (?i:…) is fine
        if (preg_match('/.\(\?[a-zA-Z]+\)/s', $pattern) === 1) {
            return false;
        }

        // \x01 can't occur in the pattern (checked above), so it's a safe delimiter
        return @preg_match("\x01" . $pattern . "\x01u", '') !== false;
    }
}
