<?php

declare(strict_types=1);

namespace Wkqb\Tests\Unit;

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use Wkqb\Session;

/**
 * Only the parts that don't need cookies/headers: the login state and CSRF token checks on $_SESSION.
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
        self::assertFalse(Session::isLoggedIn());
    }

    public function testLoggedIn(): void
    {
        $_SESSION = ['login' => true, 'u_id' => 5, 'u_nick' => 'tester'];

        self::assertTrue(Session::isLoggedIn());
    }

    public function testLoginFlagAloneIsNotEnough(): void
    {
        $_SESSION = ['login' => true];
        self::assertFalse(Session::isLoggedIn());

        $_SESSION = ['login' => true, 'u_id' => 5];
        self::assertFalse(Session::isLoggedIn());

        $_SESSION = ['u_id' => 5, 'u_nick' => 'tester'];
        self::assertFalse(Session::isLoggedIn());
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
