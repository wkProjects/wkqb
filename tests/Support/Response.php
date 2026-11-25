<?php

declare(strict_types=1);

namespace Wkqb\Tests\Support;

final readonly class Response
{
    /** @param array<string, list<string>> $headers lower-case names */
    public function __construct(
        public int $status,
        public array $headers,
        public string $body,
    ) {
    }

    public function header(string $name): ?string
    {
        return $this->headers[strtolower($name)][0] ?? null;
    }
}
