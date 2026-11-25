<?php

declare(strict_types=1);

namespace Wkqb\Bot;

/**
 * Encrypts the chat password (and session id) of the bots for the database, with the key SODIUM_KEY
 * (base64 of 32 bytes). Stored as base64 of nonce and ciphertext (b_sodium_nonce, b_sodium_pw), the
 * format the web interface always used.
 */
final readonly class BotSecrets
{
    public function __construct(private string $key)
    {
        if (strlen($key) !== SODIUM_CRYPTO_STREAM_KEYBYTES) {
            throw new \InvalidArgumentException('SODIUM_KEY must be base64 of ' . SODIUM_CRYPTO_STREAM_KEYBYTES . ' bytes');
        }
    }

    /** @param array<string, mixed> $env $_ENV */
    public static function fromEnv(array $env): self
    {
        return new self((string) base64_decode((string) ($env['SODIUM_KEY'] ?? ''), true));
    }

    /** @return array{nonce: string, password: string} base64 */
    public function encrypt(string $value): array
    {
        $nonce = random_bytes(SODIUM_CRYPTO_STREAM_NONCEBYTES);
        return [
            'nonce' => base64_encode($nonce),
            'password' => base64_encode(sodium_crypto_stream_xor($value, $nonce, $this->key)),
        ];
    }

    public function decrypt(string $nonce, string $encrypted): string
    {
        return sodium_crypto_stream_xor((string) base64_decode($encrypted), (string) base64_decode($nonce), $this->key);
    }
}
