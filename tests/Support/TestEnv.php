<?php

declare(strict_types=1);

namespace Wkqb\Tests\Support;

/** Test database settings: TEST_DB_* (CI), defaulting to the DDEV database container. */
final class TestEnv
{
    /** @return array{host: string, port: int, user: string, pass: string, name: string} */
    public static function database(): array
    {
        $name = getenv('TEST_DB_NAME') ?: 'wkqb_test';
        if (!str_ends_with($name, '_test')) {
            throw new \RuntimeException("TEST_DB_NAME must end with _test, got '{$name}' (the tests drop and recreate it)");
        }
        return [
            'host' => getenv('TEST_DB_HOST') ?: 'db',
            'port' => (int) (getenv('TEST_DB_PORT') ?: 3306),
            'user' => getenv('TEST_DB_USER') ?: 'root',
            'pass' => getenv('TEST_DB_PASS') ?: 'root',
            'name' => $name,
        ];
    }
}
