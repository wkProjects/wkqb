<?php

declare(strict_types=1);

namespace Wkqb\Controller;

use Symfony\Component\HttpFoundation\Response;
use Wkqb\Bot\BotClaim;
use WkProjects\WebCore\Database;

/**
 * /admin/addbot: adds a bot to the account, either by its id or with the credentials of its chat account
 * (see BotClaim: checked at Webkicks; an unknown bot is created, a known one is only assigned).
 */
final class AddBotController extends Controller
{
    public function show(): Response
    {
        return $this->render([]);
    }

    public function save(): Response
    {
        $claim = BotClaim::check($this->app, $this->post('botid'), $this->post('chatserver'), $this->post('chatname'), $this->post('botname'), $this->post('passwort'));
        if (is_string($claim)) {
            return $this->error($claim);
        }
        $db = $this->app->db;
        if ($claim->isAssignedTo($db, $this->userId())) {
            return $this->error('Dieser Bot ist dir bereits zugeordnet.');
        }
        $db->transaction(fn (Database $db) => $claim->assign($db, $this->userId(), $this->userNick()));
        return $this->render([['type' => 'success', 'text' => 'Der Bot wurde deinem Account zugeordnet.']]);
    }

    private function error(string $text): Response
    {
        return $this->render([['type' => 'error', 'text' => $text]]);
    }

    /** @param list<array{type: string, text: string}> $notes */
    private function render(array $notes): Response
    {
        return $this->page('admin/addbot.html.twig', ['notes' => $notes]);
    }
}
