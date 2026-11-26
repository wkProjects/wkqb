<?php

declare(strict_types=1);

namespace Wkqb\Controller;

use Wkqb\Http\Response;
use Wkqb\Kubernetes\KubernetesException;

/**
 * The Login/Logout buttons of the bot pages (web/js/functions.js): POST /js/botlogin.php?id={n} and
 * /js/botlogout.php?id={n}. The answer is plain text, which the script shows as a message:
 * "true", "false", "wrongdata", "isloggedin" or "notloggedin".
 */
final class BotActionController extends Controller
{
    /** @param array<string, string> $params */
    public function start(array $params): Response
    {
        $bot = $this->ownBot($_GET['id'] ?? null);
        if ($bot === null) {
            return self::text('false');
        }
        try {
            $result = $this->app->bots->start($bot['id']);
        } catch (KubernetesException $e) {
            error_log('Kubernetes: ' . $e->getMessage());
            $result = 'error';
        }
        if ($result === true) {
            $this->app->log->write($bot['id'], 'INFO', 'Admin-Panel', 'Bot gestartet.');
            return self::text('true');
        }
        if ($result === 'wrongdata') {
            $this->app->log->write($bot['id'], 'ERROR', 'Admin-Panel', 'Chat-Login fehlgeschlagen.');
            return self::text('wrongdata');
        }
        if ($result === 'isloggedin') {
            return self::text('isloggedin');
        }
        $this->app->log->write($bot['id'], 'ERROR', 'Admin-Panel', 'Unbekannter Fehler beim Start.');
        return self::text('false');
    }

    /** @param array<string, string> $params */
    public function stop(array $params): Response
    {
        $bot = $this->ownBot($_GET['id'] ?? null);
        if ($bot === null) {
            return self::text('false');
        }
        try {
            $result = $this->app->bots->stop($bot['id']);
        } catch (KubernetesException $e) {
            error_log('Kubernetes: ' . $e->getMessage());
            $result = 'error';
        }
        if ($result === true) {
            $this->app->log->write($bot['id'], 'INFO', 'Admin-Panel', 'Bot ausgeloggt.');
            return self::text('true');
        }
        if ($result === 'notloggedin') {
            return self::text('notloggedin');
        }
        $this->app->log->write($bot['id'], 'ERROR', 'Admin-Panel', 'Unbekannter Fehler beim Ausloggen');
        return self::text('false');
    }

    private static function text(string $body): Response
    {
        return new Response($body, 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }
}
