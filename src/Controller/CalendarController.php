<?php

declare(strict_types=1);

namespace Wkqb\Controller;

use Wkqb\Bot\CronExpression;
use Wkqb\Http\Response;

/**
 * /admin/calendar/{id}: messages the bot sends at given times (crontab syntax plus an optional year).
 *
 * @phpstan-import-type Bot from Controller
 */
final class CalendarController extends Controller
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

        $columns = [];
        foreach (['tactionminute', 'tactionhour', 'tactionday', 'tactionmonth', 'tactionwday', 'tactionyear'] as $name) {
            $columns[$name] = self::postList($name);
        }
        $notes = [];
        $newTexts = $newTimes = $newLasts = [];
        foreach (self::postList('tactiontext') as $key => $text) {
            if (trim($text) === '') {
                continue; // an empty text deletes the entry
            }
            // minute hour day month weekday (cron syntax, see Wkqb\Bot\CronExpression) and an optional year
            $fields = [];
            foreach (['tactionminute', 'tactionhour', 'tactionday', 'tactionmonth', 'tactionwday'] as $name) {
                $field = CronExpression::normalizeField($columns[$name][$key] ?? '');
                $fields[] = $field === '' ? '*' : $field; // empty means "any"
            }
            $year = trim($columns['tactionyear'][$key] ?? '');
            $year = $year === '' ? '*' : $year;
            if (!CronExpression::isValid(implode(' ', $fields)) || preg_match('/^(\*|\d{4})$/', $year) !== 1) {
                $notes[] = ['type' => 'warning', 'text' => 'Der Eintrag "' . trim($text) . '" hat eine ungültige Zeitangabe und wurde entfernt!'];
                continue;
            }
            $newTexts[] = trim($text);
            $newTimes[] = implode(' ', $fields) . ' ' . $year;
            $newLasts[] = time();
        }

        $this->app->db->run(
            'UPDATE `bots` SET `b_tactiontexts` = ?, `b_tactiontimes` = ?, `b_tactionlasts` = ? WHERE `b_id` = ?',
            [trim(implode("\n", $newTexts)), trim(implode("\n", $newTimes)), trim(implode("\n", $newLasts)), $bot['id']],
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
        $row = $this->app->db->fetch('SELECT `b_tactiontexts`, `b_tactiontimes` FROM `bots` WHERE `b_id` = ?', [$bot['id']]) ?? [];
        $entries = [];
        if (($row['b_tactiontexts'] ?? '') != '') {
            $times = explode("\n", trim((string) $row['b_tactiontimes']));
            foreach (explode("\n", trim((string) $row['b_tactiontexts'])) as $id => $text) {
                $parts = explode(' ', $times[$id] ?? '');
                $entries[] = [
                    'minute' => $parts[0],
                    'hour' => $parts[1] ?? '',
                    'day' => $parts[2] ?? '',
                    'month' => $parts[3] ?? '',
                    'wday' => $parts[4] ?? '',
                    'year' => $parts[5] ?? '',
                    'text' => $text,
                ];
            }
        }
        return $this->botPage('bots/calendar.html.twig', $bot, ['entries' => $entries, 'notes' => $notes]);
    }
}
