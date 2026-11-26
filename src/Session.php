<?php

declare(strict_types=1);

namespace Wkqb;

/**
 * The login session. It only exists after login: visitors get no session and no cookie (privacy policy).
 * Only the user ID is kept; everything else about the user is read from the database on every request
 * (App::user()), so changes and deleted accounts take effect at once.
 *
 * Every method resumes the session on demand, so requests that don't need it (e.g. images) don't touch it.
 */
final class Session
{
    private const string CSRF_KEY = 'csrf_token';

    /** Resume the session, if the browser sent a session cookie. */
    public static function resume(): void
    {
        if (session_status() === PHP_SESSION_NONE && isset($_COOKIE[session_name()])) {
            self::start();
        }
    }

    /**
     * Log in. $values: more to keep for the whole session, e.g. what the user had already seen at login.
     *
     * @param array<string, scalar> $values
     */
    public static function login(int $userId, array $values = []): void
    {
        self::start();
        // New session ID on login, so a session ID planted before login (session fixation) becomes useless
        session_regenerate_id(true);
        self::expireLegacyCookie();
        $_SESSION = ['u_id' => $userId] + $values;
    }

    /**
     * Log out: empty and destroy the session and remove its cookie(s), so the browser doesn't keep sending a dead ID.
     * Does nothing if the request brought no session cookie, e.g. a POST from another site (SameSite=Lax):
     * deleting the cookie anyway would let any site log visitors out.
     */
    public static function logout(): void
    {
        self::resume();
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return;
        }
        $_SESSION = [];
        session_destroy();
        setcookie((string) session_name(), '', ['expires' => 1, 'path' => '/', 'secure' => true, 'httponly' => true, 'samesite' => 'Lax']);
        self::expireLegacyCookie();
    }

    /** ID of the logged-in user, or null. Whether the account still exists is checked by App::user(). */
    public static function userId(): ?int
    {
        self::resume();
        $id = $_SESSION['u_id'] ?? null;
        return is_numeric($id) && (int) $id > 0 ? (int) $id : null;
    }

    /** A value stored at login (login()'s $values), or null. */
    public static function value(string $key): mixed
    {
        self::resume();
        return $_SESSION[$key] ?? null;
    }

    /**
     * The CSRF token of the session ('' without session); one token for all forms, so several open tabs
     * don't invalidate each other.
     */
    public static function csrfToken(): string
    {
        self::resume();
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return '';
        }
        if (empty($_SESSION[self::CSRF_KEY]) || !is_string($_SESSION[self::CSRF_KEY])) {
            $_SESSION[self::CSRF_KEY] = bin2hex(random_bytes(32));
        }
        return $_SESSION[self::CSRF_KEY];
    }

    public static function isValidCsrfToken(mixed $token): bool
    {
        $expected = self::csrfToken();
        return $expected !== '' && is_string($token) && hash_equals($expected, $token);
    }

    /**
     * Same cookie settings everywhere: different settings in different places create two PHPSESSID cookies
     * (with and without Domain), and PHP then reads the wrong one.
     */
    private static function start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'domain' => '',      // host-only cookie
            'secure' => true,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
    }

    /**
     * The old login code set the session cookie with Domain=<SERVER_NAME> and never deleted it. Browsers keep
     * it next to the host-only cookie and may send it first, so it is removed explicitly.
     */
    private static function expireLegacyCookie(): void
    {
        $host = $_SERVER['SERVER_NAME'] ?? '';
        if (is_string($host) && $host !== '') {
            setcookie((string) session_name(), '', ['expires' => 1, 'path' => '/', 'domain' => $host, 'secure' => true, 'httponly' => true]);
        }
    }
}
