<?php

declare(strict_types=1);

namespace Wkqb\Controller;

use Wkqb\Http\Response;

/**
 * /admin/quotelist/{id}: the quotes of the bot as a numbered list (read only).
 */
final class QuotelistController extends Controller
{
    /** @param array<string, string> $params */
    public function show(array $params): Response
    {
        $bot = $this->ownBot($params['id'] ?? null);
        if ($bot === null) {
            return Response::redirect('/admin/start');
        }
        $row = $this->app->db->fetch('SELECT `b_quotes` FROM `bots` WHERE `b_id` = ?', [$bot['id']]) ?? [];
        $quotes = array_map('stripslashes', explode("\n", (string) ($row['b_quotes'] ?? '')));
        return $this->botPage('bots/quotelist.html.twig', $bot, ['quotes' => $quotes]);
    }
}
