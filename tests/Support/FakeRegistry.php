<?php

declare(strict_types=1);

namespace Wkqb\Tests\Support;

/**
 * Fake ghcr.io behind /__registry (BOT_REGISTRY_URL) for Wkqb\Kubernetes\ImageRegistry: a pull token from /token,
 * the digest of a tag from HEAD /v2/<repository>/manifests/<tag>. The digests are kept in a JSON file, set by the
 * test process with setDigest().
 */
final class FakeRegistry
{
    public const REPOSITORY = 'wkprojects/wkqb';
    private const TOKEN = 'fake-registry-token';

    /**
     * @return array{int, array<string, string>, string} status, headers, body
     */
    public static function handle(string $method, string $path, string $query, string $authorization): array
    {
        if (is_file(self::downFile())) {
            return [503, [], 'down (FakeRegistry::setDown())'];
        }
        if ($method === 'GET' && $path === '/token') {
            parse_str($query, $params);
            return ($params['scope'] ?? '') === 'repository:' . self::REPOSITORY . ':pull'
                ? [200, ['Content-Type' => 'application/json'], (string) json_encode(['token' => self::TOKEN])]
                : [403, [], 'unknown scope'];
        }
        if (preg_match('#^/v2/' . preg_quote(self::REPOSITORY, '#') . '/manifests/([^/]+)$#', $path, $m) !== 1) {
            return [404, [], 'not found'];
        }
        if ($authorization !== 'Bearer ' . self::TOKEN) {
            return [401, [], 'unauthorized'];
        }
        $digest = self::digests()[rawurldecode($m[1])] ?? null;
        return $digest === null
            ? [404, [], 'manifest unknown']
            : [200, ['Content-Type' => 'application/vnd.oci.image.index.v1+json', 'Docker-Content-Digest' => $digest], ''];
    }

    /** A digest like the registry's, made from a short name: "sha256:" and 64 hex characters */
    public static function digest(string $name): string
    {
        return 'sha256:' . hash('sha256', $name);
    }

    /** Points a tag to an image, e.g. setDigest('main', FakeRegistry::digest('neu')). */
    public static function setDigest(string $tag, string $digest): void
    {
        file_put_contents(self::file(), json_encode([$tag => $digest] + self::digests()), LOCK_EX);
    }

    public static function setDown(bool $down): void
    {
        $down ? touch(self::downFile()) : @unlink(self::downFile());
    }

    public static function reset(): void
    {
        self::setDown(false);
        @unlink(self::file());
    }

    /** @return array<string, string> */
    private static function digests(): array
    {
        $digests = is_file(self::file()) ? json_decode((string) file_get_contents(self::file()), true) : [];
        return is_array($digests) ? array_filter($digests, 'is_string') : [];
    }

    private static function file(): string
    {
        return (getenv('FAKE_STATE_DIR') ?: sys_get_temp_dir()) . '/registry.json';
    }

    private static function downFile(): string
    {
        return (getenv('FAKE_STATE_DIR') ?: sys_get_temp_dir()) . '/registry-down';
    }
}
