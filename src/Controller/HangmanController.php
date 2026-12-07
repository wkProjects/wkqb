<?php

declare(strict_types=1);

namespace Wkqb\Controller;

use Symfony\Component\HttpFoundation\Response;
use Wkqb\Text;

/**
 * /admin/hangman/{id}: words, solution display and output style (text, chat smilies or images) of the hangman game.
 *
 * @phpstan-import-type Bot from Controller
 */
final class HangmanController extends Controller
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
        foreach (array_map('trim', explode("\n", $this->post('hmwords'))) as $word) {
            if (empty($word)) {
                continue;
            }
            if (preg_match('/[^\pL ]/iu', $word) === 1) {
                $notes[] = ['type' => 'warning', 'text' => 'Das Wort "' . $word . '" enthielt ungültige Zeichen und wurde entfernt!'];
                continue;
            }
            $words[] = $word;
        }
        natcasesort($words);
        $words = Text::uniqueCaseInsensitive($words);

        $imageSet = $this->post('imgSet');
        if ($imageSet === 'smilies') {
            $output = 'smilies';
        } elseif (!in_array($imageSet, ['handgemalt', 'gerade', 'strichliste'], true)) {
            $output = 'text';
        } else {
            $color = preg_match('/^#?([0-9a-f]{6})$/i', $this->post('imgColor'), $m) === 1 ? strtolower($m[1]) : 'ff6600';
            $output = strtolower($imageSet) . ':' . $color;
        }

        $this->app->db->query(
            'UPDATE `bots` SET `b_hmwords` = ?, `b_hmshow` = ?, `b_hmout` = ? WHERE `b_id` = ?',
            [trim(html_entity_decode(implode("\n", $words), ENT_QUOTES)), $this->checked('hmshow'), $output, $bot['id']],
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
        $row = $this->app->db->one('SELECT `b_hmwords`, `b_hmshow`, `b_hmout` FROM `bots` WHERE `b_id` = ?', [$bot['id']]) ?? [];
        $output = (string) ($row['b_hmout'] ?? 'text');
        if ($output === 'text' || $output === 'smilies') {
            $imageSet = $output;
            $color = 'ff6600';
        } else {
            $parts = explode(':', $output);
            $imageSet = $parts[0];
            $color = $parts[1] ?? 'ff6600';
        }
        return $this->botPage('bots/hangman.html.twig', $bot, [
            'form' => [
                'show' => (int) ($row['b_hmshow'] ?? 0) !== 0,
                'words' => (string) ($row['b_hmwords'] ?? ''),
                'imageSet' => $imageSet,
                'color' => $color,
            ],
            'notes' => $notes,
        ]);
    }
}
