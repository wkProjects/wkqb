<?php

declare(strict_types=1);

namespace Wkqb\Kubernetes;

use GuzzleHttp\Client as HttpClient;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\GuzzleException;

/**
 * Asks the container registry which image a tag points to right now, so pods still running an older one can be
 * replaced (Wkqb\Bot\BotController::updateImages()). Anonymous, as the cluster pulls the public bot image too:
 * a pull token from /token (ghcr.io), then the digest of the tag's manifest. That is the digest Kubernetes reports
 * in the pod's imageID (checked in minikube: both are the digest of the OCI index).
 */
final class ImageRegistry
{
    public const URL = 'https://ghcr.io';

    private const MANIFEST_TYPES = [
        'application/vnd.oci.image.index.v1+json',
        'application/vnd.docker.distribution.manifest.list.v2+json',
        'application/vnd.oci.image.manifest.v1+json',
        'application/vnd.docker.distribution.manifest.v2+json',
    ];

    public function __construct(
        private readonly ClientInterface $http,
        private readonly string $url = self::URL,
    ) {
    }

    /**
     * @param array<string, mixed> $env $_ENV: BOT_REGISTRY_URL (only set by the tests)
     */
    public static function fromEnv(array $env): self
    {
        $url = rtrim((string) ($env['BOT_REGISTRY_URL'] ?? ''), '/');
        return new self(new HttpClient(['timeout' => 10, 'connect_timeout' => 5]), $url !== '' ? $url : self::URL);
    }

    /**
     * @param string $repository e.g. "wkprojects/wkqb"
     * @return string e.g. "sha256:6ebb3c…"
     *
     * @throws \RuntimeException if the registry can't be asked or doesn't know the tag
     */
    public function digest(string $repository, string $tag): string
    {
        try {
            $response = $this->http->request('GET', "{$this->url}/token", ['query' => ['scope' => "repository:{$repository}:pull"]]);
            $answer = json_decode((string) $response->getBody(), true);
            $token = is_array($answer) ? ($answer['token'] ?? null) : null;
            if (!is_string($token) || $token === '') {
                throw new \RuntimeException('no token in the answer of /token');
            }
            $response = $this->http->request('HEAD', "{$this->url}/v2/{$repository}/manifests/" . rawurlencode($tag), [
                'headers' => ['Authorization' => "Bearer {$token}", 'Accept' => implode(', ', self::MANIFEST_TYPES)],
            ]);
        } catch (GuzzleException $e) {
            throw new \RuntimeException($e->getMessage(), 0, $e);
        }
        $digest = $response->getHeaderLine('Docker-Content-Digest');
        if (preg_match('/^sha256:[0-9a-f]{64}$/', $digest) !== 1) {
            throw new \RuntimeException("unexpected digest '{$digest}'");
        }
        return $digest;
    }
}
