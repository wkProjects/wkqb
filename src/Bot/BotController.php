<?php

declare(strict_types=1);

namespace Wkqb\Bot;

use WkProjects\WebCore\Database;
use Wkqb\Kubernetes\BotManifests;
use Wkqb\Kubernetes\Client as KubernetesClient;
use Wkqb\Kubernetes\ImageRegistry;
use Wkqb\Webkicks\ChatFactory;
use wkprojects\wkapi\Constants;
use wkprojects\wkapi\Exception\ApiException;
use wkprojects\wkapi\Exception\WkApiException;

use function Symfony\Component\Clock\now;

/**
 * Starts and stops bots and watches over them (cron job).
 *
 * A bot runs as a bare Pod that Kubernetes never restarts (BotManifests::pod()). Whether it should
 * run is stored in the database: `b_running` (set by the login/logout buttons) or `b_autostart`.
 * supervise() compares that with the pods: it restarts bots after a crash (at most MAX_CRASHES
 * within CRASH_WINDOW, then they stay off), after the cluster ended their pod, or when their pod
 * is missing. A bot whose chat login fails is only switched off after MAX_LOGIN_FAILURES runs
 * within LOGIN_FAILURE_WINDOW, as Webkicks can look like it rejects the credentials while it
 * restarts (nightly maintenance).
 *
 * Pods pull the image only when they start, and bots now stay logged in for months, so updateImages()
 * restarts those whose image is older than what their tag points to (nightly, see SuperviseBotsCommand).
 */
final class BotController
{
    public const MAX_CRASHES = 3;
    public const CRASH_WINDOW = 86400;
    public const MAX_LOGIN_FAILURES = 3;
    /** The cron job runs every 5 minutes, so this covers 3 runs with some slack */
    public const LOGIN_FAILURE_WINDOW = 1800;

    /**
     * A bot receives if it read something from its chat stream within this many seconds. It reports that about once
     * a minute, and Webkicks sends a keep-alive every minute, so this allows for some lost reports and for one login
     * after a dead stream (the bot notices that after 3 minutes).
     */
    public const RECEIVING_WINDOW = 300;

    /** Logger of the crash entries in the bot log; they are counted for MAX_CRASHES */
    public const CRASH_LOGGER = 'Absturz';
    public const SUPERVISOR_LOGGER = 'Überwachung';
    /** Logger of the failed chat logins of supervise(); they are counted for MAX_LOGIN_FAILURES */
    public const LOGIN_FAILURE_LOGGER = 'Chat-Login';

    /** @var array<string, list<BotPod>>|null pods by bot id, fetched once per request */
    private ?array $pods = null;

    /**
     * @param \Closure(string $nonce, string $encrypted): string $decryptPassword
     * @param string $siteUrl of the web interface, for the bots' config URL
     */
    public function __construct(
        private readonly Database $db,
        private readonly KubernetesClient $kubernetes,
        private readonly ImageRegistry $registry,
        private readonly ChatFactory $chats,
        private readonly BotLog $log,
        private readonly \Closure $decryptPassword,
        private readonly string $siteUrl,
    ) {
    }

    /**
     * A new, unused bot id: 10 hex characters from a CSPRNG. Knowing the id is enough to add the
     * bot to an account and to download its config, so it must not be guessable.
     */
    public function newId(): string
    {
        do {
            $id = bin2hex(random_bytes(5));
        } while ($this->db->exists('SELECT `b_id` FROM `bots` WHERE `b_id` = ?', [$id]));
        return $id;
    }

    /**
     * Gives the bot a new id, so the old one can't be used to add it to an account any more. Its managers, log and
     * points stay. Call it inside a transaction; callers make sure the bot isn't running (isRunning()), as its pod
     * still uses the old id.
     *
     * @return string the new id
     */
    public function changeId(string $oldId): string
    {
        $newId = $this->newId();
        $this->db->query('UPDATE `bots` SET `b_id` = ? WHERE `b_id` = ?', [$newId, $oldId]);
        $this->db->query('UPDATE `user_bots` SET `b_id` = ? WHERE `b_id` = ?', [$newId, $oldId]);
        $this->db->query('UPDATE `system_logs` SET `bot` = ? WHERE `bot` = ?', [$newId, $oldId]);
        $this->db->query('UPDATE `points` SET `b_id` = ? WHERE `b_id` = ?', [$newId, $oldId]);
        return $newId;
    }

