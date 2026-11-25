<?php

declare(strict_types=1);

namespace Wkqb;

/**
 * Password rules and hashing (same as wkstats).
 */
final class Password
{
    /** Applies when a new password is set via the reset link; existing shorter passwords still work for login. */
    public const MIN_LENGTH = 8;

    public const ARGON_PARAMS = [
        'memory_cost' => 16384,
        'time_cost' => 6,
        'threads' => 4,
    ];

    /** What is wrong with a new password and its confirmation, or null if it can be used. */
    public static function problem(string $password, string $confirmation): ?string
    {
        return match (true) {
            $password !== $confirmation => 'Die beiden Passwörter sind nicht identisch.',
            mb_strlen($password) < self::MIN_LENGTH => 'Das Passwort muss mindestens ' . self::MIN_LENGTH . ' Zeichen lang sein.',
            default => null,
        };
    }

    public static function hash(string $password): string
    {
        return password_hash($password, PASSWORD_ARGON2ID, self::ARGON_PARAMS);
    }
}
