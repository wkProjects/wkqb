<?php

declare(strict_types=1);

namespace Wkqb\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Wkqb\Captcha;
use WkProjects\WebCore\Database;

final class CaptchaTest extends TestCase
{
    use ClockSensitiveTrait;

    public function testChallengeCanBeSolvedForTenMinutes(): void
    {
        $now = self::mockTime('2026-12-07 12:00:00')->now()->getTimestamp();
        // creating a challenge doesn't touch the database (which connects on the first query)
        $challenge = json_decode((new Captcha(Database::fromEnv([]), 'test-key'))->challenge(), true);

        $this->assertIsArray($challenge);
        $this->assertSame($now + 10 * 60, $challenge['parameters']['expiresAt'] ?? null);
    }
}
