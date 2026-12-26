<?php

declare(strict_types=1);

namespace Wkqb\Tests\Unit\Bot;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Wkqb\Bot\BotPod;
use Wkqb\Bot\BotPodState;

final class BotPodTest extends TestCase
{
    private const NOW = '2026-11-25T12:00:00Z';

    /**
     * @param array<string, mixed> $status
     * @param array<string, mixed> $metadata
     */
    private static function pod(array $status, array $metadata = []): BotPod
    {
        return BotPod::fromArray(
            ['metadata' => $metadata + ['name' => 'wkqb-abc', 'creationTimestamp' => '2026-11-25T11:55:00Z'], 'status' => $status],
            new \DateTimeImmutable(self::NOW),
        );
    }

    /**
     * @param array<string, mixed> $terminated
     * @param array<string, mixed> $extra
     * @return array<string, mixed>
     */
    private static function failed(array $terminated, array $extra = []): array
    {
        return $extra + ['phase' => 'Failed', 'containerStatuses' => [['state' => ['terminated' => $terminated]]]];
    }

    /** @return iterable<string, array{array<string, mixed>, BotPodState, ?int, string}> */
    public static function states(): iterable
    {
        yield 'running' => [['phase' => 'Running'], BotPodState::Running, null, ''];
        yield 'pending, just created' => [['phase' => 'Pending'], BotPodState::Running, null, ''];
        yield 'unknown phase' => [['phase' => 'Unknown'], BotPodState::Running, null, ''];
        yield 'no status yet' => [[], BotPodState::Running, null, ''];
        yield 'crashed' => [self::failed(['exitCode' => 1, 'reason' => 'Error']), BotPodState::Crashed, 1, 'Error'];
        yield 'out of memory' => [self::failed(['exitCode' => 137, 'reason' => 'OOMKilled']), BotPodState::Crashed, 137, 'OOMKilled'];
        yield 'failed without container status' => [['phase' => 'Failed'], BotPodState::Crashed, null, 'Error'];
        yield 'exited' => [['phase' => 'Succeeded', 'containerStatuses' => [['state' => ['terminated' => ['exitCode' => 0, 'reason' => 'Completed']]]]], BotPodState::Exited, 0, 'Completed'];
        yield 'evicted' => [['phase' => 'Failed', 'reason' => 'Evicted'], BotPodState::Disrupted, null, 'Evicted'];
        yield 'node shutdown' => [['phase' => 'Failed', 'reason' => 'NodeShutdown'], BotPodState::Disrupted, null, 'NodeShutdown'];
        yield 'disruption condition' => [
            self::failed(['exitCode' => 143, 'reason' => 'Error'], ['conditions' => [['type' => 'DisruptionTarget', 'status' => 'True']]]),
            BotPodState::Disrupted, null, 'DisruptionTarget',
        ];
    }

    /** @param array<string, mixed> $status */
    #[DataProvider('states')]
    public function testState(array $status, BotPodState $state, ?int $exitCode, string $reason): void
    {
        $pod = self::pod($status);

        self::assertSame('wkqb-abc', $pod->name);
        self::assertSame($state, $pod->state);
        self::assertSame($exitCode, $pod->exitCode);
        self::assertSame($reason, $pod->reason);
    }

    public function testImageOfARunningPod(): void
    {
        $digest = 'sha256:' . str_repeat('ab', 32);
        foreach (["ghcr.io/wkprojects/wkqb@{$digest}", "docker-pullable://ghcr.io/wkprojects/wkqb@{$digest}"] as $imageId) {
            $pod = BotPod::fromArray([
                'metadata' => ['name' => 'wkqb-abc'],
                'spec' => ['containers' => [['name' => 'wkqb', 'image' => 'ghcr.io/wkprojects/wkqb:main']]],
                'status' => ['phase' => 'Running', 'containerStatuses' => [['imageID' => $imageId]]],
            ], new \DateTimeImmutable(self::NOW));

            self::assertSame('ghcr.io/wkprojects/wkqb:main', $pod->image, $imageId);
            self::assertSame($digest, $pod->imageDigest, $imageId);
        }
    }

    public function testNoImageDigestBeforeThePodRuns(): void
    {
        self::assertNull(self::pod(['phase' => 'Pending', 'containerStatuses' => [['imageID' => '']]])->imageDigest);
        self::assertNull(self::pod(['phase' => 'Running', 'containerStatuses' => [['imageID' => 'ghcr.io/wkprojects/wkqb:main']]])->imageDigest);
    }

    public function testBeingDeletedIsStopping(): void
    {
        self::assertSame(BotPodState::Stopping, self::pod(['phase' => 'Running'], ['deletionTimestamp' => '2026-11-25T11:59:00Z'])->state);
    }

    public function testPendingTooLongIsStuck(): void
    {
        $pod = self::pod(
            ['phase' => 'Pending', 'containerStatuses' => [['state' => ['waiting' => ['reason' => 'ImagePullBackOff']]]]],
            ['creationTimestamp' => '2026-11-25T11:50:00Z'],
        );

        self::assertSame(BotPodState::Stuck, $pod->state);
        self::assertSame('ImagePullBackOff', $pod->reason);
    }

    public function testStartedOnlyInPhaseRunning(): void
    {
        self::assertTrue(self::pod(['phase' => 'Running'])->started);
        self::assertFalse(self::pod(['phase' => 'Pending'])->started);
        self::assertFalse(self::pod(['phase' => 'Unknown'])->started);
    }

    public function testActiveStates(): void
    {
        self::assertTrue(BotPodState::Running->isActive());
        self::assertTrue(BotPodState::Stopping->isActive());
        self::assertFalse(BotPodState::Crashed->isActive());
        self::assertFalse(BotPodState::Disrupted->isActive());
    }
}
