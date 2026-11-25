<?php

declare(strict_types=1);

namespace Wkqb;

/**
 * Decides whether a request may trigger the cron job over HTTP.
 *
 * With CRON_TOKEN set, the caller must send it as "Authorization: Bearer <token>"
 * or as ?token=<token>. Without it, the previous .htaccess rule applies (private
 * networks only). That rule is weak behind a reverse proxy, where every request
 * arrives from a private address, so setting CRON_TOKEN is recommended.
 */
final class CronAccess
{
    private const array PRIVATE_NETWORKS = ['10.0.0.0/8', '172.16.0.0/12'];

    /**
     * @param array<string, mixed> $server $_SERVER
     * @param array<string, mixed> $query $_GET
     * @param array<string, mixed> $env $_ENV
     */
    public static function isAllowed(array $server, array $query, array $env): bool
    {
        $token = (string) ($env['CRON_TOKEN'] ?? '');
        if ($token !== '') {
            $given = is_string($query['token'] ?? null) ? $query['token'] : '';
            $authorization = (string) ($server['HTTP_AUTHORIZATION'] ?? '');
            if (str_starts_with($authorization, 'Bearer ')) {
                $given = substr($authorization, 7);
            }

            return hash_equals($token, $given);
        }

        $ip = (string) ($server['REMOTE_ADDR'] ?? '');
        foreach (self::PRIVATE_NETWORKS as $network) {
            if (self::inNetwork($ip, $network)) {
                return true;
            }
        }

        return false;
    }

    private static function inNetwork(string $ip, string $cidr): bool
    {
        [$subnet, $bits] = explode('/', $cidr);
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) === false) {
            return false;
        }
        $mask = -1 << (32 - (int) $bits);

        return (ip2long($ip) & $mask) === (ip2long($subnet) & $mask);
    }
}
