<?php

declare(strict_types=1);

namespace Wkqb\Command;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;
use Wkqb\App;
use Wkqb\PasswordResetMailer;

/** Mails the password reset links requested on /passwort (Wkqb\PasswordResetMailer). Run it every minute. */
#[AsCommand('cron:password-resets', 'Verschickt die angeforderten Links zum Zurücksetzen des Passworts')]
final class PasswordResetsCommand
{
    public function __construct(private readonly App $app)
    {
    }

    public function __invoke(OutputInterface $output): int
    {
        $result = (new PasswordResetMailer($this->app->db, $this->app->mail, $this->app->siteUrl, $this->app->path(...)))->sendLinks();
        $output->writeln("{$result['requests']} Anfragen, {$result['sent']} Mails verschickt", OutputInterface::VERBOSITY_VERBOSE);
        return Command::SUCCESS;
    }
}
