<?php

declare(strict_types=1);

namespace Wkqb\Controller;

use Wkqb\Http\Response;

/**
 * /admin/cmds/{id}: custom commands (name, output, whisper mode, minimum level).
 *
 * @phpstan-import-type Bot from Controller
 */
final class CmdsController extends Controller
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

        $row = $this->app->db->fetch('SELECT `b_cmdsign` FROM `bots` WHERE `b_id` = ?', [$bot['id']]) ?? [];
        $commandSign = (string) ($row['b_cmdsign'] ?? '');
        $outputs = self::postList('cmdout');
        $whispers = self::postList('cmdfluest');
        $levels = self::postList('cmdlevel');
        $newNames = $newOutputs = $newWhispers = $newLevels = [];
        foreach (self::postList('cmdname') as $key => $name) {
            if (trim($name) === '' || trim($outputs[$key] ?? '') === '') {
                continue; // an empty name or output deletes the command
            }
            $newNames[] = strtolower(str_replace($commandSign, '', $name));
            $newOutputs[] = $outputs[$key];
            $newWhispers[] = $whispers[$key] ?? '';
            $newLevels[] = $levels[$key] ?? '';
        }

        $this->app->db->run(
            'UPDATE `bots` SET `b_owncmds` = ?, `b_cmdout` = ?, `b_cmdfluest` = ?, `b_cmdlevel` = ? WHERE `b_id` = ?',
            [trim(implode("\n", $newNames)), trim(implode("\n", $newOutputs)), trim(implode("\n", $newWhispers)), trim(implode("\n", $newLevels)), $bot['id']],
        );
        return $this->render($bot, [['type' => 'success', 'text' => 'Die Einstellungen wurden gespeichert!']]);
    }

    /**
     * @param Bot $bot
     * @param list<array{type: string, text: string}> $notes
     */
    private function render(array $bot, array $notes): Response
    {
        $row = $this->app->db->fetch('SELECT `b_owncmds`, `b_cmdout`, `b_cmdfluest`, `b_cmdlevel` FROM `bots` WHERE `b_id` = ?', [$bot['id']]) ?? [];
        $commands = [];
        if (($row['b_owncmds'] ?? '') != '') {
            $outputs = explode("\n", (string) $row['b_cmdout']);
            $whispers = explode("\n", (string) $row['b_cmdfluest']);
            $levels = explode("\n", (string) $row['b_cmdlevel']);
            foreach (explode("\n", trim((string) $row['b_owncmds'])) as $id => $name) {
                $commands[] = [
                    'name' => $name,
                    'output' => $outputs[$id] ?? '',
                    'whisper' => $whispers[$id] ?? '0',
                    'level' => $levels[$id] ?? '0',
                ];
            }
        }
        return $this->botPage('bots/cmds.html.twig', $bot, ['commands' => $commands, 'notes' => $notes]);
    }
}
