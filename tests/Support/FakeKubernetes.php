<?php

declare(strict_types=1);

namespace Wkqb\Tests\Support;

/**
 * Fake Kubernetes API behind /__k8s (KUBE_API_ENDPOINT) for the calls of Wkqb\Kubernetes\Client:
 * list (with label selector)/get/create/replace/delete of Pods, Secrets and Deployments. The objects
 * are kept in a JSON file, so the test process can inspect and prepare them (e.g. a crashed pod).
 * Created pods are "Running"; deleting removes objects at once (no grace period).
 */
final class FakeKubernetes
{
    public const TOKEN = 'test-kube-token';

    private const KINDS = [
        'apis/apps/v1' => ['deployments' => 'Deployment'],
        'api/v1' => ['secrets' => 'Secret', 'pods' => 'Pod'],
    ];

    /**
     * @return array{int, string} status, JSON body
     */
    public static function handle(string $method, string $path, string $query, string $authorization, string $body): array
    {
        if (is_file(self::downFile())) {
            return self::status(503, 'the API is down (FakeKubernetes::setDown())');
        }
        parse_str($query, $params);
        $selector = [];
        $labelSelector = is_string($params['labelSelector'] ?? null) ? $params['labelSelector'] : '';
        foreach (array_filter(explode(',', $labelSelector)) as $requirement) {
            [$label, $value] = explode('=', $requirement, 2) + [1 => ''];
            $selector[$label] = $value;
        }
        if ($authorization !== 'Bearer ' . self::TOKEN) {
            return self::status(401, 'Unauthorized');
        }
        if (preg_match('#^/(apis/apps/v1|api/v1)/namespaces/([^/]+)/([a-z]+)(?:/([^/]+))?$#', $path, $m) !== 1
            || !isset(self::KINDS[$m[1]][$m[3]])) {
            return self::status(404, 'the server could not find the requested resource');
        }
        $kind = self::KINDS[$m[1]][$m[3]];
        $namespace = $m[2];
        $name = isset($m[4]) ? rawurldecode($m[4]) : null;

        return self::locked(function (array &$objects) use ($method, $kind, $namespace, $name, $body, $selector): array {
            $key = "{$kind}/{$namespace}/{$name}";
            switch (true) {
                case $method === 'GET' && $name === null:
                    $items = array_values(array_filter(
                        $objects,
                        static fn (array $object): bool => $object['kind'] === $kind
                            && $object['metadata']['namespace'] === $namespace
                            && array_intersect_assoc($selector, $object['metadata']['labels'] ?? []) === $selector,
                    ));
                    return [200, (string) json_encode(['kind' => "{$kind}List", 'items' => $items])];
                case $method === 'GET':
                    return isset($objects[$key]) ? [200, (string) json_encode($objects[$key])] : self::status(404, "\"{$name}\" not found");
                case $method === 'POST':
                    $object = json_decode($body, true);
                    $key = "{$kind}/{$namespace}/" . ($object['metadata']['name'] ?? '');
                    if (isset($objects[$key])) {
                        return self::status(409, 'already exists');
                    }
                    $objects[$key] = self::stored($object, $kind, $namespace);
                    return [201, (string) json_encode($objects[$key])];
                case $method === 'PUT':
                    if (!isset($objects[$key])) {
                        return self::status(404, "\"{$name}\" not found");
                    }
                    $object = json_decode($body, true);
                    if (($object['metadata']['resourceVersion'] ?? null) !== $objects[$key]['metadata']['resourceVersion']) {
                        return self::status(409, 'the object has been modified');
                    }
                    $objects[$key] = self::stored($object, $kind, $namespace);
                    return [200, (string) json_encode($objects[$key])];
                case $method === 'DELETE':
                    if (!isset($objects[$key])) {
                        return self::status(404, "\"{$name}\" not found");
                    }
                    unset($objects[$key]);
                    return self::status(200, 'deleted');
            }
            return self::status(405, 'method not allowed');
        });
    }

