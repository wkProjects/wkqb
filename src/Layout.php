<?php

declare(strict_types=1);

namespace Wkqb;

use Wkqb\Kubernetes\KubernetesException;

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
     * running/runningCount are null if Kubernetes can't be asked: the pages keep working then, only
     * starting and stopping bots fails.
     *
     * @return array{user: array{id: int, nick: string}|null, bots: list<array{publicId: int, name: string, server: string, cid: string, running: bool|null}>, botCount: int, runningCount: int|null, csrfToken: string|null}
     */
    public function data(): array
    {
        // one request to Kubernetes per page, also when it fails (every bot would wait for the timeout)
        try {
            $running = $this->app->bots->runningBotIds();
        } catch (KubernetesException $e) {
            error_log('Kubernetes: ' . $e->getMessage());
            $running = null;
        }

        $bots = [];
        $user = $this->app->user();
        if ($user !== null) {
            foreach ($this->app->ownBots($user['id']) as $bot) {
                $bots[] = ['publicId' => $bot['publicId'], 'name' => $bot['name'], 'server' => $bot['server'], 'cid' => $bot['cid'], 'running' => $running === null ? null : in_array($bot['id'], $running, true)];
            }
        }
        return [
            'user' => $user,
            'bots' => $bots,
            'botCount' => (int) $this->app->db->value('SELECT COUNT(`b_id`) FROM `bots`'),
            'runningCount' => $running === null ? null : count($running),
            'csrfToken' => $user !== null ? $this->app->session()->csrfToken() : null,
        ];
    }
}
