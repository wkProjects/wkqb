<?php

declare(strict_types=1);

namespace Wkqb\Controller;

use Symfony\Component\HttpFoundation\Response;
use Wkqb\Bot\ConfigExporter;
use Wkqb\Bot\MessageCounts;
use Wkqb\Bot\Points;
use WkProjects\WebCore\Database;
use Wkqb\Kubernetes\KubernetesException;

use function Symfony\Component\Clock\now;

/**
 * Machine endpoints: the config download of the bots, their ignore list, points, message counts and sign of life, and
 * the number of running bots.
 * The bot id is the only credential, as before: knowing it is enough to add the bot to an account.
 */
final class ApiController extends Controller
{
    /** "received_seconds_ago" of a stats request: a bot without its chat gives up after some hours, this is 30 days */
    private const MAX_SECONDS_AGO = 2_592_000;

    /**
     * GET /api/config.php?b_id=… — the bots download their config on start and on !reload
     * (WKQB_CONFIG_URL in their k8s secret). The bot id is the only credential, as before.
     */
    public function config(): Response
    {
        $botId = $this->botId();
        if ($botId === null) {
            return self::json((string) json_encode(['error' => 'invalid bot id']), 400);
        }
        $bot = $this->app->db->one('SELECT * FROM `bots` WHERE `b_id` = ?', [$botId]);
        if ($bot === null) {
            return self::json((string) json_encode(['error' => 'unknown bot']), 404);
        }

        // the bots run in Europe/Berlin (see Wkqb\Kubernetes\BotManifests::pod())
        $export = (new ConfigExporter($this->app->siteUrl))->export($bot, now()->setTimezone(new \DateTimeZone('Europe/Berlin')));
        foreach ($export->warnings as $warning) {
            $this->app->log->write($botId, 'WARN', 'Konfiguration', $warning);
        }
        return self::json($export->toJson());
    }