    /**
     * @return array<string, array<string, mixed>> all objects, keyed by "Kind/namespace/name"
     */
    public static function objects(): array
    {
        return self::locked(static fn (array &$objects): array => $objects);
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function object(string $kind, string $name, string $namespace = 'wkqb'): ?array
    {
        return self::objects()["{$kind}/{$namespace}/{$name}"] ?? null;
    }

    /**
     * Stores an object directly, e.g. a running or failing deployment.
     *
     * @param array<string, mixed> $object with kind, metadata.name and metadata.namespace
     */
    public static function put(array $object): void
    {
        self::locked(static function (array &$objects) use ($object): void {
            $kind = (string) $object['kind'];
            $namespace = (string) $object['metadata']['namespace'];
            $objects["{$kind}/{$namespace}/{$object['metadata']['name']}"] = self::stored($object, $kind, $namespace);
        });
    }

    /**
     * A Deployment of the bot as versions before the switch to pods created it, with its pod.
     */
    public static function putBotDeployment(string $botId): void
    {
        $labels = ['app' => 'wkqb', 'id' => $botId];
        self::put(['kind' => 'Deployment', 'metadata' => ['name' => "wkqb-{$botId}", 'namespace' => 'wkqb', 'labels' => $labels]]);
        self::put(['kind' => 'Pod', 'metadata' => ['name' => "wkqb-{$botId}-7d9f8b6c5-x2x4q", 'namespace' => 'wkqb', 'labels' => $labels]]);
    }

    /**
     * The bot's pod in the given state, e.g. a crashed one:
     * ['phase' => 'Failed', 'containerStatuses' => [['state' => ['terminated' => ['exitCode' => 1, 'reason' => 'Error']]]]]
     *
     * @param array<string, mixed> $status status of the Pod, "Running" if empty
     * @param array<string, mixed> $metadata more metadata, e.g. creationTimestamp or deletionTimestamp
     */
    public static function putBotPod(string $botId, array $status = [], array $metadata = []): void
    {
        self::put([
            'kind' => 'Pod',
            'metadata' => $metadata + ['name' => "wkqb-{$botId}", 'namespace' => 'wkqb', 'labels' => ['app' => 'wkqb', 'id' => $botId]],
            'status' => $status === [] ? null : $status,
        ]);
    }

    /**
     * The bot's pod, running with an image of ghcr.io/wkprojects/wkqb:<tag> that was <digest> when it was pulled.
     */
    public static function putRunningBotPod(string $botId, string $tag, string $digest): void
    {
        self::put([
            'kind' => 'Pod',
            'metadata' => ['name' => "wkqb-{$botId}", 'namespace' => 'wkqb', 'labels' => ['app' => 'wkqb', 'id' => $botId]],
            'spec' => ['containers' => [['name' => 'wkqb', 'image' => "ghcr.io/wkprojects/wkqb:{$tag}"]]],
            'status' => ['phase' => 'Running', 'containerStatuses' => [[
                'image' => "ghcr.io/wkprojects/wkqb:{$tag}",
                'imageID' => "ghcr.io/wkprojects/wkqb@{$digest}",
            ]]],
        ]);
    }

    /** Removes an object, e.g. the pod of a Deployment once it terminated. */
    public static function remove(string $kind, string $name, string $namespace = 'wkqb'): void
    {
        self::locked(static function (array &$objects) use ($kind, $name, $namespace): void {
            unset($objects["{$kind}/{$namespace}/{$name}"]);
        });
    }

    /** @return list<string> names of the stored objects of a kind */
    public static function names(string $kind): array
    {
        return array_values(array_map(
            static fn (array $object): string => (string) $object['metadata']['name'],
            array_filter(self::objects(), static fn (array $object): bool => $object['kind'] === $kind),
        ));
    }

    /** Lets every request fail with 503, like an unreachable cluster. */
    public static function setDown(bool $down): void
    {
        $down ? touch(self::downFile()) : @unlink(self::downFile());
    }

    public static function reset(): void
    {
        self::setDown(false);
        @unlink(self::file());
    }

    /**
     * @param array<string, mixed> $object
     * @return array<string, mixed>
     */
    private static function stored(array $object, string $kind, string $namespace): array
    {
        static $version = 0;
        $object['kind'] = $kind;
        $object['metadata']['namespace'] = $namespace;
        $object['metadata']['resourceVersion'] = (string) (hrtime(true) + ++$version);
        $object['metadata']['creationTimestamp'] ??= gmdate('Y-m-d\TH:i:s\Z');
        if ($kind === 'Pod' && ($object['status'] ?? null) === null) {
            $object['status'] = ['phase' => 'Running'];
        }
        return $object;
    }

    /**
     * Runs $change on the stored objects while holding a lock; changes are saved.
     *
     * @template T
     * @param callable(array<string, array<string, mixed>>&): T $change
     * @return T
     */
    private static function locked(callable $change): mixed
    {
        $handle = fopen(self::file(), 'c+');
        if ($handle === false) {
            throw new \RuntimeException('Cannot open the fake Kubernetes state');
        }
        try {
            flock($handle, LOCK_EX);
            $objects = json_decode((string) stream_get_contents($handle), true);
            $objects = is_array($objects) ? $objects : [];
            $result = $change($objects);
            ftruncate($handle, 0);
            rewind($handle);
            fwrite($handle, (string) json_encode($objects));
            return $result;
        } finally {
            fclose($handle);
        }
    }

    /** @return array{int, string} */
    private static function status(int $code, string $message): array
    {
        return [$code, (string) json_encode(['kind' => 'Status', 'status' => $code < 400 ? 'Success' : 'Failure', 'message' => $message, 'code' => $code])];
    }

    private static function downFile(): string
    {
        return (getenv('FAKE_STATE_DIR') ?: sys_get_temp_dir()) . '/kubernetes-down';
    }

    private static function file(): string
    {
        return (getenv('FAKE_STATE_DIR') ?: sys_get_temp_dir()) . '/kubernetes.json';
    }
}
