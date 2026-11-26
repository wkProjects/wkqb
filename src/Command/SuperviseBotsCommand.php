<?php

declare(strict_types=1);

namespace Wkqb\Command;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Wkqb\App;

/**
 * Every few minutes: brings the bots' pods in line with what should run (Wkqb\Bot\BotController::supervise():
 * starts, restarts after crashes and evictions) and removes bot log entries older than 30 days.
 */
#[AsCommand(name: 'bots:supervise', description: 'Startet Bots, die laufen sollen, und räumt das Bot-Log auf')]
final class SuperviseBotsCommand extends Command
{
    public const LOG_DAYS = 30;

    public function __construct(private readonly App $app)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        // the Webkicks servers restart at night; bots are left alone meanwhile
        $now = new \DateTimeImmutable();
        if ($now->format('H') === '04' && (int) $now->format('i') >= 25 && (int) $now->format('i') < 35) {
            $output->writeln('Nächtlicher Neustart der Chatserver, nichts zu tun.');
            return Command::SUCCESS;
        }

        foreach ($this->app->bots->supervise($now) as $line) {
            $output->writeln($line);
        }
        $deleted = $this->app->log->deleteOlderThan(self::LOG_DAYS);
        $output->writeln("{$deleted} alte Log-Einträge gelöscht", OutputInterface::VERBOSITY_VERBOSE);
        return Command::SUCCESS;
    }
}
