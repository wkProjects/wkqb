<?php

declare(strict_types=1);

namespace Wkqb\Controller;

use Symfony\Component\HttpFoundation\Response;

/**
 * /admin/greetings/{id}: default greeting / "welcome back" text and special greetings for single chatters.
 *
 * @phpstan-import-type Bot from Controller
 */
final class GreetingsController extends Controller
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

        $names = $this->postList('greetname');
        $hellos = $this->postList('greethello');
        $welcomeBacks = $this->postList('greetwb');
        foreach ($names as $key => $name) {
            if (trim($name) === '') {
                unset($names[$key], $hellos[$key], $welcomeBacks[$key]); // an empty name deletes the greeting
            }
        }
        // an empty text is stored as EMPTY, so the lines keep matching
        $newNames = array_values($names);
        $newHellos = array_map(static fn (string $text): string => trim($text) === '' ? 'EMPTY' : $text, array_values($hellos));
        $newWelcomeBacks = array_map(static fn (string $text): string => trim($text) === '' ? 'EMPTY' : $text, array_values($welcomeBacks));
        if (count($newHellos) !== count($newWelcomeBacks) || count($newNames) !== count($newHellos)) {
            return $this->render($bot, [['type' => 'error', 'text' => 'Ein Fehler ist aufgetreten, bitte wende dich an den Support!']]);
        }

        $this->app->db->query(
            'UPDATE `bots` SET `b_greetname` = ?, `b_greethello` = ?, `b_greetwb` = ?, `b_hitext` = ?, `b_wbtext` = ? WHERE `b_id` = ?',
            [
                trim(html_entity_decode(implode("\n", $newNames), ENT_QUOTES)),
                trim(html_entity_decode(implode("\n", $newHellos), ENT_QUOTES)),
                trim(implode("\n", $newWelcomeBacks)),
                $this->post('hitext'),
                $this->post('wbtext'),
                $bot['id'],
            ],
        );
        return $this->render($bot, [['type' => 'success', 'text' => 'Die Einstellungen wurden gespeichert!']]);
    }

    /**
     * @param Bot $bot
     * @param list<array{type: string, text: string}> $notes
     */
    private function render(array $bot, array $notes): Response
    {
        $row = $this->app->db->one('SELECT `b_hitext`, `b_wbtext`, `b_greetname`, `b_greethello`, `b_greetwb` FROM `bots` WHERE `b_id` = ?', [$bot['id']]) ?? [];
        $greetings = [];
        if (($row['b_greetname'] ?? '') != '') {
            $hellos = explode("\n", (string) $row['b_greethello']);
            $welcomeBacks = explode("\n", (string) $row['b_greetwb']);
            foreach (explode("\n", trim((string) $row['b_greetname'])) as $id => $name) {
                $hello = $hellos[$id] ?? '';
                $welcomeBack = $welcomeBacks[$id] ?? '';
                $greetings[] = [
                    'name' => $name,
                    'hello' => $hello === 'EMPTY' ? '' : $hello,
                    'welcomeBack' => $welcomeBack === 'EMPTY' ? '' : $welcomeBack,
                ];
            }
        }
        return $this->botPage('bots/greetings.html.twig', $bot, [
            'form' => ['hitext' => (string) ($row['b_hitext'] ?? ''), 'wbtext' => (string) ($row['b_wbtext'] ?? '')],
            'greetings' => $greetings,
            'notes' => $notes,
        ]);
    }
}
