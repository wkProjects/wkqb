<?php

declare(strict_types=1);

namespace Wkqb;

/**
 * The canonical URL of the web interface, used for links and as the base of
 * the config URL handed to the bots. Taken from the environment, never from
 * request headers: COOLIFY_URL (production), DDEV_PRIMARY_URL (local), else localhost.
 */
final class BaseUrl
{
    private const array SOURCES = ['COOLIFY_URL', 'DDEV_PRIMARY_URL'];
    private const string FALLBACK = 'http://localhost';

    /**
     * @param array<string, mixed> $server $_SERVER
     * @param array<string, mixed> $env $_ENV
     */
    public static function fromEnvironment(array $server, array $env): string
    {
        foreach (self::SOURCES as $name) {
            $value = getenv($name);
            if ($value === false || $value === '') {
                $value = (string) ($server[$name] ?? $env[$name] ?? '');
            }
            // Coolify lists all configured domains comma-separated; the first one is used
            $value = trim(explode(',', $value)[0]);
            if ($value !== '') {
                return rtrim($value, '/');
            }
        }

        return self::FALLBACK;
    }
}
