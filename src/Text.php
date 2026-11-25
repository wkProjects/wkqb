<?php

declare(strict_types=1);

namespace Wkqb;

final class Text
{
    /**
     * The values without case-insensitive duplicates (the first one wins, keys are kept),
     * multibyte-safe: "Äpfel" and "äpfel" are duplicates.
     *
     * @template K of array-key
     * @param array<K, string> $values
     * @return array<K, string>
     */
    public static function uniqueCaseInsensitive(array $values): array
    {
        return array_intersect_key($values, array_unique(array_map(static fn (string $v): string => mb_strtolower($v, 'UTF-8'), $values)));
    }
}
