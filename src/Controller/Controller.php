<?php

declare(strict_types=1);

namespace Wkqb\Controller;

use Wkqb\App;
use Wkqb\Http\Response;

/**
 * Base of the controllers. A controller method gets the route parameters and returns a Response.
 * Login, CSRF and cron access are checked by the front controller (web/index.php) from the route options.
 *
 * @phpstan-type Bot array{index: int, server: string, cid: string, name: string, id: string, master: int}
 */
abstract class Controller
{
    public function __construct(protected readonly App $app)
    {
    }

    /**
     * @param array<string, mixed> $vars
     */
    protected function page(string $template, array $vars = [], int $status = 200): Response
    {
        return $this->app->view()->page($template, $vars, $status);
    }

    /**
     * Redirect to a named route (App::path()). Use 303 after a successful POST, so reloading the page doesn't
     * submit the form again. $query is appended as is, e.g. "gesendet" for "/passwort?gesendet".
     *
     * @param array<string, string|int> $params
     */
    protected function redirectToRoute(string $route, array $params = [], int $status = 302, string $query = ''): Response
    {
        return Response::redirect($this->app->path($route, $params) . ($query !== '' ? "?{$query}" : ''), $status);
    }

    /** A text field of the submitted form ('' if missing or not a string, e.g. name[]). */
    protected static function post(string $name): string
    {
        return is_string($_POST[$name] ?? null) ? $_POST[$name] : '';
    }

    /**
     * An array field of the submitted form (name[]), elements that are not strings become ''. Keys are kept,
     * so the fields of one row can be looked up by the key of another field.
     *
     * @return array<int|string, string>
     */
    protected static function postList(string $name): array
    {
        $value = $_POST[$name] ?? [];
        return is_array($value) ? array_map(static fn (mixed $v): string => is_string($v) ? $v : '', $value) : [];
    }

    /** 1 if the checkbox was submitted as checked, else 0 (empty('') and empty('0') are false, as in the old pages). */
    protected static function checked(string $name): int
    {
        return !empty(self::post($name)) ? 1 : 0;
    }

    /** Id of the logged-in user (only in routes with login: true). */
    protected function userId(): int
    {
        return $this->app->member()['id'];
    }

    protected function userNick(): string
    {
        return $this->app->member()['nick'];
    }

    /**
     * A bot of the logged-in user by its position in the navigation ({id} in /admin/<page>/{id}).
     *
     * @return array{index: int, server: string, cid: string, name: string, id: string, master: int}|null
     */
    protected function ownBot(mixed $index): ?array
    {
        if (!is_string($index) || preg_match('/^\d+$/', $index) !== 1) {
            return null;
        }
        $bot = $this->app->ownBots($this->userId())[(int) $index] ?? null;
        return $bot === null ? null : ['index' => (int) $index] + $bot;
    }

    /**
     * A page of the bot settings, with the sidebar (settings navigation, chat, login/logout buttons).
     *
     * @param array{index: int, server: string, cid: string, name: string, id: string, master: int} $bot
     * @param array<string, mixed> $vars
     */
    protected function botPage(string $template, array $bot, array $vars = []): Response
    {
        return $this->page($template, $vars + ['bot' => $bot, 'botNav' => $this->botNav($bot)]);
    }

    /**
     * @param array{index: int, master: int} $bot
     * @return array<string, string> link text => URL
     */
    private function botNav(array $bot): array
    {
        $i = $bot['index'];
        $isMaster = $bot['master'] === $this->userId();
        return [
            'Allgemein' => "/admin/config/{$i}",
            'Sprüche' => "/admin/quotes/{$i}",
            'Spruchliste' => "/admin/quotelist/{$i}",
            'Hangman' => "/admin/hangman/{$i}",
            'Quiz' => "/admin/quiz/{$i}",
            'Wordmix' => "/admin/wordmix/{$i}",
            'Punkte' => "/admin/points/{$i}",
            'Begrüßungen' => "/admin/greetings/{$i}",
            'Eigene Befehle' => "/admin/cmds/{$i}",
            'KI' => "/admin/ki/{$i}",
            'Kalender' => "/admin/calendar/{$i}",
            'Log' => "/admin/log/{$i}",
            ($isMaster ? 'Master' : 'Bot abgeben') => $isMaster ? "/admin/master/{$i}" : "/admin/removebot/{$i}",
        ];
    }
}
