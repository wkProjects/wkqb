<?php

declare(strict_types=1);

namespace Wkqb\Controller;

use Symfony\Component\HttpFoundation\Response;

/**
 * /admin/quotelist/{id}: the quotes of the bot as a numbered list (read only).
 */
final class QuotelistController extends Controller
{
    public function show(string $id): Response
    {
        $bot = $this->ownBot($id);
        if ($bot === null) {
            return $this->redirectToRoute('member_admin_start');
        }
        $row = $this->app->db->one('SELECT `b_quotes` FROM `bots` WHERE `b_id` = ?', [$bot['id']]) ?? [];
        $quotes = array_map('stripslashes', explode("\n", (string) ($row['b_quotes'] ?? '')));
        return $this->botPage('bots/quotelist.html.twig', $bot, ['quotes' => $quotes]);
    }
}
