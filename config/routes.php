<?php

declare(strict_types=1);

use Wkqb\Router;

/*
 * All URLs of the web interface. Route parameters are merged into $_GET,
 * so pages keep reading $_GET['id'] etc. like with the old mod_rewrite rules.
 *
 * Options:
 *   bootstrap: false  - page doesn't need includes/func.php (DB, session config, k8s)
 *   cron: true        - only callable by the cron runner (see Wkqb\CronAccess)
 */

$router = new Router();

// public pages
$router->page('/', 'start.php');
$router->page('/index\.php', 'start.php');
$router->page('/start', 'start.php');
$router->page('/impressum', 'impressum.php');
$router->page('/nutzungsbedingungen', 'nutzungsbedingungen.php');
$router->page('/datenschutz', 'datenschutz.php');
$router->page('/activate/(?<code>[^/]+)', 'activate.php');
$router->page('/login', 'login.php');
$router->page('/logout', 'logout.php');
$router->page('/lostpw', 'lostpw.php');
$router->page('/register', 'register.php');
$router->redirect('/changelog', 'https://www.webkicks.de/forum/viewtopic.php?f=29&t=22805');

// account
$router->page('/changedata', 'ucp.php');
$router->page('/delete', 'delete.php');

// bot administration; {id} is the position of the bot in the user's bot list
$router->page('/admin/start', 'admin_start.php');
$router->page('/admin/addbot', 'admin_addbot.php');
$botPages = ['config', 'quotes', 'quotelist', 'hangman', 'wordmix', 'quiz', 'greetings', 'ki', 'cmds', 'polls', 'calendar', 'log', 'master', 'removebot'];
foreach ($botPages as $botPage) {
    $router->page('/admin/' . $botPage . '/(?<id>\d+)', 'admin_' . $botPage . '.php');
}
$router->redirect('/admin/(?:' . implode('|', $botPages) . ')', '/admin/start');

// AJAX endpoints of the bot buttons
$router->page('/js/botlogin\.php', 'js/botlogin.php');
$router->page('/js/botlogout\.php', 'js/botlogout.php');
$router->page('/js/botreload\.php', 'js/botreload.php');

// machine endpoints: bot config (URL is baked into the bots' k8s secrets), stats, cron
$router->add(['GET'], '/api/config\.php', 'api/config.php');
$router->add(['GET'], '/countbots\.php', 'countbots.php');
$router->add(['GET', 'POST'], '/cronscripts/job\.php', 'cron/job.php', ['cron' => true]);

// recoloured hangman images
$router->add(
    ['GET'],
    '/hangman/(?<mode>gerade|handgemalt|strichliste)/(?<color>[0-9a-f]{6})/hm(?<count>\d{1,2})\.gif',
    'hangman_image.php',
    ['bootstrap' => false],
);

return $router;
