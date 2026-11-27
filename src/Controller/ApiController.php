<?php

declare(strict_types=1);

namespace Wkqb\Controller;

use Wkqb\Bot\ConfigExporter;
use Wkqb\Database;
use Wkqb\Http\Response;
use Wkqb\Kubernetes\KubernetesException;

/**
 * Machine endpoints: the config download of the bots, their ignore list, and the number of running bots.
 * The bot id is the only credential, as before: knowing it is enough to add the bot to an account.
 */
final class ApiController extends Controller
{
    /**
     * GET /api/config.php?b_id=… — the bots download their config on start and on !reload
     * (WKQB_CONFIG_URL in their k8s secret). The bot id is the only credential, as before.
     */
    public function config(): Response
    {
        $botId = self::botId();
        if ($botId === null) {
            return self::json((string) json_encode(['error' => 'invalid bot id']), 400);
        }
        $bot = $this->app->db->one('SELECT * FROM `bots` WHERE `b_id` = ?', [$botId]);
        if ($bot === null) {
            return self::json((string) json_encode(['error' => 'unknown bot']), 404);
        }

        // the bots run in Europe/Berlin (see Wkqb\Kubernetes\BotManifests::pod())
        $export = (new ConfigExporter($this->app->siteUrl))->export($bot, new \DateTimeImmutable('now', new \DateTimeZone('Europe/Berlin')));
        foreach ($export->warnings as $warning) {
            $this->app->log->write($botId, 'WARN', 'Konfiguration', $warning);
        }
        return self::json($export->toJson());
    }

    /**
     * POST /api/ignored.php?b_id=… with add=NAME or remove=NAME — !ignore and !unignore in the chat.
     * The ignore list is only managed in the chat (the web interface doesn't show it). Names are
     * compared case-insensitively. Answers with the new list.
     */
    public function ignored(): Response
    {
        $botId = self::botId();
        $add = trim(self::post('add'));
        $remove = trim(self::post('remove'));
        $name = $add !== '' ? $add : $remove;
        if ($botId === null || ($add !== '') === ($remove !== '') || mb_strlen($name) > 50 || preg_match('/[\s:]/u', $name) === 1) {
            return self::json((string) json_encode(['error' => 'invalid request']), 400);
        }

        $names = $this->app->db->transaction(static function (Database $db) use ($botId, $add, $name): ?array {
            $row = $db->one('SELECT `b_ignored` FROM `bots` WHERE `b_id` = ? FOR UPDATE', [$botId]);
            if ($row === null) {
                return null;
            }
            $names = ConfigExporter::names($row['b_ignored'] ?? null);
            $others = array_values(array_filter($names, static fn (string $n): bool => mb_strtolower($n) !== mb_strtolower($name)));
            $names = $add !== '' ? [...$others, $name] : $others;
            $db->query('UPDATE `bots` SET `b_ignored` = ? WHERE `b_id` = ?', [implode("\n", $names), $botId]);
            return $names;
        });
        if ($names === null) {
            return self::json((string) json_encode(['error' => 'unknown bot']), 404);
        }
        return self::json((string) json_encode(['ignored' => $names], JSON_UNESCAPED_UNICODE));
    }

    /**
     * GET /countbots.php — the number of running bots, as plain text.
     */
    public function countBots(): Response
    {
        try {
            return new Response((string) count($this->app->bots->runningBotIds()), 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
        } catch (KubernetesException $e) {
            error_log('Kubernetes: ' . $e->getMessage());
            return new Response('', 503, ['Content-Type' => 'text/plain; charset=UTF-8']);
        }
    }

    private static function botId(): ?string
    {
        $botId = $_GET['b_id'] ?? null;
        return is_string($botId) && preg_match('/^[0-9a-f]{10}$/', $botId) === 1 ? $botId : null;
    }

    private static function json(string $body, int $status = 200): Response
    {
        return new Response($body, $status, ['Content-Type' => 'application/json; charset=utf-8', 'Cache-Control' => 'no-store']);
    }
}
