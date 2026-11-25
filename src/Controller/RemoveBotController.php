<?php

declare(strict_types=1);

namespace Wkqb\Controller;

use Wkqb\Http\Response;

/**
 * /admin/removebot/{id}: a manager who isn't the master gives the bot up (only their assignment is removed).
 * The master has /admin/master/{id} instead.
 */
final class RemoveBotController extends Controller
{
    /** @param array<string, string> $params */
    public function show(array $params): Response
    {
        $bot = $this->managedBot($params);
        return $bot === null ? Response::redirect('/admin/start') : $this->botPage('bots/removebot.html.twig', $bot, ['reload' => true]);
    }

    /** @param array<string, string> $params */
    public function save(array $params): Response
    {
        $bot = $this->managedBot($params);
        if ($bot !== null) {
            $this->app->db->run('DELETE FROM `user_bots` WHERE `b_id` = ? AND `u_id` = ?', [$bot['id'], $this->userId()]);
        }
        return Response::redirect('/admin/start');
    }

    /**
     * @param array<string, string> $params
     * @return array{index: int, server: string, cid: string, name: string, id: string, master: int}|null the bot, unless it isn't the user's or they are its master
     */
    private function managedBot(array $params): ?array
    {
        $bot = $this->ownBot($params['id'] ?? null);
        return $bot === null || $bot['master'] === $this->userId() ? null : $bot;
    }
}