    public function isRunning(string $botId): bool
    {
        foreach ($this->pods()[$botId] ?? [] as $pod) {
            if ($pod->state === BotPodState::Running) {
                return true;
            }
        }
        return false;
    }

    /** @return list<string> ids of the running bots */
    public function runningBotIds(): array
    {
        return array_values(array_filter(array_map('strval', array_keys($this->pods())), $this->isRunning(...)));
    }

    /**
     * The active bots for monitoring. Unlike in runningBotIds(), a bot whose pod is still starting is counted
     * separately: if the image can't be pulled, supervise() replaces the stuck pods with new ones again and again.
     *
     * "receiving" are those of the running bots that read something from their chat in the last RECEIVING_WINDOW
     * seconds (received()). A running pod alone doesn't say that: the bot may be logging in again and again, or
     * Webkicks may have stopped sending. So receiving is never more than running, and less means that some bot has
     * lost its chat. A bot that has just started isn't receiving until its first report, a minute later, and a bot
     * too old to report it never is.
     *
     * @return array{running: int, starting: int, receiving: int}
     */
    public function countByState(): array
    {
        $counts = ['running' => 0, 'starting' => 0, 'receiving' => 0];
        $running = [];
        foreach ($this->pods() as $botId => $pods) {
            $active = array_filter($pods, static fn (BotPod $pod): bool => $pod->state === BotPodState::Running);
            if ($active === []) {
                continue;
            }
            if (array_any($active, static fn (BotPod $pod): bool => $pod->started)) {
                $counts['running']++;
                $running[] = (string) $botId;
            } else {
                $counts['starting']++;
            }
        }
        if ($running !== []) {
            $counts['receiving'] = (int) $this->db->value(
                'SELECT COUNT(*) FROM `bots` WHERE `b_id` IN (' . implode(', ', array_fill(0, count($running), '?')) . ')
                 AND `b_received` > NOW() - INTERVAL ? SECOND',
                [...$running, self::RECEIVING_WINDOW],
            );
        }
        return $counts;
    }

    /**
     * The bot's sign of life: it read something from its chat stream $secondsAgo, by its own report
     * (/api/stats.php). That is any line, also the keep-alive Webkicks sends every minute, so the time says whether
     * the bot is connected, not whether somebody is chatting. Only the latest time is kept.
     */
    public function received(string $botId, int $secondsAgo): void
    {
        $this->db->query('UPDATE `bots` SET `b_received` = NOW() - INTERVAL ? SECOND WHERE `b_id` = ?', [$secondsAgo, $botId]);
    }

    /**
     * Deletes the bot, its managers' assignments and its points. Callers make sure it isn't running (isRunning());
     * a leftover pod and secret are removed by the next supervise().
     */
    public function delete(string $botId): void
    {
        $this->db->transaction(static function (Database $db) use ($botId): void {
            $db->query('DELETE FROM `bots` WHERE `b_id` = ?', [$botId]);
            $db->query('DELETE FROM `user_bots` WHERE `b_id` = ?', [$botId]);
            $db->query('DELETE FROM `points` WHERE `b_id` = ?', [$botId]);
        });
    }

