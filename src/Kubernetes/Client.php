<?php

declare(strict_types=1);

namespace Wkqb\Kubernetes;

use GuzzleHttp\Client as HttpClient;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Exception\RequestException;

/**
 * The few calls to the Kubernetes API the web interface needs: list, get, create, replace
 * and delete Pods, Secrets and (for the migration from Deployments) Deployments in one namespace.
 *
 * Needs the RBAC verbs get, list, create, update and delete (see .ddev/minikube-rbac.yaml).
 */
final class Client
{
    private const PATHS = [
        'Deployment' => '/apis/apps/v1/namespaces/%s/deployments',
        'Pod' => '/api/v1/namespaces/%s/pods',
        'Secret' => '/api/v1/namespaces/%s/secrets',
    ];

    public function __construct(
        private readonly ClientInterface $http,
        private readonly string $endpoint,
        private readonly string $token,
        private readonly string $namespace = 'wkqb',
    ) {
    }

    /**
     * @param array<string, mixed> $env         $_ENV: KUBE_API_ENDPOINT, KUBE_API_TOKEN, KUBE_CA_CERT
     * @param string               $projectRoot KUBE_CA_CERT is relative to it
     */
    public static function fromEnv(array $env, string $projectRoot): self
    {
        $caCert = (string) ($env['KUBE_CA_CERT'] ?? '');
        $http = new HttpClient([
            'timeout' => 10,
            'connect_timeout' => 5,
            // the cluster's own CA; without one, the system CAs are used
            'verify' => $caCert !== '' ? $projectRoot . '/' . $caCert : true,
        ]);
        return new self($http, (string) ($env['KUBE_API_ENDPOINT'] ?? ''), (string) ($env['KUBE_API_TOKEN'] ?? ''));
    }

    /**
     * @param array<string, string> $labels only objects with all these labels
     * @return list<array<string, mixed>>
     */
    public function list(string $kind, array $labels = []): array
    {
        $path = $this->path($kind);
        if ($labels !== []) {
            $selector = implode(',', array_map(
                static fn (string $key, string $value): string => "{$key}={$value}",
                array_keys($labels),
                $labels,
            ));
            $path .= '?labelSelector=' . rawurlencode($selector);
        }
        $items = $this->request('GET', $path)['items'] ?? [];
        return is_array($items) ? array_values(array_filter($items, 'is_array')) : [];
    }

    /**
     * @return array<string, mixed>|null null if there is no such object
     */
    public function get(string $kind, string $name): ?array
    {
        return $this->request('GET', $this->path($kind, $name), allowNotFound: true);
    }

    /**
     * @param array<string, mixed> $manifest with kind
     */
    public function create(array $manifest): void
    {
        $this->request('POST', $this->path((string) ($manifest['kind'] ?? '')), $manifest);
    }

    /**
     * Creates the object, or replaces it if it exists (not for Pods, whose spec can't change).
     *
     * @param array<string, mixed> $manifest with kind and metadata.name
     */
    public function apply(array $manifest): void
    {
        $kind = (string) ($manifest['kind'] ?? '');
        $name = (string) ($manifest['metadata']['name'] ?? '');
        $existing = $this->get($kind, $name);
        if ($existing === null) {
            $this->request('POST', $this->path($kind), $manifest);
            return;
        }
        // optimistic locking: fails if someone else changed the object in between
        $manifest['metadata']['resourceVersion'] = $existing['metadata']['resourceVersion'] ?? null;
        $this->request('PUT', $this->path($kind, $name), $manifest);
    }

    /**
     * @param int|null $gracePeriodSeconds 0 removes a Pod at once (only for Pods that already ended)
     * @return bool false if there was no such object
     */
    public function delete(string $kind, string $name, ?int $gracePeriodSeconds = null): bool
    {
        $body = $gracePeriodSeconds === null ? null
            : ['kind' => 'DeleteOptions', 'apiVersion' => 'v1', 'gracePeriodSeconds' => $gracePeriodSeconds];
        return $this->request('DELETE', $this->path($kind, $name), $body, allowNotFound: true) !== null;
    }

    private function path(string $kind, ?string $name = null): string
    {
        if (!isset(self::PATHS[$kind])) {
            throw new \InvalidArgumentException("Unsupported kind '{$kind}'");
        }
        $path = sprintf(self::PATHS[$kind], rawurlencode($this->namespace));
        return $name === null ? $path : $path . '/' . rawurlencode($name);
    }

    /**
     * @param array<string, mixed>|null $body
     * @return array<string, mixed>|null the decoded response, null for 404 if allowed
     *
     * @throws KubernetesException
     */
    private function request(string $method, string $path, ?array $body = null, bool $allowNotFound = false): ?array
    {
        $options = ['headers' => ['Authorization' => 'Bearer ' . $this->token, 'Accept' => 'application/json']];
        if ($body !== null) {
            $options['json'] = $body;
        }
        try {
            $response = $this->http->request($method, rtrim($this->endpoint, '/') . $path, $options);
        } catch (RequestException $e) {
            if ($allowNotFound && $e->getResponse()?->getStatusCode() === 404) {
                return null;
            }
            throw new KubernetesException("Kubernetes API: {$method} {$path} failed: " . self::reason($e), 0, $e);
        } catch (GuzzleException $e) {
            throw new KubernetesException("Kubernetes API: {$method} {$path} failed: " . $e->getMessage(), 0, $e);
        }

        $decoded = json_decode((string) $response->getBody(), true);
        return is_array($decoded) ? $decoded : [];
    }

    /** The message of the API's Status object, if there is one */
    private static function reason(RequestException $e): string
    {
        $response = $e->getResponse();
        if ($response === null) {
            return $e->getMessage();
        }
        $status = json_decode((string) $response->getBody(), true);
        $message = is_array($status) && is_string($status['message'] ?? null) ? $status['message'] : '';
        return trim($response->getStatusCode() . ' ' . $message);
    }
}
