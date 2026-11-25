<?php

declare(strict_types=1);

namespace Wkqb;

/**
 * Data of layout.html.twig on every page: the logged-in user with their bots (top navigation,
 * green = running) and the bot counts in the footer.
 */
final readonly class Layout
{
    public function __construct(private App $app)
    {
    }

    /**
     * @return array{user: array{id: int, nick: string}|null, bots: list<array{index: int, name: string, running: bool}>, botCount: int, runningCount: int, csrfToken: string|null}
     */
    public function data(): array
    {
        $user = null;
        $bots = [];
        if (Session::isLoggedIn()) {
            $user = ['id' => (int) $_SESSION['u_id'], 'nick' => (string) $_SESSION['u_nick']];
            foreach ($this->app->ownBots($user['id']) as $index => $bot) {
                $bots[] = ['index' => $index, 'name' => $bot['name'], 'running' => $this->app->bots->isRunning($bot['id'])];
            }
        }
        return [
            'user' => $user,
            'bots' => $bots,
            'botCount' => (int) $this->app->db->fetchValue('SELECT COUNT(`b_id`) FROM `bots`'),
            'runningCount' => count($this->app->bots->runningBotIds()),
            'csrfToken' => $user !== null ? Session::csrfToken() : null,
        ];
    }
}
