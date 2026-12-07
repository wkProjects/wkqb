<?php

declare(strict_types=1);

namespace Wkqb\Controller;

use Symfony\Component\HttpFoundation\Response;
use Wkqb\Kubernetes\KubernetesException;
use Wkqb\Text;

/**
 * /admin/master/{id}: settings only the master of a bot can change: new master, chat admins and mods,
 * the ignore list, new bot id, removing managers and deleting the bot.
 *
 * @phpstan-import-type Bot from Controller
 */
final class MasterController extends Controller
{
    public function show(string $id): Response
    {
        $bot = $this->masterBot($id);
        return $bot === null ? $this->redirectToRoute('member_admin_start') : $this->render($bot, []);
    }

    public function save(string $id): Response
    {
        $bot = $this->masterBot($id);
        if ($bot === null) {
            return $this->redirectToRoute('member_admin_start');
        }
        $db = $this->app->db;
        $notes = [];
        $failed = false;

        if ($this->post('newid') === '1') {
            $busy = $this->busy($bot['id'], 'keine neue ID bekommen');
            if ($busy !== null) {
                $notes[] = ['type' => 'error', 'text' => $busy];
                $failed = true;
            } else {
                $newId = $this->app->bots->newId();
                $oldId = $bot['id'];
                $db->transaction(function ($db) use ($newId, $oldId) {
                    $db->query('UPDATE `bots` SET `b_id` = ? WHERE `b_id` = ?', [$newId, $oldId]);
                    $db->query('UPDATE `user_bots` SET `b_id` = ? WHERE `b_id` = ?', [$newId, $oldId]);
                    $db->query('UPDATE `system_logs` SET `bot` = ? WHERE `bot` = ?', [$newId, $oldId]);
                    $db->query('UPDATE `points` SET `b_id` = ? WHERE `b_id` = ?', [$newId, $oldId]);
                });
                $bot['id'] = $newId;
            }
        }

        // managers are identified by their user id; the master can't remove themselves
        foreach ($this->postList('managers') as $managerId) {
            $manager = $db->one(
                'SELECT ub.`u_id`, COALESCE(u.`u_nick`, ub.`u_name`) AS `nick` FROM `user_bots` ub LEFT JOIN `users` u ON u.`u_id` = ub.`u_id` WHERE ub.`b_id` = ? AND ub.`u_id` = ?',
                [$bot['id'], (int) $managerId],
            );
            if ($manager === null || (int) $manager['u_id'] === $this->userId()) {
                continue;
            }
            $db->query('DELETE FROM `user_bots` WHERE `u_id` = ? AND `b_id` = ?', [$manager['u_id'], $bot['id']]);
            $notes[] = ['type' => 'success', 'text' => 'Der User ' . $manager['nick'] . ' ist kein Verwalter mehr!'];
        }

        $newMaster = $this->post('newmaster');
        if (!empty($newMaster)) {
            $user = $db->one('SELECT `u_id` FROM `users` WHERE `u_nick` = ?', [$newMaster]);
            if ($user === null) {
                $notes[] = ['type' => 'error', 'text' => 'Der Nick des neuen Masters ist ungültig!'];
                $failed = true;
            } elseif (!$db->exists('SELECT `u_id` FROM `user_bots` WHERE `b_id` = ? AND `u_id` = ?', [$bot['id'], $user['u_id']])) {
                $notes[] = ['type' => 'error', 'text' => 'Der neue Master ist kein Verwalter des Bots!'];
                $failed = true;
            } else {
                $db->query('UPDATE `bots` SET `b_master` = ? WHERE `b_id` = ?', [$user['u_id'], $bot['id']]);
                $bot['master'] = (int) $user['u_id'];
            }
        }

        if ($this->post('delbot') === '1') {
            $busy = $this->busy($bot['id'], 'nicht gelöscht werden');
            if ($busy !== null) {
                $notes[] = ['type' => 'error', 'text' => $busy];
                $failed = true;
            } else {
                $this->app->bots->delete($bot['id']);
                return $this->redirectToRoute('member_admin_start');
            }
        }

        $chatmaster = trim($this->post('botha'));
        if (mb_strlen($chatmaster) > 20) {
            $notes[] = ['type' => 'error', 'text' => 'Der Name des Bot-Hauptadmins darf höchstens 20 Zeichen lang sein!'];
            $failed = true;
        } else {
            $db->query(
                'UPDATE `bots` SET `b_chatmaster` = ?, `b_admins` = ?, `b_mods` = ?, `b_ignored` = ? WHERE `b_id` = ?',
                [$chatmaster, self::chatNames($this->post('admins')), self::chatNames($this->post('mods')), self::chatNames($this->post('ignored')), $bot['id']],
            );
        }
        if (!$failed) {
            $notes[] = ['type' => 'success', 'text' => 'Die Einstellungen wurden gespeichert!'];
        }
        return $this->render($bot, $notes);
    }