    /**
     * Checks the chat credentials, then creates the bot's Secret and Pod.
     *
     * The chat account may still be logged in, e.g. after a crash without logout: the bot logs in
     * again anyway.
     *
     * @return true|string true, or "nobot", "isloggedin" (running or still stopping),
     *                     "wrongdata" (chat or credentials wrong), "error" (Webkicks not reachable
     *                     or its answer not understood)
     */
    public function start(string $botId): true|string
    {
        $bot = $this->db->one(
            'SELECT `b_server`, `b_cid`, `b_name`, `b_sodium_pw`, `b_sodium_nonce`, `b_debug`, `b_branch` FROM `bots` WHERE `b_id` = ?',
            [$botId],
        );
        if ($bot === null) {
            return 'nobot';
        }
        $pods = $this->fetchPods($botId);
        foreach ($pods as $pod) {
            if ($pod->state->isActive()) {
                return 'isloggedin';
            }
        }

        $server = (string) $bot['b_server'];
        $chat = (string) $bot['b_cid'];
        $name = (string) $bot['b_name'];
        $password = ($this->decryptPassword)((string) $bot['b_sodium_nonce'], (string) $bot['b_sodium_pw']);
        try {
            $status = $this->chats->chat($server, $chat, $name, $password)->checkUser();
        } catch (ApiException $e) {
            ChatFactory::logFailure($e);
            return 'error';
        } catch (WkApiException | \InvalidArgumentException) {
            return 'wrongdata';
        }
        if ($status === Constants::USER_NOT_FOUND || $status === Constants::USER_CREDENTIALS_INCORRECT) {
            return 'wrongdata';
        }
        if ($status !== Constants::USER_CREDENTIALS_CORRECT && $status !== Constants::USER_CREDENTIALS_CORRECT_AND_LOGGED_IN) {
            error_log("Webkicks: unknown user status {$status} for bot {$botId}");
            return 'error';
        }

        // an ended pod would block the name
        foreach ($pods as $pod) {
            $this->kubernetes->delete('Pod', $pod->name, 0);
        }
        $this->kubernetes->apply(BotManifests::secret($botId, $server, $chat, $name, $password, $this->siteUrl));
        $this->kubernetes->create(BotManifests::pod($botId, $server, $chat, $name, BotManifests::image($bot['b_branch'] ?? null), (int) $bot['b_debug'] === 1));
        $this->db->query('UPDATE `bots` SET `b_running` = 1 WHERE `b_id` = ?', [$botId]);
        $this->pods = null;
        return true;
    }

    /**
     * Stops the bot (the pod gets the usual grace period, so the bot can log out of the chat).
     *
     * @return true|string true, or "nobot", "notloggedin"
     */
    public function stop(string $botId): true|string
    {
        if (!$this->db->exists('SELECT `b_id` FROM `bots` WHERE `b_id` = ?', [$botId])) {
            return 'nobot';
        }
        $this->db->query('UPDATE `bots` SET `b_running` = 0 WHERE `b_id` = ?', [$botId]);

        $pods = $this->fetchPods($botId);
        foreach ($pods as $pod) {
            if ($pod->state !== BotPodState::Stopping) {
                $this->kubernetes->delete('Pod', $pod->name, $pod->state === BotPodState::Running ? null : 0);
            }
        }
        $this->kubernetes->delete('Secret', BotManifests::name($botId));
        $this->pods = null;
        return array_any($pods, static fn (BotPod $pod): bool => $pod->state === BotPodState::Running) ? true : 'notloggedin';
    }

