<?php

declare(strict_types=1);

namespace Wkqb\Bot;

/**
 * State of a bot's pod, read from the Pod object of the Kubernetes API.
 */
final readonly class BotPod
{
    /** A pod still pending after this long counts as stuck */
    public const START_TIMEOUT = 'PT10M';

    /** status.reason of pods the cluster ended */
    private const DISRUPTION_REASONS = ['Evicted', 'NodeLost', 'NodeShutdown', 'Shutdown', 'Terminated', 'Preempting'];

    /**
     * @param string   $name     name of the Pod
     * @param string   $reason   e.g. "Error", "OOMKilled", "Evicted", "ImagePullBackOff"
     */
    public function __construct(
        public string $name,
        public BotPodState $state,
        public ?int $exitCode = null,
        public string $reason = '',
    ) {
    }

    /**
     * @param array<string, mixed> $pod a Pod object of the Kubernetes API
     */
    public static function fromArray(array $pod, \DateTimeImmutable $now): self
    {
        $metadata = is_array($pod['metadata'] ?? null) ? $pod['metadata'] : [];
        $status = is_array($pod['status'] ?? null) ? $pod['status'] : [];
        $name = (string) ($metadata['name'] ?? '');

        if (($metadata['deletionTimestamp'] ?? null) !== null) {
            return new self($name, BotPodState::Stopping);
        }

        $terminated = self::containerState($status, 'terminated');
        switch ($status['phase'] ?? 'Pending') {
            case 'Pending':
                $created = self::time($metadata['creationTimestamp'] ?? null) ?? $now;
                if ($created->add(new \DateInterval(self::START_TIMEOUT)) <= $now) {
                    $waiting = self::containerState($status, 'waiting');
                    return new self($name, BotPodState::Stuck, null, (string) ($waiting['reason'] ?? 'Pending'));
                }
                return new self($name, BotPodState::Running);
            case 'Succeeded':
                return new self($name, BotPodState::Exited, 0, (string) ($terminated['reason'] ?? 'Completed'));
            case 'Failed':
                $reason = (string) ($status['reason'] ?? '');
                if (in_array($reason, self::DISRUPTION_REASONS, true) || self::hasDisruptionCondition($status)) {
                    return new self($name, BotPodState::Disrupted, null, $reason !== '' ? $reason : 'DisruptionTarget');
                }
                $exitCode = isset($terminated['exitCode']) && is_numeric($terminated['exitCode']) ? (int) $terminated['exitCode'] : null;
                return new self($name, BotPodState::Crashed, $exitCode, (string) ($terminated['reason'] ?? ($reason !== '' ? $reason : 'Error')));
            default:
                return new self($name, BotPodState::Running);
        }
    }

    /**
     * The state of the (only) container, e.g. ['exitCode' => 1, 'reason' => 'Error'] for "terminated".
     *
     * @param array<mixed> $status
     * @return array<mixed>
     */
    private static function containerState(array $status, string $state): array
    {
        $containers = is_array($status['containerStatuses'] ?? null) ? $status['containerStatuses'] : [];
        $container = is_array($containers[0] ?? null) ? $containers[0] : [];
        $value = $container['state'][$state] ?? null;
        return is_array($value) ? $value : [];
    }

    /** @param array<mixed> $status */
    private static function hasDisruptionCondition(array $status): bool
    {
        foreach (is_array($status['conditions'] ?? null) ? $status['conditions'] : [] as $condition) {
            if (is_array($condition) && ($condition['type'] ?? '') === 'DisruptionTarget' && ($condition['status'] ?? '') === 'True') {
                return true;
            }
        }
        return false;
    }

    private static function time(mixed $value): ?\DateTimeImmutable
    {
        if (!is_string($value)) {
            return null;
        }
        try {
            return new \DateTimeImmutable($value);
        } catch (\Exception) {
            return null;
        }
    }
}
