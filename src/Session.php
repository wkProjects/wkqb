<?php

declare(strict_types=1);

namespace Wkqb;

/**
 * Session handling. A session (and its cookie) only exists after login:
 * anonymous visitors get no cookie, as described in the privacy policy.
 */
final class Session
{
    private const string CSRF_KEY = 'csrf_token';

    /**
     * Resumes an existing session, if the browser sent a session cookie.
     */
    public static function resume(string $siteUrl): void
    {
        if (session_status() === PHP_SESSION_NONE && isset($_COOKIE[session_name()])) {
            self::start($siteUrl);
        }
    }

    public static function login(string $siteUrl, int $userId, string $nick): void
    {
        self::start($siteUrl);
        // new session ID on privilege change, against session fixation
        session_regenerate_id(true);
        self::expireLegacyCookie($siteUrl);
        $_SESSION = [
            'u_id' => $userId,
            'u_nick' => $nick,
            'login' => true,
        ];
    }

    public static function logout(string $siteUrl): void
    {
        self::expireLegacyCookie($siteUrl);
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return;
        }
        $_SESSION = [];
        $params = session_get_cookie_params();
        setcookie((string) session_name(), '', [
            'expires' => time() - 3600,
            'path' => $params['path'],
            'secure' => $params['secure'],
            'httponly' => $params['httponly'],
            'samesite' => $params['samesite'],
        ]);
        session_destroy();
    }

    public static function isLoggedIn(): bool
    {
        return !empty($_SESSION['login']) && !empty($_SESSION['u_id']) && !empty($_SESSION['u_nick']);
    }

    /**
     * The CSRF token of the current session; one token for all forms, so
     * several open tabs don't invalidate each other.
     */
    public static function csrfToken(): string
    {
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
     * Older versions set the session cookie with an explicit domain (e.g. "wkqb.de")
     * and never deleted it on logout. Browsers keep it next to the new host-only
     * cookie and PHP would read the stale one first, so it's removed explicitly.
     */
    private static function expireLegacyCookie(string $siteUrl): void
    {
        $host = (string) parse_url($siteUrl, PHP_URL_HOST);
        if ($host === '' || $host === 'localhost' || filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return;
        }
        setcookie((string) session_name(), '', [
            'expires' => time() - 3600,
            'path' => '/',
            'domain' => $host,
            'secure' => str_starts_with($siteUrl, 'https://'),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }

    private static function start(string $siteUrl): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            // no domain: the cookie is bound to the exact host
            'secure' => str_starts_with($siteUrl, 'https://'),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
    }
}
