<?php

declare(strict_types=1);

namespace Wkqb\Controller;

use Symfony\Component\HttpFoundation\Response;
use Wkqb\Text;

/**
 * /admin/wordmix/{id}: words, solution display and hints of the wordmix game.
 *
 * @phpstan-import-type Bot from Controller
 */
final class WordmixController extends Controller
{
    public function show(string $id): Response
    {
        $bot = $this->ownBot($id);
        if ($bot === null) {
            return $this->redirectToRoute('member_admin_start');
        }
        return $this->render($bot, []);
    }

    public function save(string $id): Response
    {
        $bot = $this->ownBot($id);
        if ($bot === null) {
            return $this->redirectToRoute('member_admin_start');
        }

        $notes = [];
        $words = [];
        foreach (array_map('trim', explode("\n", $this->post('wmwords'))) as $word) {
            if (empty($word)) {
                continue;
            }
            if (preg_match('/[^\pL]/iu', $word) === 1) {
                $notes[] = ['type' => 'warning', 'text' => 'Das Wort "' . $word . '" enthielt ungültige Zeichen und wurde entfernt!'];
            } elseif (mb_strlen($word) < 6) {
                $notes[] = ['type' => 'warning', 'text' => 'Das Wort "' . $word . '" ist zu kurz!'];
            } else {
                $words[] = $word;
            }
        }
        natcasesort($words);
        $words = Text::uniqueCaseInsensitive($words);

        $this->app->db->query(
            'UPDATE `bots` SET `b_wmwords` = ?, `b_wmshow` = ?, `b_wmhint` = ? WHERE `b_id` = ?',
            [trim(html_entity_decode(implode("\n", $words), ENT_QUOTES)), $this->checked('wmshow'), $this->checked('wmhint'), $bot['id']],
        );
        $notes[] = ['type' => 'success', 'text' => 'Die Einstellungen wurden gespeichert!'];
        return $this->render($bot, $notes);
    }

    /**
     * @param Bot $bot
     * @param list<array{type: string, text: string}> $notes
     */
    private function render(array $bot, array $notes): Response
    {
        $row = $this->app->db->one('SELECT `b_wmwords`, `b_wmshow`, `b_wmhint` FROM `bots` WHERE `b_id` = ?', [$bot['id']]) ?? [];
        return $this->botPage('bots/wordmix.html.twig', $bot, [
            'form' => [
                'show' => (int) ($row['b_wmshow'] ?? 0) !== 0,
                'hint' => (int) ($row['b_wmhint'] ?? 0) !== 0,
                'words' => (string) ($row['b_wmwords'] ?? ''),
            ],
            'notes' => $notes,
        ]);
    }
}
