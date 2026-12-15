<?php

declare(strict_types=1);

namespace Wkqb\Controller;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use WkProjects\WebCore\Database;
use WkProjects\WebCore\Http\Controller as BaseController;
use WkProjects\WebCore\StaleAccountException;
use WkProjects\WebCore\View;
use Wkqb\App;

/**
 * Base of the controllers. A controller method gets the route parameters and returns a Response.
 * Login, CSRF and cron access are checked by the front controller (web/index.php) from the route options.
 * Form fields and the query string come from the Request (Symfony HttpFoundation), never from $_POST or $_GET.
 *
 * @phpstan-type Bot array{publicId: int, server: string, cid: string, name: string, id: string, master: int}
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

    /**
     * Remove managers from a bot, except its master. Call it inside a transaction.
     * Their accounts are locked first, as in a transfer to them, so the bot can't end up with a master who doesn't
     * manage it.
     *
     * @param list<int> $managerIds
     * @return list<int>|null the removed ones; null if there is no bot with this id (any more)
     */
    protected function removeManagers(Database $db, string $botId, array $managerIds): ?array
    {
        sort($managerIds); // always lock in the same order
        foreach ($managerIds as $managerId) {
            $db->one('SELECT `id` FROM `users` WHERE `id` = ? FOR UPDATE', [$managerId]);
        }
        $master = $db->value('SELECT `b_master` FROM `bots` WHERE `b_id` = ? FOR UPDATE', [$botId]);
        if ($master === null) {
            return null;
        }
        $removed = array_values(array_diff($managerIds, [(int) $master]));
        foreach ($removed as $managerId) {
            $db->query('DELETE FROM `user_bots` WHERE `b_id` = ? AND `u_id` = ?', [$botId, $managerId]);
        }
        return $removed;
    }

    protected function staleAccount(): Response
    {
        $this->app->session()->logout();
        return $this->redirectToRoute('start', status: 303);
    }

    /**
     * A bot of the logged-in user by its public id ({id} in /admin/<page>/{id}, see App::ownBots()).
     *
     * @return array{publicId: int, server: string, cid: string, name: string, id: string, master: int}|null
     */
    protected function ownBot(mixed $publicId): ?array
    {
        if (!is_string($publicId) || preg_match('/^\d+$/', $publicId) !== 1) {
            return null;
        }
        return array_find($this->app->ownBots($this->userId()), static fn (array $bot): bool => $bot['publicId'] === (int) $publicId);
    }

    /**
     * A page of the bot settings, with the sidebar (settings navigation, chat, login/logout buttons).
     *
     * @param array{publicId: int, server: string, cid: string, name: string, id: string, master: int} $bot
     * @param array<string, mixed> $vars
     */
    protected function botPage(string $template, array $bot, array $vars = []): Response
    {
        return $this->page($template, $vars + ['bot' => $bot, 'botNav' => $this->botNav($bot)]);
    }

    /**
     * @param array{publicId: int, master: int} $bot
     * @return array<string, string> link text => URL
     */
    private function botNav(array $bot): array
    {
        $id = $bot['publicId'];
        $isMaster = $bot['master'] === $this->userId();
        return [
            'Allgemein' => "/admin/config/{$id}",
            'Sprüche' => "/admin/quotes/{$id}",
            'Spruchliste' => "/admin/quotelist/{$id}",
            'Hangman' => "/admin/hangman/{$id}",
            'Quiz' => "/admin/quiz/{$id}",
            'Wordmix' => "/admin/wordmix/{$id}",
            'Punkte' => "/admin/points/{$id}",
            'Begrüßungen' => "/admin/greetings/{$id}",
            'Eigene Befehle' => "/admin/cmds/{$id}",
            'KI' => "/admin/ki/{$id}",
            'Kalender' => "/admin/calendar/{$id}",
            'Log' => "/admin/log/{$id}",
            ($isMaster ? 'Master' : 'Bot abgeben') => $isMaster ? "/admin/master/{$id}" : "/admin/removebot/{$id}",
        ];
    }
}
