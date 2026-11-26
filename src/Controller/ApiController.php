<?php

declare(strict_types=1);

namespace Wkqb\Controller;

use Wkqb\Bot\ConfigExporter;
use Wkqb\Http\Response;
use Wkqb\Kubernetes\KubernetesException;

/**
 * Machine endpoints: the config download of the bots and the number of running bots.
 */
final class ApiController extends Controller
{
    /**
     * GET /api/config.php?b_id=… — the bots download their config on start and on !reload
     * (WKQB_CONFIG_URL in their k8s secret). The bot id is the only credential, as before.
     *
     * @param array<string, string> $params
     */
    public function config(array $params): Response
    {
        $botId = $_GET['b_id'] ?? null;
        if (!is_string($botId) || preg_match('/^[0-9a-f]{10}$/', $botId) !== 1) {
            return self::json((string) json_encode(['error' => 'invalid bot id']), 400);
        }
        $bot = $this->app->db->fetch('SELECT * FROM `bots` WHERE `b_id` = ?', [$botId]);
        if ($bot === null) {
            return self::json((string) json_encode(['error' => 'unknown bot']), 404);
        }

        // the bots run in Europe/Berlin (see Wkqb\Kubernetes\BotManifests::pod())
        $export = (new ConfigExporter())->export($bot, new \DateTimeImmutable('now', new \DateTimeZone('Europe/Berlin')));
        foreach ($export->warnings as $warning) {
            $this->app->log->write($botId, 'WARN', 'Konfiguration', $warning);
        }
        return self::json($export->toJson());
    }

    /**
     * GET /countbots.php — the number of running bots, as plain text.
     *
     * @param array<string, string> $params
     */
    public function countBots(array $params): Response
    {
        try {
            return new Response((string) count($this->app->bots->runningBotIds()), 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
        } catch (KubernetesException $e) {
            error_log('Kubernetes: ' . $e->getMessage());
            return new Response('', 503, ['Content-Type' => 'text/plain; charset=UTF-8']);
        }
    }

    private static function json(string $body, int $status = 200): Response
    {
        return new Response($body, $status, ['Content-Type' => 'application/json; charset=utf-8', 'Cache-Control' => 'no-store']);
    }
}
