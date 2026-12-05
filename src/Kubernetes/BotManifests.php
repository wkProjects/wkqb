<?php

declare(strict_types=1);

namespace Wkqb\Kubernetes;

/**
 * The Secret (chat credentials, config URL) and Pod of a bot.
 * Built as arrays instead of YAML templates, so names and passwords can't break the markup.
 */
final class BotManifests
{
    public const KUBERNETES_NAMESPACE = 'wkqb';
    /** The bot image's repository on ghcr.io (Wkqb\Kubernetes\ImageRegistry) */
    public const REPOSITORY = 'wkprojects/wkqb';
    private const IMAGE = 'ghcr.io/' . self::REPOSITORY . ':';

    public static function name(string $botId): string
    {
        return 'wkqb-' . $botId;
    }

    /**
     * @param string $server    the server number, 1-4
     * @param string $configUrl base URL of the web interface, without trailing slash
     * @return array<string, mixed>
     */
    public static function secret(string $botId, string $server, string $chat, string $username, string $password, string $configUrl): array
    {
        $data = [
            'WK_CHATURL' => "https://server{$server}.webkicks.de/{$chat}/",
            'WK_PASSWORD' => $password,
            'WK_USERNAME' => $username,
            'WKQB_CONFIG_URL' => rtrim($configUrl, '/') . '/api/config.php?b_id=' . rawurlencode($botId),
        ];
        return [
            'apiVersion' => 'v1',
            'kind' => 'Secret',
            'type' => 'Opaque',
            'metadata' => [
                'name' => self::name($botId),
                'namespace' => self::KUBERNETES_NAMESPACE,
                'labels' => self::labels($botId, $server, $chat, $username),
            ],
            'data' => array_map('base64_encode', $data),
        ];
    }

    /**
     * The bot runs as a bare Pod that is never restarted by Kubernetes: a crash leaves it in phase
     * "Failed", and the cron job (Wkqb\Bot\BotController::supervise()) decides about a restart.
     *
     * The Pod meets the "restricted" Pod Security Standard, which the namespace enforces
     * (kubernetes/manifests.yaml): the bot only talks to Webkicks and the web interface, so it needs
     * no privileges, no writable file system and no access to the Kubernetes API.
     *
     * @param string $server the server number, 1-4
     * @return array<string, mixed>
     */
    public static function pod(string $botId, string $server, string $chat, string $username, string $image, bool $debug): array
    {
        return [
            'apiVersion' => 'v1',
            'kind' => 'Pod',
            'metadata' => [
                'name' => self::name($botId),
                'namespace' => self::KUBERNETES_NAMESPACE,
                'labels' => self::labels($botId, $server, $chat, $username),
            ],
            'spec' => [
                'restartPolicy' => 'Never',
                // no token of the namespace's default ServiceAccount in the pod
                'automountServiceAccountToken' => false,
                // no *_SERVICE_HOST/_PORT variables of the other services in the namespace
                'enableServiceLinks' => false,
                'securityContext' => [
                    'runAsNonRoot' => true,
                    // the image's user "nobody" (Alpine); numeric, because the kubelet can only check a
                    // numeric user for runAsNonRoot
                    'runAsUser' => 65534,
                    'runAsGroup' => 65534,
                    'seccompProfile' => ['type' => 'RuntimeDefault'],
                ],
                'containers' => [[
                    'name' => 'wkqb',
                    'image' => $image,
                    'imagePullPolicy' => 'Always',
                    'envFrom' => [['secretRef' => ['name' => self::name($botId)]]],
                    'env' => [
                        ['name' => 'LOGLEVEL', 'value' => $debug ? 'DEBUG' : 'INFO'],
                        ['name' => 'TZ', 'value' => 'Europe/Berlin'],
                    ],
                    // the bots are idle almost all the time, but Python's start needs CPU: ~1.5 s with 500m, ~10 s with 75m
                    'resources' => [
                        'limits' => ['cpu' => '500m', 'memory' => '64M'],
                        'requests' => ['cpu' => '5m', 'memory' => '32M'],
                    ],
                    'securityContext' => [
                        'allowPrivilegeEscalation' => false,
                        'capabilities' => ['drop' => ['ALL']],
                        // the bot writes no files (the bytecode is compiled into the image)
                        'readOnlyRootFilesystem' => true,
                    ],
                ]],
            ],
        ];
    }

    /**
     * Labels selecting all pods of a bot, including those of the Deployments used before.
     *
     * @return array{app: string, id: string}
     */
    public static function selector(string $botId): array
    {
        return ['app' => 'wkqb', 'id' => self::labelValue($botId)];
    }

    /**
     * Image of a bot: ghcr.io/wkprojects/wkqb with the configured branch as tag (default main).
     */
    public static function image(?string $branch): string
    {
        $branch = trim((string) $branch);
        // a Docker tag: letters, digits, _ . - and at most 128 characters
        if (preg_match('/^[A-Za-z0-9_][A-Za-z0-9_.-]{0,127}$/', $branch) !== 1) {
            $branch = 'main';
        }
        return self::IMAGE . $branch;
    }

    /**
     * The tag of an image of image(), null for any other image.
     */
    public static function tag(string $image): ?string
    {
        $tag = str_starts_with($image, self::IMAGE) ? substr($image, strlen(self::IMAGE)) : '';
        return $tag !== '' ? $tag : null;
    }

    /**
     * @return array{app: string, id: string, server: string, chat: string, user: string}
     */
    private static function labels(string $botId, string $server, string $chat, string $username): array
    {
        return [
            'app' => 'wkqb',
            'id' => self::labelValue($botId),
            'server' => self::labelValue('server' . $server),
            'chat' => self::labelValue($chat),
            'user' => self::labelValue($username),
        ];
    }

    /**
     * Label values may only contain letters, digits, "-", "_" and "." (at most 63, starting and
     * ending with a letter or digit). Bot and chat names can contain more, e.g. umlauts; the
     * labels are informational only, so other characters are replaced.
     */
    private static function labelValue(string $value): string
    {
        $value = (string) preg_replace('/[^A-Za-z0-9_.-]/', '_', $value);
        $value = substr($value, 0, 63);
        return trim($value, '_.-');
    }
}