    /**
     * The cron job: brings the pods in line with what should run.
     *
     * @param int $maxStarts starts per run, so one run can't take too long
     * @return list<string> what was done, for the cron output
     */
    public function supervise(\DateTimeImmutable $now, int $maxStarts = 10): array
    {
        $report = [];
        $bots = [];
        foreach ($this->db->all('SELECT `b_id`, `b_running`, `b_autostart` FROM `bots`') as $row) {
            $bots[(string) $row['b_id']] = ['running' => (int) $row['b_running'] === 1, 'autostart' => (int) $row['b_autostart'] === 1];
        }

        $this->pods = null;
        $allPods = $this->pods($now);

        // pods of bots that were deleted or got a new id
        foreach ($allPods as $botId => $pods) {
            $botId = (string) $botId; // all-digit ids become int keys
            if (isset($bots[$botId])) {
                continue;
            }
            foreach ($pods as $pod) {
                if ($pod->state !== BotPodState::Stopping) {
                    $this->kubernetes->delete('Pod', $pod->name, $pod->state === BotPodState::Running ? null : 0);
                }
            }
            $this->kubernetes->delete('Secret', BotManifests::name($botId));
            $report[] = "{$botId}: Pod eines unbekannten Bots entfernt";
        }

        $starts = 0;
        foreach ($bots as $botId => $wanted) {
            $botId = (string) $botId;
            $pods = $allPods[$botId] ?? [];
            $states = array_map(static fn (BotPod $pod): BotPodState => $pod->state, $pods);
            if (in_array(BotPodState::Running, $states, true) || in_array(BotPodState::Stopping, $states, true)) {
                continue;
            }

            $shouldRun = $wanted['running'] || $wanted['autostart'];
            $afterCrash = false;
            foreach ($pods as $pod) {
                $this->kubernetes->delete('Pod', $pod->name, 0);
                [$shouldRun, $afterCrash] = $this->handleEndedPod($botId, $pod, $wanted, $shouldRun, $report);
            }
            if (!$shouldRun) {
                continue;
            }
            if ($starts >= $maxStarts) {
                $report[] = "{$botId}: Start auf den nächsten Lauf verschoben";
                continue;
            }

            $result = $this->start($botId);
            if ($result === true) {
                $starts++;
                $this->log->write($botId, 'INFO', self::SUPERVISOR_LOGGER, $afterCrash ? 'Bot nach Absturz neu gestartet.' : 'Bot gestartet.');
                $report[] = "{$botId}: gestartet";
            } elseif ($result === 'wrongdata') {
                $this->log->write($botId, 'WARN', self::LOGIN_FAILURE_LOGGER, 'Chat-Login fehlgeschlagen.');
                if ($this->log->countRecent($botId, self::LOGIN_FAILURE_LOGGER, self::LOGIN_FAILURE_WINDOW) >= self::MAX_LOGIN_FAILURES) {
                    $this->db->query('UPDATE `bots` SET `b_running` = 0, `b_autostart` = 0 WHERE `b_id` = ?', [$botId]);
                    $this->log->write($botId, 'ERROR', self::SUPERVISOR_LOGGER, sprintf(
                        'Chat-Login %d-mal fehlgeschlagen, der Bot wird nicht mehr automatisch gestartet. Bitte prüfe die Zugangsdaten.',
                        self::MAX_LOGIN_FAILURES,
                    ));
                    $report[] = "{$botId}: Chat-Login fehlgeschlagen, automatische Starts gestoppt";
                } else {
                    $report[] = "{$botId}: Chat-Login fehlgeschlagen, neuer Versuch beim nächsten Lauf";
                }
            } elseif ($result === 'error') {
                $this->log->write($botId, 'ERROR', self::SUPERVISOR_LOGGER, 'Webkicks ist nicht erreichbar, neuer Versuch beim nächsten Lauf.');
                $report[] = "{$botId}: Webkicks nicht erreichbar";
            }
        }
        return $report;
    }

    /**
     * Restarts running bots whose image is older than what its tag points to in the registry: the pod is
     * deleted (the bot logs out) and supervise() starts the bot again with the current image in its next run.
     * If the registry can't be asked, nothing is restarted.
     *
     * @param int $max restarts per call, so not every bot is offline at the same time
     * @return list<string> what was done, for the command output
     */
    public function updateImages(int $max = 10, bool $dryRun = false): array
    {
        $wanted = [];
        foreach ($this->db->all('SELECT `b_id` FROM `bots` WHERE `b_running` = 1 OR `b_autostart` = 1') as $row) {
            $wanted[(string) $row['b_id']] = true;
        }

        $report = [];
        /** @var array<string, string|false> $digests by tag; false: the registry couldn't tell */
        $digests = [];
        $outdated = 0;
        $this->pods = null;
        foreach ($this->pods() as $botId => $pods) {
            $botId = (string) $botId; // all-digit ids become int keys
            foreach ($pods as $pod) {
                $tag = BotManifests::tag($pod->image);
                if (!isset($wanted[$botId]) || $pod->state !== BotPodState::Running || $pod->imageDigest === null || $tag === null) {
                    continue;
                }
                if (!isset($digests[$tag])) {
                    try {
                        $digests[$tag] = $this->registry->digest(BotManifests::REPOSITORY, $tag);
                    } catch (\RuntimeException $e) {
                        $digests[$tag] = false;
                        $report[] = "Image {$tag}: Registry nicht erreichbar, keine Updates ({$e->getMessage()})";
                    }
                }
                if ($digests[$tag] === false || $digests[$tag] === $pod->imageDigest) {
                    continue;
                }
                if (++$outdated > $max) {
                    continue;
                }
                if ($dryRun) {
                    $report[] = "{$botId}: altes Image ({$tag})";
                    continue;
                }
                $this->kubernetes->delete('Pod', $pod->name);
                $this->log->write($botId, 'INFO', self::SUPERVISOR_LOGGER, 'Bot wird für ein Update neu gestartet.');
                $report[] = "{$botId}: altes Image ({$tag}), wird neu gestartet";
            }
        }
        if ($outdated > $max) {
            $report[] = sprintf('%d weitere Bots mit altem Image, beim nächsten Lauf', $outdated - $max);
        }
        $this->pods = null;
        return $report;
    }

