<?php

declare(strict_types=1);

namespace Wkqb\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Wkqb\BaseUrl;

final class BaseUrlTest extends TestCase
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

    public function testFallback(): void
    {
        self::assertSame('http://localhost', BaseUrl::fromEnvironment([], []));
    }

    public function testCoolifyUrlUsesFirstEntryOfCommaList(): void
    {
        putenv('COOLIFY_URL=https://wkqb.de, https://www.wkqb.de');

        self::assertSame('https://wkqb.de', BaseUrl::fromEnvironment([], []));
    }

    public function testTrailingSlashIsRemoved(): void
    {
        putenv('COOLIFY_URL=https://wkqb.de/');

        self::assertSame('https://wkqb.de', BaseUrl::fromEnvironment([], []));
    }

    public function testCoolifyWinsOverDdev(): void
    {
        putenv('COOLIFY_URL=https://wkqb.de');
        putenv('DDEV_PRIMARY_URL=https://wkqb.ddev.site');

        self::assertSame('https://wkqb.de', BaseUrl::fromEnvironment([], []));
    }

    public function testDdevPrimaryUrl(): void
    {
        putenv('DDEV_PRIMARY_URL=https://wkqb.ddev.site');

        self::assertSame('https://wkqb.ddev.site', BaseUrl::fromEnvironment([], []));
    }

    public function testFallsBackToServerAndEnvArrays(): void
    {
        self::assertSame('https://a.example', BaseUrl::fromEnvironment(['COOLIFY_URL' => 'https://a.example/'], []));
        self::assertSame('https://b.example', BaseUrl::fromEnvironment([], ['COOLIFY_URL' => 'https://b.example']));
        self::assertSame('https://a.example', BaseUrl::fromEnvironment(['COOLIFY_URL' => 'https://a.example'], ['COOLIFY_URL' => 'https://b.example']));
    }

    public function testRealEnvironmentWinsOverArrays(): void
    {
        putenv('COOLIFY_URL=https://real.example');

        self::assertSame('https://real.example', BaseUrl::fromEnvironment(['COOLIFY_URL' => 'https://server.example'], []));
    }

    public function testEmptyValueFallsThroughToNextSource(): void
    {
        putenv('COOLIFY_URL=');
        putenv('DDEV_PRIMARY_URL=https://wkqb.ddev.site');

        self::assertSame('https://wkqb.ddev.site', BaseUrl::fromEnvironment([], []));
    }

    public function testRequestHeadersAreIgnored(): void
    {
        self::assertSame('http://localhost', BaseUrl::fromEnvironment(['HTTP_HOST' => 'evil.example', 'HTTP_X_FORWARDED_HOST' => 'evil.example'], []));
    }
}
