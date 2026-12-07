<?php

declare(strict_types=1);

namespace Wkqb\Controller;

use Symfony\Component\HttpFoundation\Response;
use Wkqb\Bot\PythonRegex;

/**
 * /admin/ki/{id}: "KI" entries (search text or regular expression, reaction, options) and whisper reaction.
 *
 * @phpstan-import-type Bot from Controller
 */
final class KiController extends Controller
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

        $outputs = $this->postList('kiout');
        $modes = $this->postList('kimode');
        $botNames = $this->postList('kibname');
        $guestModes = $this->postList('kigmode');
        $notes = [];
        $newRegs = $newOutputs = $newModes = $newBotNames = $newGuestModes = [];
        foreach ($this->postList('kireg') as $key => $reg) {
            if (trim($reg) === '' || trim($outputs[$key] ?? '') === '') {
                continue; // an empty search text or reaction deletes the entry
            }
            if (($modes[$key] ?? '') === '1' && !PythonRegex::isValid(html_entity_decode($reg, ENT_QUOTES, 'UTF-8'))) {
                // the bot (Python) would crash on it, see Wkqb\Bot\PythonRegex
                $notes[] = ['type' => 'warning', 'text' => 'Der reguläre Ausdruck "' . $reg . '" ist ungültig und wurde entfernt!'];
                continue;
            }
            $newRegs[] = $reg;
            $newOutputs[] = $outputs[$key];
            $newModes[] = $modes[$key] ?? '';
            $newBotNames[] = $botNames[$key] ?? '';
            $newGuestModes[] = $guestModes[$key] ?? '';
        }

        $this->app->db->query(
            'UPDATE `bots` SET `b_kireg` = ?, `b_kiout` = ?, `b_kimode` = ?, `b_kibname` = ?, `b_kigmode` = ?, `b_kifluest` = ? WHERE `b_id` = ?',
            [
                trim(html_entity_decode(implode("\n", $newRegs), ENT_QUOTES, 'UTF-8')),
                trim(html_entity_decode(implode("\n", $newOutputs), ENT_QUOTES, 'UTF-8')),
                trim(html_entity_decode(implode("\n", $newModes), ENT_QUOTES)),
                trim(html_entity_decode(implode("\n", $newBotNames), ENT_QUOTES)),
                trim(html_entity_decode(implode("\n", $newGuestModes), ENT_QUOTES)),
                $this->checked('kifluest'),
                $bot['id'],
            ],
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
        $row = $this->app->db->one('SELECT `b_kireg`, `b_kiout`, `b_kimode`, `b_kibname`, `b_kigmode`, `b_kifluest` FROM `bots` WHERE `b_id` = ?', [$bot['id']]) ?? [];
        $entries = [];
        if (($row['b_kireg'] ?? '') != '') {
            $outputs = explode("\n", trim((string) $row['b_kiout']));
            $modes = explode("\n", trim((string) $row['b_kimode']));
            $botNames = explode("\n", trim((string) $row['b_kibname']));
            $guestModes = explode("\n", trim((string) $row['b_kigmode']));
            foreach (explode("\n", trim((string) $row['b_kireg'])) as $id => $reg) {
                $entries[] = [
                    'reg' => $reg,
                    'output' => $outputs[$id] ?? '',
                    'mode' => $modes[$id] ?? '0',
                    'botName' => $botNames[$id] ?? '0',
                    'guestMode' => $guestModes[$id] ?? '0',
                ];
            }
        }
        return $this->botPage('bots/ki.html.twig', $bot, [
            'whisper' => (int) ($row['b_kifluest'] ?? 0) !== 0,
            'entries' => $entries,
            'notes' => $notes,
        ]);
    }
}