    /**
     * Logs why the pod ended and decides whether the bot is started again.
     *
     * @param array{running: bool, autostart: bool} $wanted
     * @param list<string> $report
     * @return array{bool, bool} whether to start the bot, whether that's after a crash
     */
    private function handleEndedPod(string $botId, BotPod $pod, array $wanted, bool $shouldRun, array &$report): array
    {
        switch ($pod->state) {
            case BotPodState::Crashed:
            case BotPodState::Stuck:
                $this->log->write($botId, 'WARN', self::CRASH_LOGGER, $pod->state === BotPodState::Stuck
                    ? "Bot konnte nicht starten ({$pod->reason})."
                    : 'Bot abgestürzt (' . ($pod->exitCode !== null ? "Exit-Code {$pod->exitCode}, " : '') . "{$pod->reason}).");
                $report[] = "{$botId}: {$pod->state->name} ({$pod->reason})";
                if ($this->log->countRecent($botId, self::CRASH_LOGGER, self::CRASH_WINDOW) >= self::MAX_CRASHES) {
                    $this->db->query('UPDATE `bots` SET `b_running` = 0, `b_autostart` = 0 WHERE `b_id` = ?', [$botId]);
                    $this->log->write($botId, 'ERROR', self::SUPERVISOR_LOGGER, sprintf(
                        'Der Bot ist innerhalb von 24 Stunden %d-mal abgestürzt und wird nicht mehr automatisch gestartet. Bitte prüfe die Einstellungen und starte ihn dann wieder.',
                        self::MAX_CRASHES,
                    ));
                    $report[] = "{$botId}: automatische Neustarts gestoppt";
                    return [false, false];
                }
                return [$shouldRun, true];
            case BotPodState::Exited:
                $this->db->query('UPDATE `bots` SET `b_running` = 0 WHERE `b_id` = ?', [$botId]);
                $this->log->write($botId, 'INFO', self::SUPERVISOR_LOGGER, 'Bot hat sich beendet.');
                $report[] = "{$botId}: beendet";
                return [$wanted['autostart'], false];
            case BotPodState::Disrupted:
                $this->log->write($botId, 'INFO', self::SUPERVISOR_LOGGER, "Bot wurde vom Cluster beendet ({$pod->reason}).");
                $report[] = "{$botId}: vom Cluster beendet ({$pod->reason})";
                return [$shouldRun, false];
            default:
                return [$shouldRun, false];
        }
    }

    /** @return array<string, list<BotPod>> */
    private function pods(?\DateTimeImmutable $now = null): array
    {
        if ($this->pods === null) {
            $this->pods = [];
            $now ??= now();
            foreach ($this->kubernetes->list('Pod', ['app' => 'wkqb']) as $pod) {
                $botId = $pod['metadata']['labels']['id'] ?? null;
                if (is_string($botId) && $botId !== '') {
                    $this->pods[$botId][] = BotPod::fromArray($pod, $now);
                }
            }
        }
        return $this->pods;
    }

    /** @return list<BotPod> fresh from the API, for decisions that change something */
    private function fetchPods(string $botId): array
    {
        return array_map(
            static fn (array $pod): BotPod => BotPod::fromArray($pod, now()),
            $this->kubernetes->list('Pod', BotManifests::selector($botId)),
        );
    }
}
