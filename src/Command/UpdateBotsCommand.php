<?php

declare(strict_types=1);

namespace Wkqb\Command;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;
use Wkqb\App;

/**
 * Restarts running bots with an outdated image right away, e.g. after an urgent fix (otherwise cron:supervise-bots
 * does it after the nightly maintenance). Their pods are deleted; cron:supervise-bots starts them again within
 * 5 minutes, with at most 10 starts per run.
 */
#[AsCommand('bots:update', 'Startet laufende Bots mit veraltetem Image neu')]
final class UpdateBotsCommand
{
    public function __construct(private readonly App $app)
    {
    }

    public function __invoke(
        OutputInterface $output,
        #[Option('Nur anzeigen, welche Bots ein altes Image haben')] bool $dryRun = false,
        #[Option('Höchstens so viele Bots neu starten')] int $limit = 10,
    ): int {
        $lines = $this->app->bots->updateImages(max(0, $limit), $dryRun);
        foreach ($lines === [] ? ['Alle laufenden Bots haben das aktuelle Image.'] : $lines as $line) {
            $output->writeln($line, OutputInterface::OUTPUT_RAW);
        }
        return Command::SUCCESS;
    }
}
