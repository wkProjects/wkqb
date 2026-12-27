<?php

declare(strict_types=1);

namespace Wkqb\Controller;

use Symfony\Component\HttpFoundation\Response;
use Wkqb\Bot\MessageCounts;
use Wkqb\Kubernetes\KubernetesException;

/**
 * GET /metrics — the number of bots by state, how many of the running ones still receive their chat, and what the
 * bots read and sent in their chats by kind, for monitoring, in the Prometheus text format. Grafana Cloud fetches it ("Metrics Endpoint") and sends METRICS_TOKEN as bearer
 * token. Without METRICS_TOKEN the page doesn't exist.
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
        // every kind, also with 0: a series that only appears with its first message has no increase from 0
        $messages = '';
        foreach ((new MessageCounts($this->app->db))->totals() as $kind => $total) {
            $messages .= "wkqb_messages_total{kind=\"{$kind}\"} {$total}\n";
        }
        return self::text(
            "# HELP wkqb_bots Number of bots by the state of their pod.\n"
            . "# TYPE wkqb_bots gauge\n"
            . "wkqb_bots{state=\"running\"} {$counts['running']}\n"
            . "wkqb_bots{state=\"starting\"} {$counts['starting']}\n"
            . "# HELP wkqb_bots_receiving Number of running bots that read something from their chat in the last 5 minutes, keep-alives included.\n"
            . "# TYPE wkqb_bots_receiving gauge\n"
            . "wkqb_bots_receiving {$counts['receiving']}\n"
            . "# HELP wkqb_messages_total Chat lines all bots read or sent since counting began, by kind.\n"
            . "# TYPE wkqb_messages_total counter\n"
            . $messages,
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
