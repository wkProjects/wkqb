<?php

declare(strict_types=1);

namespace Wkqb\Controller;

use Symfony\Component\HttpFoundation\Response;
use WkProjects\WebCore\Database;
use WkProjects\WebCore\Users;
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

        // Whoever is removed may know the bot id and could add the bot again with it, so it gets a new one.
        $managers = $this->managersToRemove($bot['id']);
        $hasNewId = false;
        if ($managers !== []) {
            $busy = $this->busy($bot['id'], 'keine neue ID bekommen');
            if ($busy !== null) {
                $notes[] = ['type' => 'error', 'text' => $busy . ' Deshalb wurde kein Verwalter entfernt.'];
                $failed = true;
            } else {
                $oldId = $bot['id'];
                [$removed, $bot['id']] = $db->transaction(function (Database $db) use ($oldId, $managers): array {
                    $removed = $this->removeManagers($db, $oldId, array_keys($managers));
                    return [$removed, $removed === null || $removed === [] ? $oldId : $this->app->bots->changeId($oldId)];
                });
                if ($removed === null) {
                    // another request just replaced the id or deleted the bot: show the current state
                    return $this->redirectToRoute('member_master', ['id' => $id]);
                }
                foreach ($managers as $managerId => $nick) {
                    if (in_array($managerId, $removed, true)) {
                        $notes[] = ['type' => 'success', 'text' => "Der User {$nick} ist kein Verwalter mehr!"];
                    } else {
                        $notes[] = ['type' => 'error', 'text' => "Der User {$nick} ist jetzt Master des Bots und bleibt Verwalter!"];
                        $failed = true;
                    }
                }
                if ($removed !== []) {
                    $hasNewId = true;
                    $notes[] = ['type' => 'success', 'text' => 'Der Bot hat eine neue ID bekommen, die alte funktioniert nicht mehr!'];
                }
            }
        }

        if ($this->post('newid') === '1' && !$hasNewId) {
            $busy = $this->busy($bot['id'], 'keine neue ID bekommen');
            if ($busy !== null) {
                $notes[] = ['type' => 'error', 'text' => $busy];
                $failed = true;
            } else {
                $oldId = $bot['id'];
                $bot['id'] = $db->transaction(fn (): string => $this->app->bots->changeId($oldId));
            }
        }

        $newMaster = Users::normalizeNick($this->post('newmaster'));
        if ($newMaster !== '') {
            $result = $this->transfer($bot['id'], $newMaster);
            if (is_string($result)) {
                $notes[] = ['type' => 'error', 'text' => $result];
                $failed = true;
            } else {
                $bot['master'] = $result;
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

    /**
     * The managers ticked in the form, identified by their user id; the master can't remove themselves.
     *
     * @return array<int, string> user id => nick
     */
    private function managersToRemove(string $botId): array
    {
        $managers = [];
        foreach ($this->postList('managers') as $managerId) {
            $manager = $this->app->db->one(
                'SELECT ub.`u_id`, COALESCE(u.`nick`, ub.`u_name`) AS `nick` FROM `user_bots` ub LEFT JOIN `users` u ON u.`id` = ub.`u_id` WHERE ub.`b_id` = ? AND ub.`u_id` = ?',
                [$botId, (int) $managerId],
            );
            if ($manager !== null && (int) $manager['u_id'] !== $this->userId()) {
                $managers[(int) $manager['u_id']] = (string) $manager['nick'];
            }
        }
        return $managers;
    }

    /** Lock the new master's account and membership until the transfer commits. Returns the ID or a form error. */
    private function transfer(string $botId, string $nick): int|string
    {
        // Lock by ID, like account edits and deletion: locking by nickname takes the locks in another order and can
        // deadlock with them. Look the ID up before the transaction, so its first read is the locking one.
        $userId = $this->app->db->value('SELECT `id` FROM `users` WHERE `nick` = ?', [$nick]);
        return $this->app->db->transaction(static function (Database $db) use ($botId, $userId): int|string {
            $user = $db->one(
                'SELECT u.`id`, ub.`u_id` FROM `users` u LEFT JOIN `user_bots` ub ON ub.`u_id` = u.`id` AND ub.`b_id` = ?
                 WHERE u.`id` = ? AND u.`banned` = 0 FOR UPDATE',
                [$botId, $userId],
            );
            // Unknown, just deleted or banned: the same answer, so it doesn't reveal a ban
            if ($user === null) {
                return 'Der Nick des neuen Masters ist ungültig!';
            }
            if ($user['u_id'] === null) {
                return 'Der neue Master ist kein Verwalter des Bots!';
            }
            $db->query('UPDATE `bots` SET `b_master` = ? WHERE `b_id` = ?', [$user['id'], $botId]);
            return (int) $user['id'];
        });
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
        // Keep the stored name as a fallback for mappings whose user is missing.
        $managers = [];
        foreach ($db->all(
            'SELECT ub.`u_id`, COALESCE(u.`nick`, ub.`u_name`) AS `nick`, ub.`type` FROM `user_bots` ub LEFT JOIN `users` u ON u.`id` = ub.`u_id` WHERE ub.`b_id` = ? AND ub.`u_id` <> ? ORDER BY `nick`',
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
