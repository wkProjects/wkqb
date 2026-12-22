<?php

declare(strict_types=1);

namespace Wkqb\Command;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;
use Wkqb\App;
use WkProjects\WebCore\CronLog;
use Wkqb\Kubernetes\KubernetesException;

use function Symfony\Component\Clock\now;

/**
 * Deletes bots whose chat no longer exists on Webkicks (HTTP 404) or is blocked ("Chat gesperrt."), like
 * cron:cleanup-chats of wkstats. Network errors, timeouts and any other status are skipped, never treated as
 * "chat gone". Running bots are never deleted: they are logged in, so the chat exists. If Kubernetes can't be
 * asked whether a bot runs, nothing is deleted.
 * Every line goes to the output and (except with --dry-run) to the table cron_logs (WkProjects\WebCore\CronLog); a run first
 * deletes the entries older than CronLog::KEEP_DAYS.
 */
#[AsCommand(self::NAME, 'Löscht Bots, deren Chat es bei Webkicks nicht mehr gibt oder gesperrt ist')]
final class CleanupBotsCommand
{
    public const NAME = 'cron:cleanup-bots';

    /**
     * Safety net: if more bots look gone than this in one run, Webkicks is probably having
     * problems, so nothing gets deleted. Delete them with --expect if the list in the log is right.
     */
    private const MAX_DELETIONS_PER_RUN = 10;
    /** Seconds per request to Webkicks */
    private const TIMEOUT = 20;

    private OutputInterface $output;
    private CronLog $cronLog;
    private bool $dryRun = false;

    public function __construct(private readonly App $app)
    {
    }

    public function __invoke(
        OutputInterface $output,
        #[Option('Nur anzeigen, was passieren würde; nichts löschen')] bool $dryRun = false,
        #[Option('Nach Prüfung eines --dry-run: nur löschen, wenn genau so viele Bots betroffen sind, auch über dem Limit pro Lauf')] ?int $expect = null,
    ): int {
        $this->output = $output;
        $this->dryRun = $dryRun;
        $this->cronLog = new CronLog($this->app->db, self::NAME);
        if (!$dryRun) {
            $output->writeln($this->cronLog->deleteOld() . ' alte Log-Einträge gelöscht', OutputInterface::VERBOSITY_VERBOSE);
        }

        $gone = [];
        $states = [];   // several bots can be in the same chat
        foreach ($this->app->db->all('SELECT `b_id`, `b_server`, `b_cid`, `b_name` FROM `bots` ORDER BY `b_id`') as $bot) {
            $id = (string) $bot['b_id'];
            $server = (string) $bot['b_server'];
            $cid = (string) $bot['b_cid'];
            $chat = "https://server{$server}.webkicks.de/{$cid}";
            $state = $states["{$server}/{$cid}"] ??= $this->app->chats->chatState($server, $cid, self::TIMEOUT);
            $reason = match ($state) {
                'missing' => '404',
                'locked' => 'gesperrt',
                default => null,
            };
            if ($reason === null) {
                if ($state === 'unknown') {
                    $this->log("übersprungen, Webkicks antwortet nicht wie erwartet: {$chat} (Bot {$id})");
                }
                continue;
            }
            try {
                $running = $this->app->bots->isRunning($id);
            } catch (KubernetesException $e) {
                $this->log('ABGEBROCHEN, nichts gelöscht: Kubernetes nicht erreichbar (' . $e->getMessage() . ')');
                return Command::FAILURE;
            }
            if ($running) {
                $this->log("übersprungen, {$reason}, aber der Bot läuft: {$chat} (Bot {$id})");
                continue;
            }
            $gone[$id] = "{$chat} ({$reason}), Bot {$bot['b_name']}";
        }

        $count = count($gone);
        $abort = match (true) {
            $expect !== null && $count !== $expect => "{$count} Bots wären gelöscht worden, erwartet waren {$expect} (--expect)",
            $expect === null && !$dryRun && $count > self::MAX_DELETIONS_PER_RUN => "{$count} Bots wären gelöscht worden (Limit " . self::MAX_DELETIONS_PER_RUN . "); nach Prüfung mit --dry-run: --expect={$count}",
            default => null,
        };
        if ($abort !== null) {
            $this->log("ABGEBROCHEN, nichts gelöscht: {$abort}");
            foreach ($gone as $id => $reason) {
                $this->log("  {$reason} ({$id})");
            }
            return Command::FAILURE;
        }

        foreach ($gone as $id => $reason) {
            $this->log(($dryRun ? 'würde löschen: ' : 'gelöscht: ') . "{$reason} ({$id})");
            if (!$dryRun) {
                $this->app->bots->delete((string) $id);   // all-digit ids are int keys
            }
        }
        if ($dryRun && $expect === null && $count > self::MAX_DELETIONS_PER_RUN) {
            $this->log('Mehr als ' . self::MAX_DELETIONS_PER_RUN . " Bots: ein normaler Lauf bricht ab. Wenn die Liste stimmt: bin/console cron:cleanup-bots --expect={$count}");
        }
        return Command::SUCCESS;
    }

    private function log(string $message): void
    {
        $line = now()->format(\DateTimeInterface::ATOM) . ($this->dryRun ? ' [dry-run] ' : ' ') . $message;
        // Raw: chat addresses and names must not be read as console formatting tags
        $this->output->writeln($line, OutputInterface::OUTPUT_RAW);
        if ($this->dryRun) {
            return;
        }
        $this->cronLog->write($message);
    }
}
