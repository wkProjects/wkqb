<?php

declare(strict_types=1);

namespace Wkqb\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Wkqb\App;
use Wkqb\Tests\Support\WebServer;

final class AppTest extends TestCase
{
    public function testNoCurrentUserOnTheCommandLine(): void
    {
        $app = App::fromEnvironment([
            'SODIUM_KEY' => WebServer::SODIUM_KEY,
            'COOLIFY_URL' => 'https://wkqb.example.org',
        ], [], dirname(__DIR__, 2));

        self::assertNull($app->user());
    }
}
