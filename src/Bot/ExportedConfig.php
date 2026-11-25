<?php

declare(strict_types=1);

namespace Wkqb\Bot;

final readonly class ExportedConfig
{
    /**
     * @param array<string, mixed> $config   the config in the format the bot expects
     * @param list<string>         $warnings entries that were left out, for the bot's log (German)
     */
    public function __construct(
        public array $config,
        public array $warnings,
    ) {
    }

    public function toJson(): string
    {
        return json_encode(
            $this->config,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
                | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR,
        );
    }
}
