<?php

declare(strict_types=1);

namespace Wkqb\Command;

use RuntimeException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\ConsoleOutputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Wkqb\App;
use Wkqb\Migrations;

/**
 * Applies the pending migrations (migrations/README.md). Runs as the post-deployment command in Coolify, in the
 * new container: "php /var/www/bin/console db:migrate". Fails (exit code 1) if a migration fails.
 * The same file in wkqb-web and wkstats, except for the namespace.
 */
#[AsCommand('db:migrate', 'Bringt das Datenbankschema auf den Stand der Migrationen in migrations/')]
final class MigrateCommand
{
    public function __construct(private readonly App $app)
    {
    }

    public function __invoke(
        OutputInterface $output,
        #[Option('Nur anzeigen, welche Migrationen noch fehlen; nichts ausführen')] bool $status = false,
    ): int {
        $migrations = Migrations::ofProject($this->app->db);
        if ($status) {
            $pending = $migrations->pending();
            $output->writeln($pending === [] ? 'Datenbank ist aktuell.' : 'Ausstehend: ' . implode(', ', $pending));
            return Command::SUCCESS;
        }

        try {
            $applied = $migrations->migrate(static fn (string $name) => $output->writeln("Migration {$name} …"));
        } catch (RuntimeException $e) {
            $errors = $output instanceof ConsoleOutputInterface ? $output->getErrorOutput() : $output;
            $errors->writeln($e->getMessage());
            $errors->writeln('Abgebrochen. Anweisungen vor der fehlerhaften sind ausgeführt, die Migration ist nicht als erledigt vermerkt (migrations/README.md).');
            return Command::FAILURE;
        }
        $output->writeln($applied === [] ? 'Datenbank ist aktuell.' : count($applied) . ' Migration(en) ausgeführt.');
        return Command::SUCCESS;
    }
}
