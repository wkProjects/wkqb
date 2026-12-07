<?php

declare(strict_types=1);

namespace Wkqb;

use Symfony\Component\Console\Application;
use Wkqb\Command\CleanupBotsCommand;
use Wkqb\Command\CleanupSessionsCommand;
use Wkqb\Command\MigrateCommand;
use Wkqb\Command\PasswordResetsCommand;
use Wkqb\Command\SuperviseBotsCommand;
use Wkqb\Command\UpdateBotsCommand;

/**
 * The commands of bin/console: the cron jobs, scheduled tasks in Coolify (run inside the web container):
 *   php /var/www/bin/console cron:supervise-bots    every 5 minutes
 *   php /var/www/bin/console cron:password-resets   every minute
 *   php /var/www/bin/console cron:cleanup-bots      once a day
 *   php /var/www/bin/console cron:cleanup-sessions  once an hour
 * Post-deployment command in Coolify (in the new container): php /var/www/bin/console db:migrate (migrations/README.md)
 * By hand: bots:update (restart bots with an outdated image now instead of after the nightly maintenance).
 */
final class Console
{
    public static function application(App $app): Application
    {
        $application = new Application('wkqb');
        $application->addCommands([new SuperviseBotsCommand($app), new PasswordResetsCommand($app), new CleanupBotsCommand($app), new CleanupSessionsCommand($app), new UpdateBotsCommand($app), new MigrateCommand($app)]);
        return $application;
    }
}
