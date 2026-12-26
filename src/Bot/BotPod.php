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
     * @param string   $image       the image of the spec, e.g. "ghcr.io/wkprojects/wkqb:main"
     * @param ?string  $imageDigest what that image was when the pod pulled it, e.g. "sha256:6ebb…" (only once it runs)
     * @param bool     $started     whether the cluster reports it as running; false while it is still starting
     */
    public function __construct(
        public string $name,
        public BotPodState $state,
        public ?int $exitCode = null,
        public string $reason = '',
        public string $image = '',
        public ?string $imageDigest = null,
        public bool $started = false,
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
            case 'Running':
                return new self($name, BotPodState::Running, image: self::image($pod), imageDigest: self::imageDigest($status), started: true);
            default:   // "Unknown": the node can't be reached
                return new self($name, BotPodState::Running);
        }
    }

    /** @param array<mixed> $pod */
    private static function image(array $pod): string
    {
        $containers = is_array($pod['spec']['containers'] ?? null) ? $pod['spec']['containers'] : [];
        $image = is_array($containers[0] ?? null) ? ($containers[0]['image'] ?? '') : '';
        return is_string($image) ? $image : '';
    }

    /**
     * The digest from the container's imageID: "ghcr.io/wkprojects/wkqb@sha256:…" (containerd) or
     * "docker-pullable://ghcr.io/wkprojects/wkqb@sha256:…" (Docker, e.g. minikube).
     *
     * @param array<mixed> $status
     */
    private static function imageDigest(array $status): ?string
    {
        $containers = is_array($status['containerStatuses'] ?? null) ? $status['containerStatuses'] : [];
        $imageId = is_array($containers[0] ?? null) ? ($containers[0]['imageID'] ?? '') : '';
        if (!is_string($imageId) || preg_match('/@(sha256:[0-9a-f]{64})$/', $imageId, $m) !== 1) {
            return null;
        }
        return $m[1];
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
