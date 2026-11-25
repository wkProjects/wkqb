<?php

declare(strict_types=1);

namespace Wkqb;

use Symfony\Component\Mailer\Mailer;
use Symfony\Component\Mailer\Transport;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

/** Text mails from system@wkqb.de, sent via MAILER_DSN (Symfony Mailer). */
final readonly class Mail
{
    public function __construct(private string $dsn)
    {
    }

    /** @param array<string, mixed> $env $_ENV */
    public static function fromEnv(array $env): self
    {
        return new self((string) ($env['MAILER_DSN'] ?? ''));
    }

    /** @return bool false if the mail could not be sent (logged) */
    public function send(string $to, string $subject, string $text): bool
    {
        try {
            (new Mailer(Transport::fromDsn($this->dsn)))->send(
                (new Email())->from(new Address('system@wkqb.de', 'wkQB'))->to($to)->subject($subject)->text($text),
            );
            return true;
        } catch (\Throwable $e) {
            error_log('Mail: ' . $e->getMessage());
            return false;
        }
    }
}
