<?php

declare(strict_types=1);

namespace Wkqb\Command;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Wkqb\App;
use Wkqb\PasswordResetMailer;

/** Every minute: mails the password reset links requested on /passwort (Wkqb\PasswordResetMailer). */
#[AsCommand(name: 'passwords:send-reset-links', description: 'Verschickt die auf /passwort angeforderten Links')]
final class SendPasswordResetLinksCommand extends Command
{
    public function __construct(private readonly App $app)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $result = (new PasswordResetMailer($this->app->db, $this->app->mail, $this->app->baseUrl))->sendLinks();
        $output->writeln("{$result['requests']} Anfragen, {$result['sent']} Mails verschickt", OutputInterface::VERBOSITY_VERBOSE);
        return Command::SUCCESS;
    }
}