    /**
     * POST /api/ignored.php?b_id=… with add=NAME or remove=NAME — !ignore and !unignore in the chat.
     * The master can also edit the list on /admin/master/{id}. Names are compared case-insensitively.
     * Answers with the new list.
     */
    public function ignored(): Response
    {
        $botId = $this->botId();
        $add = trim($this->post('add'));
        $remove = trim($this->post('remove'));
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
     * GET /api/points.php?b_id=…[&limit=N] — the toplist (N entries, default 10, at most 100):
     *     {"active": true, "toplist": [{"rank": 1, "name": "Anna", "points": 17}, …]}
     * GET /api/points.php?b_id=…&name=NAME — one chatter (rank null without points):
     *     {"active": true, "name": "Anna", "points": 17, "rank": 1}
     *
     * POST /api/points.php?b_id=… with a JSON object holding exactly one of:
     *     {"add": {"Anna": 5, "Bernd": -3}} → {"active": true, "points": {"Anna": 22, "Bernd": 0}} (the new totals)
     *     {"reset": true}                  → {"active": true, "deleted": 12}
     *     {"active": false}                → {"active": false}
     * Adding while the points system is off is refused with 409 {"error": …, "active": false}, so a bot
     * with an outdated config notices. Totals never drop below 0.
     */
    public function points(): Response
    {
        $botId = $this->botId();
        if ($botId === null) {
            return self::json((string) json_encode(['error' => 'invalid bot id']), 400);
        }
        $points = new Points($this->app->db);
        $active = $points->isActive($botId);
        if ($active === null) {
            return self::json((string) json_encode(['error' => 'unknown bot']), 404);
        }

        if ($this->request->getRealMethod() !== 'POST') {
            $name = $this->request->query->all()['name'] ?? null;
            if ($name !== null) {
                if (!is_string($name) || !Points::isValidName(trim($name))) {
                    return self::json((string) json_encode(['error' => 'invalid name']), 400);
                }
                return self::json((string) json_encode(['active' => $active] + $points->of($botId, trim($name)), JSON_UNESCAPED_UNICODE));
            }
            $limit = $this->request->query->all()['limit'] ?? '10';
            if (!is_string($limit) || preg_match('/^[1-9]\d{0,2}$/', $limit) !== 1 || (int) $limit > 100) {
                return self::json((string) json_encode(['error' => 'invalid limit']), 400);
            }
            return self::json((string) json_encode(['active' => $active, 'toplist' => $points->toplist($botId, (int) $limit)], JSON_UNESCAPED_UNICODE));
        }

        $request = json_decode((string) stream_get_contents($this->request->getContent(true), 65536), true);
        if (!is_array($request) || count($request) !== 1) {
            return self::json((string) json_encode(['error' => 'invalid request']), 400);
        }
        if (array_key_exists('active', $request)) {
            if (!is_bool($request['active'])) {
                return self::json((string) json_encode(['error' => 'invalid request']), 400);
            }
            $points->setActive($botId, $request['active']);
            return self::json((string) json_encode(['active' => $request['active']]));
        }
        if (($request['reset'] ?? null) === true) {
            return self::json((string) json_encode(['active' => $active, 'deleted' => $points->reset($botId)]));
        }
        $changes = self::pointChanges($request['add'] ?? null);
        if ($changes === null) {
            return self::json((string) json_encode(['error' => 'invalid request']), 400);
        }
        if (!$active) {
            return self::json((string) json_encode(['error' => 'points disabled', 'active' => false]), 409);
        }
        return self::json((string) json_encode(['active' => true, 'points' => $points->add($botId, $changes)], JSON_UNESCAPED_UNICODE | JSON_FORCE_OBJECT));
    }

    /**
     * The "add" object of a points request: 1 to 50 valid names with whole numbers.
     *
     * @return array<string, int>|null null if invalid
     */
    private static function pointChanges(mixed $add): ?array
    {
        if (!is_array($add) || $add === [] || count($add) > 50 || array_is_list($add)) {
            return null;
        }
        $changes = [];
        foreach ($add as $name => $amount) {
            $name = (string) $name;
            if (!Points::isValidName($name) || !is_int($amount) || abs($amount) > Points::MAX_CHANGE) {
                return null;
            }
            $changes[$name] = $amount;
        }
        return $changes;
    }

    /**
     * POST /api/stats.php?b_id=… with a JSON object — what the bot read and sent in its chat since its last report,
     * by kind (Wkqb\Bot\MessageCounts::KINDS), and how long ago it last read anything from its chat stream, about once
     * a minute:
     *     {"messages": {"custom_command": 3, "other": 120}, "received_seconds_ago": 12} → {"ok": true}
     * The counts are added to the totals of all bots, which /metrics shows, and to those of the day; they aren't kept
     * per bot. Kinds this
     * version doesn't know are left out without an error, so the bot needn't be as old as the web interface.
     * "received_seconds_ago" is the bot's sign of life (BotController::received()): it counts every line of the
     * stream, also Webkicks' keep-alive every minute, so "messages" is often empty beside it. A bot leaves it out
     * until it has read something (and older bots don't know it): then the time it reported before stays.
     */
    public function stats(): Response
    {
        $botId = $this->botId();
        if ($botId === null) {
            return self::json((string) json_encode(['error' => 'invalid bot id']), 400);
        }
        $request = json_decode((string) stream_get_contents($this->request->getContent(true), 65536), true);
        $known = is_array($request) && array_diff_key($request, ['messages' => true, 'received_seconds_ago' => true]) === [];
        $counts = $known ? self::messageCounts($request['messages'] ?? null) : null;
        $secondsAgo = $known ? $request['received_seconds_ago'] ?? null : null;
        if ($counts === null || ($secondsAgo !== null && (!is_int($secondsAgo) || $secondsAgo < 0 || $secondsAgo > self::MAX_SECONDS_AGO))) {
            return self::json((string) json_encode(['error' => 'invalid request']), 400);
        }
        if (!$this->app->db->exists('SELECT 1 FROM `bots` WHERE `b_id` = ?', [$botId])) {
            return self::json((string) json_encode(['error' => 'unknown bot']), 404);
        }
        (new MessageCounts($this->app->db))->add($counts, now());
        if ($secondsAgo !== null) {
            $this->app->bots->received($botId, $secondsAgo);
        }
        return self::json((string) json_encode(['ok' => true]));
    }

    /**
     * The "messages" object of a stats request: at most 100 kinds (short names like the known ones) with whole
     * numbers from 0 to MessageCounts::MAX_COUNT.
     *
     * @return array<string, int>|null null if invalid
     */
    private static function messageCounts(mixed $messages): ?array
    {
        if (!is_array($messages) || count($messages) > 100 || ($messages !== [] && array_is_list($messages))) {
            return null;
        }
        $counts = [];
        foreach ($messages as $kind => $count) {
            $kind = (string) $kind;
            if (preg_match('/^[a-z][a-z0-9_]{0,31}$/D', $kind) !== 1 || !is_int($count) || $count < 0 || $count > MessageCounts::MAX_COUNT) {
                return null;
            }
            $counts[$kind] = $count;
        }
        return $counts;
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

    private function botId(): ?string
    {
        $botId = $this->query('b_id');
        return $botId !== null && preg_match('/^[0-9a-f]{10}$/', $botId) === 1 ? $botId : null;
    }

    private static function json(string $body, int $status = 200): Response
    {
        return new Response($body, $status, ['Content-Type' => 'application/json; charset=utf-8', 'Cache-Control' => 'no-store']);
    }
}
