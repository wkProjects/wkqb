<?php

declare(strict_types=1);

namespace Wkqb\Controller;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use WkProjects\WebCore\Http\Controller as BaseController;
use WkProjects\WebCore\StaleAccountException;
use WkProjects\WebCore\View;
use Wkqb\App;

/**
 * Base of the controllers. A controller method gets the route parameters and returns a Response.
 * Login, CSRF and cron access are checked by the front controller (web/index.php) from the route options.
 * Form fields and the query string come from the Request (Symfony HttpFoundation), never from $_POST or $_GET.
 *
 * @phpstan-type Bot array{index: int, server: string, cid: string, name: string, id: string, master: int}
 */
abstract class Controller extends BaseController
{
    public function __construct(protected readonly App $app, Request $request)
    {
        parent::__construct($request);
    }

    protected function view(): View
    {
        return $this->app->view();
    }

    protected function path(string $route, array $params = []): string
    {
        return $this->app->path($route, $params);
    }

    /** Id of the logged-in user (only in routes with login: true). */
    protected function userId(): int
    {
        return $this->app->member()['id'];
    }

    /** Inside a bot ownership transaction, serialize assignment with account deletion and renames. */
    protected function lockMemberNick(): string
    {
        $nick = $this->app->db->value(
            'SELECT `nick` FROM `users` WHERE `id` = ? AND `password_version` = ? AND `banned` = 0 FOR UPDATE',
            [$this->userId(), $this->app->session()->passwordVersion()],
        );
        if ($nick === null) {
            throw new StaleAccountException('Account changed while updating bot ownership');
        }
        return (string) $nick;
    }

    protected function staleAccount(): Response
    {
        $this->app->session()->logout();
        return $this->redirectToRoute('start', status: 303);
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
