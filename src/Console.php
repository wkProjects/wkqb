<?php

declare(strict_types=1);

namespace Wkqb;

use Symfony\Component\Console\Application;
use WkProjects\WebCore\Command\CleanupSessionsCommand;
use WkProjects\WebCore\Command\MigrateCommand;
use WkProjects\WebCore\Command\PasswordResetsCommand;
use WkProjects\WebCore\PasswordResetMailer;
use Wkqb\Command\CleanupBotsCommand;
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
        $passwordMailer = new PasswordResetMailer(
            $app->db,
            $app->mail,
            $app->siteUrl,
            'wkQB.de',
            $app->path(...),
            usersTable: 'users',
            requestsTable: 'reset_requests',
        );
        $application->addCommands([
            new SuperviseBotsCommand($app),
            new PasswordResetsCommand($passwordMailer),
            new CleanupBotsCommand($app),
            new CleanupSessionsCommand($app->db),
            new UpdateBotsCommand($app),
            new MigrateCommand($app->migrations()),
        ]);
        return $application;
    }
}
