<?php

declare(strict_types=1);

namespace Wkqb\Controller;

use Symfony\Component\HttpFoundation\Response;
use WkProjects\WebCore\Database;

/**
 * /admin/removebot/{id}: a manager who isn't the master gives the bot up (only their assignment is removed).
 * The master has /admin/master/{id} instead.
 */
final class RemoveBotController extends Controller
{
    public function show(string $id): Response
    {
        $bot = $this->managedBot($id);
        return $bot === null ? $this->redirectToRoute('member_admin_start') : $this->botPage('bots/removebot.html.twig', $bot, ['reload' => true]);
    }

    public function save(string $id): Response
    {
        $bot = $this->managedBot($id);
        if ($bot !== null) {
            $this->app->db->transaction(fn (Database $db): ?array => $this->removeManagers($db, $bot['id'], [$this->userId()]));
        }
        return $this->redirectToRoute('member_admin_start');
    }

    /**
     * @return array{publicId: int, server: string, cid: string, name: string, id: string, master: int}|null the bot, unless it isn't the user's or they are its master
     */
    private function managedBot(string $id): ?array
    {
        $bot = $this->ownBot($id);
        return $bot === null || $bot['master'] === $this->userId() ? null : $bot;
    }
}
