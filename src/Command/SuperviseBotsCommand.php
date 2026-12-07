<?php

declare(strict_types=1);

namespace Wkqb\Command;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;
use Wkqb\App;

use function Symfony\Component\Clock\now;

/**
 * Brings the bots' pods in line with what should run (Wkqb\Bot\BotController::supervise(): starts, restarts
 * after crashes and evictions) and removes bot log entries older than 30 days. Run it every 5 minutes.
 * After the nightly maintenance it also restarts bots with an outdated image (BotController::updateImages(),
 * 10 per run; the next run starts them again).
 */
#[AsCommand('cron:supervise-bots', 'Startet Bots, die laufen sollen, und räumt das Bot-Log auf')]
final class SuperviseBotsCommand
{
    public const LOG_DAYS = 30;

    public function __construct(private readonly App $app)
    {
    }

    public function __invoke(OutputInterface $output): int
    {
        // the Webkicks servers restart at night; bots are left alone meanwhile
        $now = now();
        if ($now->format('H') === '04' && (int) $now->format('i') >= 25 && (int) $now->format('i') < 35) {
            $output->writeln('Nächtlicher Neustart der Chatserver, nichts zu tun.');
            return Command::SUCCESS;
        }

        foreach ($this->app->bots->supervise($now) as $line) {
            $output->writeln($line);
        }
        if (self::isUpdateTime($now)) {
            foreach ($this->app->bots->updateImages() as $line) {
                $output->writeln($line, OutputInterface::OUTPUT_RAW);
            }
        }
        $deleted = $this->app->log->deleteOlderThan(self::LOG_DAYS);
        $output->writeln("{$deleted} alte Log-Einträge gelöscht", OutputInterface::VERBOSITY_VERBOSE);
        return Command::SUCCESS;
    }

    /**
     * 04:35 to 05:59: the bots have just lost their chat session in the maintenance anyway, and the chats are
     * quietest. 17 runs with 10 restarts each.
     */
    public static function isUpdateTime(\DateTimeImmutable $now): bool
    {
        $minutes = (int) $now->format('G') * 60 + (int) $now->format('i');
        return $minutes >= 4 * 60 + 35 && $minutes < 6 * 60;
    }
}
