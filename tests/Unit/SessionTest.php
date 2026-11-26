<?php

declare(strict_types=1);

namespace Wkqb\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use Wkqb\Session;

/**
 * Only the parts that don't need cookies/headers: the user ID and CSRF token checks on $_SESSION.
 * Without an active session (like anonymous requests) there is no token at all.
 */
final class SessionTest extends TestCase
{
    protected function setUp(): void
    {
        $_SESSION = [];
    }

    protected function tearDown(): void
    {
        unset($_SESSION);
    }

    public function testNotLoggedInByDefault(): void
    {
        self::assertNull(Session::userId());
    }

    /** @return iterable<string, array{array<string, mixed>, ?int}> */
    public static function sessions(): iterable
    {
        yield 'logged in' => [['u_id' => 5], 5];
        // sessions from before the switch to "only the ID" still work
        yield 'old session' => [['login' => true, 'u_id' => 5, 'u_nick' => 'tester'], 5];
        yield 'no id' => [['login' => true], null];
        yield 'zero' => [['u_id' => 0], null];
        yield 'not a number' => [['u_id' => 'abc'], null];
        yield 'array' => [['u_id' => [5]], null];
    }

    /** @param array<string, mixed> $session */
    #[DataProvider('sessions')]
    public function testUserId(array $session, ?int $expected): void
    {
        $_SESSION = $session;
        self::assertSame($expected, Session::userId());
    }

    public function testNoCsrfTokenWithoutSession(): void
    {
        self::assertSame('', Session::csrfToken());
    }

    public function testNoTokenIsValidWithoutSession(): void
    {
        self::assertFalse(Session::isValidCsrfToken(''));
        self::assertFalse(Session::isValidCsrfToken('abc'));
        self::assertFalse(Session::isValidCsrfToken(null));
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testCsrfTokenValidation(): void
    {
        session_id('unittestsession');
        ini_set('session.use_cookies', '0');
        ini_set('session.save_path', sys_get_temp_dir());
        session_start();

        $token = Session::csrfToken();

        self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $token);
        self::assertSame($token, Session::csrfToken(), 'stays the same within a session');
        self::assertTrue(Session::isValidCsrfToken($token));
        self::assertFalse(Session::isValidCsrfToken(strrev($token) === $token ? 'x' : strrev($token)));
        self::assertFalse(Session::isValidCsrfToken(''));
        self::assertFalse(Session::isValidCsrfToken(null));
        self::assertFalse(Session::isValidCsrfToken([$token]));
        self::assertFalse(Session::isValidCsrfToken(123));
        session_destroy();
    }
}
