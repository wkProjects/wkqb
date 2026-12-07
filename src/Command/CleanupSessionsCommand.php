<?php

declare(strict_types=1);

namespace Wkqb\Command;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;
use Wkqb\App;
use Wkqb\Session;

/**
 * Deletes the expired login sessions from the table sessions (Wkqb\Session). Requests don't do it
 * (gc_probability 0), so this has to run regularly, e.g. once an hour; expired sessions don't work even before.
 * The same file in wkqb-web and wkstats, except for the namespace.
 */
#[AsCommand(self::NAME, 'Löscht abgelaufene Login-Sitzungen')]
final class CleanupSessionsCommand
{
    public const NAME = 'cron:cleanup-sessions';

    public function __construct(private readonly App $app)
    {
    }

    public function __invoke(OutputInterface $output): int
    {
        $output->writeln(Session::deleteExpired($this->app->db) . ' abgelaufene Sitzungen gelöscht');
        return Command::SUCCESS;
    }
}
