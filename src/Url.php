<?php

declare(strict_types=1);

namespace Wkqb;

/** Address of the site. */
final class Url
{
    private const array SOURCES = ['COOLIFY_URL', 'DDEV_PRIMARY_URL'];

    /**
     * Public address of the site without trailing slash (e.g. "https://wkqb.de"), for absolute links; null if
     * not configured. Never taken from request headers (Host / X-Forwarded-*), which can be forged, and also
     * works on the console. Sources, first one set wins; for each, the real environment (getenv()) comes
     * before $env and $server:
     *  - COOLIFY_URL: set by Coolify; with several domains a comma-separated list, the first entry is used
     *  - DDEV_PRIMARY_URL: set by DDEV for local development
     *
     * @param array<string, mixed> $env    $_ENV
     * @param array<string, mixed> $server $_SERVER
     */
    public static function site(array $env, array $server): ?string
    {
        foreach (self::SOURCES as $name) {
            $value = getenv($name) ?: ($env[$name] ?? $server[$name] ?? '');
            $first = trim(explode(',', is_string($value) ? $value : '')[0]);
            if ($first !== '') {
                return rtrim($first, '/');
            }
        }
        return null;
    }
}
