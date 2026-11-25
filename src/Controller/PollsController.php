<?php

declare(strict_types=1);

namespace Wkqb\Controller;

use Wkqb\Http\Response;

/**
 * /admin/polls/{id}: polls with their results. Stored as three parallel line lists (titles, options with
 * %SEP% between the options, votes as "NONE" or "user:option|user:option").
 *
 * @phpstan-import-type Bot from Controller
 */
final class PollsController extends Controller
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

        $row = $this->app->db->fetch('SELECT `b_polltitles`, `b_polloptions`, `b_pollvotes` FROM `bots` WHERE `b_id` = ?', [$bot['id']]) ?? [];
        $stored = [];
        if (($row['b_polltitles'] ?? '') != '') {
            $stored = [
                explode("\n", trim((string) $row['b_polltitles'])),
                explode("\n", trim((string) $row['b_polloptions'])),
                explode("\n", trim((string) $row['b_pollvotes'])),
            ];
        }

        // an existing poll is kept if its title is unchanged, a changed title deletes it (so results can't be manipulated)
        $kept = [];
        foreach (array_values(self::postList('poll')) as $i => $title) {
            if (isset($stored[0][$i]) && trim($title) === trim($stored[0][$i])) {
                $kept[] = [$stored[0][$i], $stored[1][$i] ?? '', $stored[2][$i] ?? ''];
            }
        }

        $titles = $options = $votes = '';
        $newTitle = self::post('newpolltitle');
        $newOptions = self::post('newpolloptions');
        if (trim($newTitle) !== '' && trim($newOptions) !== '') {
            $titles = $newTitle . "\n";
            $options = trim(str_replace(["\r\n", "\r", "\n", "\t"], '%SEP%', $newOptions)) . "\n";
            $votes = "NONE\n";
        }
        foreach (array_reverse($kept) as [$title, $pollOptions, $pollVotes]) {
            $titles .= $title . "\n";
            $options .= trim(str_replace(["\r\n", "\r", "\n", "\t"], '%SEP%', $pollOptions)) . "\n";
            $votes .= $pollVotes . "\n";
        }

        $this->app->db->run(
            'UPDATE `bots` SET `b_polltitles` = ?, `b_polloptions` = ?, `b_pollvotes` = ? WHERE `b_id` = ?',
            [trim($titles), trim($options), trim($votes), $bot['id']],
        );
        return $this->render($bot, [['type' => 'success', 'text' => 'Die Einstellungen wurden gespeichert!']]);
    }

    /**
     * @param Bot $bot
     * @param list<array{type: string, text: string}> $notes
     */
    private function render(array $bot, array $notes): Response
    {
        $row = $this->app->db->fetch('SELECT `b_polltitles`, `b_polloptions`, `b_pollvotes`, `b_cmdsign` FROM `bots` WHERE `b_id` = ?', [$bot['id']]) ?? [];
        $polls = [];
        if (($row['b_polltitles'] ?? '') != '') {
            $options = explode("\n", trim((string) $row['b_polloptions']));
            $votes = explode("\n", trim((string) $row['b_pollvotes']));
            foreach (explode("\n", trim((string) $row['b_polltitles'])) as $id => $title) {
                $optionText = str_replace('%SEP%', "\n", trim($options[$id] ?? ''));
                $polls[] = ['title' => trim($title), 'options' => $optionText, 'results' => self::results($optionText, trim($votes[$id] ?? ''))];
            }
        }
        return $this->botPage('bots/polls.html.twig', $bot, [
            'polls' => $polls,
            'cmdsign' => (string) ($row['b_cmdsign'] ?? ''),
            'notes' => $notes,
        ]);
    }

    /** The results text of a poll: one line per option with its votes and percentage. */
    private static function results(string $optionText, string $voteText): string
    {
        $votes = ($voteText === 'NONE' || $voteText === '') ? [] : explode('|', $voteText);
        if (count($votes) === 0) {
            return 'Keine Stimmen bisher!';
        }
        $perOption = [];
        foreach ($votes as $vote) {
            $parts = explode(':', $vote);
            if (!isset($parts[1])) {
                continue;
            }
            $option = (int) $parts[1] - 1;
            $perOption[$option] = ($perOption[$option] ?? 0) + 1;
        }
        $text = '';
        foreach (explode("\n", $optionText) as $key => $option) {
            $count = $perOption[$key] ?? 0;
            $text .= '"' . trim($option) . '" => ' . $count . ' Stimmen (' . round($count / count($votes) * 100, 2) . '%)' . "\n";
        }
        return trim($text);
    }
}
