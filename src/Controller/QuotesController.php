<?php

declare(strict_types=1);

namespace Wkqb\Controller;

use Wkqb\Bot\CronExpression;
use Wkqb\Http\Response;

/**
 * /admin/quotes/{id}: when (cron minutes and hours) and which quotes the bot sends.
 */
final class QuotesController extends Controller
{
    /** @param array<string, string> $params */
    public function show(array $params): Response
    {
        $bot = $this->ownBot($params['id'] ?? null);
        if ($bot === null) {
            return Response::redirect('/admin/start');
        }
        return $this->botPage('bots/quotes.html.twig', $bot, ['form' => $this->stored($bot['id']), 'notes' => []]);
    }

    /** @param array<string, string> $params */
    public function save(array $params): Response
    {
        $bot = $this->ownBot($params['id'] ?? null);
        if ($bot === null) {
            return Response::redirect('/admin/start');
        }

        $form = [
            'interval' => CronExpression::normalizeField(self::post('interval')),
            'hours' => CronExpression::normalizeField(self::post('hours')),
            'prefix' => self::post('prefix'),
            'suffix' => self::post('suffix'),
            'quotes' => self::post('quotes'),
        ];
        $error = match (true) {
            $form['interval'] === '' || $form['hours'] === '' => 'Du musst ein Intervall angeben!',
            !CronExpression::isValid("{$form['interval']} {$form['hours']} * * *") => 'Die Zeitangabe ist ungültig! Erlaubt sind Zahlen (Minuten 0-59, Stunden 0-23), Listen wie 0,30, Bereiche wie 8-16 und Schritte wie */5.',
            default => null,
        };
        if ($error !== null) {
            // the form keeps what was entered
            return $this->botPage('bots/quotes.html.twig', $bot, ['form' => $form, 'notes' => [['type' => 'error', 'text' => $error]]]);
        }

        $this->app->db->run(
            'UPDATE `bots` SET `b_interval` = ?, `b_hours` = ?, `b_quotes` = ?, `b_prefix` = ?, `b_suffix` = ? WHERE `b_id` = ?',
            [$form['interval'], $form['hours'], $form['quotes'], $form['prefix'], $form['suffix'], $bot['id']],
        );
        return $this->botPage('bots/quotes.html.twig', $bot, [
            'form' => $this->stored($bot['id']),
            'notes' => [['type' => 'success', 'text' => 'Die Einstellungen wurden gespeichert!']],
        ]);
    }

    /** @return array{interval: string, hours: string, prefix: string, suffix: string, quotes: string} */
    private function stored(string $botId): array
    {
        $row = $this->app->db->fetch('SELECT `b_interval`, `b_hours`, `b_quotes`, `b_prefix`, `b_suffix` FROM `bots` WHERE `b_id` = ?', [$botId]) ?? [];
        return [
            'interval' => (string) ($row['b_interval'] ?? ''),
            'hours' => (string) ($row['b_hours'] ?? ''),
            'prefix' => (string) ($row['b_prefix'] ?? ''),
            'suffix' => (string) ($row['b_suffix'] ?? ''),
            'quotes' => (string) ($row['b_quotes'] ?? ''),
        ];
    }
}
