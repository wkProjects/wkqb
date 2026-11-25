<?php

declare(strict_types=1);

use Wkqb\Controller\PasswordController;
use Wkqb\Controller\QuotesController;
use Wkqb\Router;

/*
 * All URLs of the web interface. Route parameters are merged into $_GET,
 * so pages keep reading $_GET['id'] etc. like with the old mod_rewrite rules.
 *
 * Options:
 *   bootstrap: false  - page doesn't need includes/func.php (DB, session config, k8s)
 *   cron: true        - only callable by the cron runner (see Wkqb\CronAccess)
 *   auth: true        - logged-in area: POST requests need the session's CSRF token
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
// the link route first: routes also match longer paths, the first match wins
$router->get('/passwort/(?<token>[^/]+)', [PasswordController::class, 'resetForm']);
$router->post('/passwort/(?<token>[^/]+)', [PasswordController::class, 'reset']);
$router->get('/passwort', [PasswordController::class, 'request']);
$router->post('/passwort', [PasswordController::class, 'sendLink']);
$router->redirect('/lostpw', '/passwort');
$router->page('/register', 'register.php');
$router->redirect('/changelog', 'https://www.webkicks.de/forum/viewtopic.php?f=29&t=22805');

// account
$auth = ['auth' => true];
$router->page('/changedata', 'ucp.php', $auth);
$router->page('/delete', 'delete.php', $auth);

// bot administration; {id} is the position of the bot in the user's bot list
$router->page('/admin/start', 'admin_start.php', $auth);
$router->page('/admin/addbot', 'admin_addbot.php', $auth);
$router->get('/admin/quotes/(?<id>\d+)', [QuotesController::class, 'show'], $auth);
$router->post('/admin/quotes/(?<id>\d+)', [QuotesController::class, 'save'], $auth);
// not yet moved to controllers
$legacyBotPages = ['config', 'quotelist', 'hangman', 'wordmix', 'quiz', 'greetings', 'ki', 'cmds', 'polls', 'calendar', 'log', 'master', 'removebot'];
foreach ($legacyBotPages as $botPage) {
    $router->page('/admin/' . $botPage . '/(?<id>\d+)', 'admin_' . $botPage . '.php', $auth);
}
$router->redirect('/admin/(?:quotes|' . implode('|', $legacyBotPages) . ')', '/admin/start');

// AJAX endpoints of the bot buttons; POST only, as they change state
$router->add(['POST'], '/js/botlogin\.php', 'js/botlogin.php', $auth);
$router->add(['POST'], '/js/botlogout\.php', 'js/botlogout.php', $auth);
$router->add(['POST'], '/js/botreload\.php', 'js/botreload.php', $auth);

// machine endpoints: bot config (URL is baked into the bots' k8s secrets), stats, cron
$router->add(['GET'], '/api/config\.php', 'api/config.php');
$router->add(['GET'], '/countbots\.php', 'countbots.php');
$router->add(['GET', 'POST'], '/cronscripts/job\.php', 'cron/job.php', ['cron' => true]);
// every minute: mails the links requested on /passwort
$router->add(['GET', 'POST'], '/cronscripts/password_resets\.php', 'cron/password_resets.php', ['cron' => true]);

// recoloured hangman images
$router->add(
    ['GET'],
    '/hangman/(?<mode>gerade|handgemalt|strichliste)/(?<color>[0-9a-f]{6})/hm(?<count>\d{1,2})\.gif',
    'hangman_image.php',
    ['bootstrap' => false],
);

return $router;
