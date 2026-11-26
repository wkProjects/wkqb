<?php

declare(strict_types=1);

namespace Wkqb\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Wkqb\Url;

final class UrlTest extends TestCase
{
    /** @var array<string, string|false> */
    private array $saved = [];

    protected function setUp(): void
    {
        foreach (['COOLIFY_URL', 'DDEV_PRIMARY_URL'] as $name) {
            $this->saved[$name] = getenv($name);
            putenv($name);
        }
    }

    protected function tearDown(): void
    {
        foreach ($this->saved as $name => $value) {
            putenv($value === false ? $name : "{$name}={$value}");
        }
    }

    public function testNullIfNotConfigured(): void
    {
        self::assertNull(Url::site([], []));
    }

    public function testCoolifyUrlUsesFirstEntryOfCommaList(): void
    {
        putenv('COOLIFY_URL=https://wkqb.de, https://www.wkqb.de');

        self::assertSame('https://wkqb.de', Url::site([], []));
    }

    public function testTrailingSlashIsRemoved(): void
    {
        putenv('COOLIFY_URL=https://wkqb.de/');

        self::assertSame('https://wkqb.de', Url::site([], []));
    }

    public function testCoolifyWinsOverDdev(): void
    {
        putenv('COOLIFY_URL=https://wkqb.de');
        putenv('DDEV_PRIMARY_URL=https://wkqb.ddev.site');

        self::assertSame('https://wkqb.de', Url::site([], []));
    }

    public function testDdevPrimaryUrl(): void
    {
        putenv('DDEV_PRIMARY_URL=https://wkqb.ddev.site');

        self::assertSame('https://wkqb.ddev.site', Url::site([], []));
    }

    public function testFallsBackToEnvAndServerArrays(): void
    {
        self::assertSame('https://a.example', Url::site([], ['COOLIFY_URL' => 'https://a.example/']));
        self::assertSame('https://b.example', Url::site(['COOLIFY_URL' => 'https://b.example'], []));
        self::assertSame('https://b.example', Url::site(['COOLIFY_URL' => 'https://b.example'], ['COOLIFY_URL' => 'https://a.example']), '$_ENV first');
    }

    public function testRealEnvironmentWinsOverArrays(): void
    {
        putenv('COOLIFY_URL=https://real.example');

        self::assertSame('https://real.example', Url::site([], ['COOLIFY_URL' => 'https://server.example']));
    }

    public function testEmptyValueFallsThroughToNextSource(): void
    {
        putenv('COOLIFY_URL=');
        putenv('DDEV_PRIMARY_URL=https://wkqb.ddev.site');

        self::assertSame('https://wkqb.ddev.site', Url::site([], []));
    }

    public function testRequestHeadersAreIgnored(): void
    {
        self::assertNull(Url::site([], ['HTTP_HOST' => 'evil.example', 'HTTP_X_FORWARDED_HOST' => 'evil.example']));
    }
}
