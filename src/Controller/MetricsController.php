<?php

declare(strict_types=1);

namespace Wkqb\Controller;

use Symfony\Component\HttpFoundation\Response;
use Wkqb\Kubernetes\KubernetesException;

/**
 * GET /metrics — the number of bots by state for monitoring, in the Prometheus text format. Grafana Cloud fetches it
 * ("Metrics Endpoint") and sends METRICS_TOKEN as bearer token. Without METRICS_TOKEN the page doesn't exist.
 */
final class MetricsController extends Controller
{
    public function show(): Response
    {
        if ($this->app->metricsToken === '') {
            return self::text("METRICS_TOKEN is not set\n", 404);
        }
        $authorization = (string) $this->request->headers->get('Authorization');
        if (preg_match('/^Bearer +(\S+)$/i', $authorization, $m) !== 1 || !hash_equals($this->app->metricsToken, $m[1])) {
            return self::text("Unauthorized\n", 401, ['WWW-Authenticate' => 'Bearer']);
        }

        try {
            $counts = $this->app->bots->countByState();
        } catch (KubernetesException $e) {
            // no number at all: a 0 would look like "no bots are running"
            error_log('Kubernetes: ' . $e->getMessage());
            return self::text("Kubernetes API not reachable\n", 503);
        }
        return self::text(
            "# HELP wkqb_bots Number of bots by the state of their pod.\n"
            . "# TYPE wkqb_bots gauge\n"
            . "wkqb_bots{state=\"running\"} {$counts['running']}\n"
            . "wkqb_bots{state=\"starting\"} {$counts['starting']}\n",
            200,
            ['Content-Type' => 'text/plain; version=0.0.4; charset=utf-8'],
        );
    }

    /** @param array<string, string> $headers */
    private static function text(string $body, int $status, array $headers = []): Response
    {
        return new Response($body, $status, $headers + ['Content-Type' => 'text/plain; charset=utf-8', 'Cache-Control' => 'no-store']);
    }
}
