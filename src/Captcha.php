<?php

declare(strict_types=1);

namespace Wkqb;

use AltchaOrg\Altcha\Algorithm\Pbkdf2;
use AltchaOrg\Altcha\Altcha;
use AltchaOrg\Altcha\CreateChallengeOptions;
use AltchaOrg\Altcha\VerifySolutionOptions;
use WkProjects\WebCore\Database;

use function Symfony\Component\Clock\now;

/**
 * The ALTCHA proof of work in front of the registration (and with it, in front of the requests to Webkicks
 * it makes): the widget (web/js/altcha) fetches a challenge from /register/challenge, the browser solves it
 * and sends the solution with the form as "altcha". Nothing goes to a third party; the challenge is signed
 * with ALTCHA_HMAC_KEY, so only challenges of this site verify. Each solution is accepted once.
 */
final class Captcha
{
    /** PBKDF2 iterations per attempt, and how many attempts the solution takes: about 15 million iterations in total */
    private const COST = 2000;
    private const MIN_COUNTER = 5000;
    private const MAX_COUNTER = 10000;
    /** How long a challenge can be solved and sent */
    private const LIFETIME = 10 * 60;

    public function __construct(private readonly Database $db, private readonly string $key)
    {
    }

    /** @param array<string, mixed> $env $_ENV */
    public static function fromEnv(Database $db, array $env): self
    {
        return new self($db, (string) ($env['ALTCHA_HMAC_KEY'] ?? ''));
    }

    /** A new challenge for the widget, as JSON */
    public function challenge(): string
    {
        $challenge = $this->altcha()->createChallenge(new CreateChallengeOptions(
            algorithm: new Pbkdf2(),
            cost: self::COST,
            counter: random_int(self::MIN_COUNTER, self::MAX_COUNTER),
            expiresAt: now()->getTimestamp() + self::LIFETIME,
        ));
        return $challenge->toJson();
    }

    /**
     * Whether $payload (the form field "altcha") solves a challenge of this site that hasn't expired and
     * hasn't been used before. A valid solution is used up by this call.
     */
    public function verify(string $payload): bool
    {
        if ($payload === '') {
            return false;
        }
        try {
            $options = new VerifySolutionOptions(algorithm: new Pbkdf2(), payload: $payload);
            if (!$this->altcha()->verifySolution($options)->verified) {
                return false;
            }
        } catch (\InvalidArgumentException | \ValueError) {
            return false;   // not a payload at all
        }
        $challenge = $options->payload->challenge;
        if ($challenge->signature === null || $challenge->parameters->expiresAt === null) {
            return false;   // ours always have both
        }
        $this->db->query('DELETE FROM `captcha_used` WHERE `expires` < ?', [now()->getTimestamp()]);
        // The signature identifies the challenge; INSERT IGNORE writes nothing if it was used already
        $stored = $this->db->query(
            'INSERT IGNORE INTO `captcha_used` (`signature`, `expires`) VALUES (?, ?)',
            [$challenge->signature, (int) ceil($challenge->parameters->expiresAt)],
        )->rowCount();
        return $stored === 1;
    }

    private function altcha(): Altcha
    {
        if ($this->key === '') {
            throw new \RuntimeException('ALTCHA_HMAC_KEY is not set');
        }
        return new Altcha(hmacSignatureSecret: $this->key);
    }
}
