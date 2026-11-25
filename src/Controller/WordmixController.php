<?php

declare(strict_types=1);

namespace Wkqb\Controller;

use Wkqb\Http\Response;
use Wkqb\Text;

/**
 * /admin/wordmix/{id}: words, solution display and hints of the wordmix game.
 *
 * @phpstan-import-type Bot from Controller
 */
final class WordmixController extends Controller
{
    /** @param array<string, string> $params */
    public function show(array $params): Response
    {
        $bot = $this->ownBot($params['id'] ?? null);
        if ($bot === null) {
            return Response::redirect('/admin/start');
        }
        return $this->render($bot, []);
    }

    /** @param array<string, string> $params */
    public function save(array $params): Response
    {
        $bot = $this->ownBot($params['id'] ?? null);
        if ($bot === null) {
            return Response::redirect('/admin/start');
        }

        $notes = [];
        $words = [];
        foreach (array_map('trim', explode("\n", self::post('wmwords'))) as $word) {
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

        $this->app->db->run(
            'UPDATE `bots` SET `b_wmwords` = ?, `b_wmshow` = ?, `b_wmhint` = ? WHERE `b_id` = ?',
            [trim(html_entity_decode(implode("\n", $words), ENT_QUOTES)), self::checked('wmshow'), self::checked('wmhint'), $bot['id']],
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
        $row = $this->app->db->fetch('SELECT `b_wmwords`, `b_wmshow`, `b_wmhint` FROM `bots` WHERE `b_id` = ?', [$bot['id']]) ?? [];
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