    /**
     * The bot if it belongs to the user and they are its master.
     *
     * @return Bot|null
     */
    private function masterBot(string $id): ?array
    {
        $bot = $this->ownBot($id);
        return $bot === null || $bot['master'] !== $this->userId() ? null : $bot;
    }

    /** Chat names, one per line (older versions stored them colon-separated). */
    private static function chatNames(string $value): string
    {
        $names = array_filter(array_map('trim', preg_split('/[:\r\n]+/', $value) ?: []), static fn (string $name) => $name !== '');
        return implode("\n", Text::uniqueCaseInsensitive($names));
    }

    /**
     * @param Bot $bot
     * @param list<array{type: string, text: string}> $notes
     */
    private function render(array $bot, array $notes): Response
    {
        $db = $this->app->db;
        $row = $db->one('SELECT `b_chatmaster`, `b_admins`, `b_mods`, `b_ignored` FROM `bots` WHERE `b_id` = ?', [$bot['id']]) ?? [];
        // the current nick of each manager (user_bots.u_name is the nick at the time of adding)
        $managers = [];
        foreach ($db->all(
            'SELECT ub.`u_id`, COALESCE(u.`u_nick`, ub.`u_name`) AS `nick`, ub.`type` FROM `user_bots` ub LEFT JOIN `users` u ON u.`u_id` = ub.`u_id` WHERE ub.`b_id` = ? AND ub.`u_id` <> ? ORDER BY `nick`',
            [$bot['id'], $this->userId()],
        ) as $manager) {
            $managers[] = ['id' => (int) $manager['u_id'], 'nick' => (string) $manager['nick'], 'viaId' => $manager['type'] === 'id'];
        }
        return $this->botPage('bots/master.html.twig', $bot, [
            'form' => [
                'chatmaster' => (string) ($row['b_chatmaster'] ?? ''),
                'admins' => str_replace(':', PHP_EOL, (string) ($row['b_admins'] ?? '')),
                'mods' => str_replace(':', PHP_EOL, (string) ($row['b_mods'] ?? '')),
                'ignored' => str_replace(':', PHP_EOL, (string) ($row['b_ignored'] ?? '')),
            ],
            'managers' => $managers,
            'notes' => $notes,
        ]);
    }

    /**
     * Why the bot can't get a new id or be deleted now (it's running, or Kubernetes can't be asked),
     * null if it can.
     */
    private function busy(string $botId, string $action): ?string
    {
        try {
            return $this->app->bots->isRunning($botId) ? "Der Bot kann {$action}, solange er eingeloggt ist!" : null;
        } catch (KubernetesException $e) {
            error_log('Kubernetes: ' . $e->getMessage());
            return "Der Bot kann gerade {$action}, weil sich nicht prüfen lässt, ob er läuft. Bitte versuche es später noch einmal.";
        }
    }
}
