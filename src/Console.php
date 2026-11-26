<?php

declare(strict_types=1);

namespace Wkqb;

use Symfony\Component\Console\Application;
use Wkqb\Command\CleanupBotsCommand;
use Wkqb\Command\PasswordResetsCommand;
use Wkqb\Command\SuperviseBotsCommand;

/**
 * The commands of bin/console: the cron jobs, scheduled tasks in Coolify (run inside the web container):
 *   php /var/www/bin/console cron:supervise-bots    every 5 minutes
 *   php /var/www/bin/console cron:password-resets   every minute
 *   php /var/www/bin/console cron:cleanup-bots      once a day
 */
final class Console
{
    public static function application(App $app): Application
    {
        $application = new Application('wkqb');
        $application->addCommands([new SuperviseBotsCommand($app), new PasswordResetsCommand($app), new CleanupBotsCommand($app)]);
        return $application;
    }
}
