<?php

declare(strict_types=1);

use Wkqb\Controller\AccountController;
use Wkqb\Controller\AddBotController;
use Wkqb\Controller\AdminStartController;
use Wkqb\Controller\ApiController;
use Wkqb\Controller\AuthController;
use Wkqb\Controller\BotActionController;
use Wkqb\Controller\CalendarController;
use Wkqb\Controller\CmdsController;
use Wkqb\Controller\ConfigController;
use Wkqb\Controller\CronController;
use Wkqb\Controller\GreetingsController;
use Wkqb\Controller\HangmanController;
use Wkqb\Controller\KiController;
use Wkqb\Controller\LegalController;
use Wkqb\Controller\LogController;
use Wkqb\Controller\MasterController;
use Wkqb\Controller\PasswordController;
use Wkqb\Controller\PollsController;
use Wkqb\Controller\QuizController;
use Wkqb\Controller\QuotelistController;
use Wkqb\Controller\QuotesController;
use Wkqb\Controller\RegistrationController;
use Wkqb\Controller\RemoveBotController;
use Wkqb\Controller\StartController;
use Wkqb\Controller\WordmixController;
use Wkqb\HangmanImage;
use Wkqb\Router;

/*
 * All URLs of the web interface: controller methods ([Controller::class, 'method'], see src/Controller)
 * or closures, which run before the bootstrap (redirects, hangman images).
 *
 * Options:
 *   cron: true        - only callable by the cron runner (see Wkqb\CronAccess)
 *   auth: true        - logged-in area: visitors are redirected to /start, POST requests need the
 *                       session's CSRF token
 */

$router = new Router();

// public pages
$router->get('/', [StartController::class, 'show']);
$router->get('/index\.php', [StartController::class, 'show']);
$router->get('/start', [StartController::class, 'show']);
$router->get('/impressum', [LegalController::class, 'impressum']);
$router->get('/nutzungsbedingungen', [LegalController::class, 'nutzungsbedingungen']);
$router->get('/datenschutz', [LegalController::class, 'datenschutz']);
$router->get('/activate/(?<code>[^/]+)', [RegistrationController::class, 'activate']);
$router->get('/login', [AuthController::class, 'form']);
$router->post('/login', [AuthController::class, 'login']);
$router->add(['GET', 'POST'], '/logout', [AuthController::class, 'logout']);
// the link route first: routes also match longer paths, the first match wins
$router->get('/passwort/(?<token>[^/]+)', [PasswordController::class, 'resetForm']);
$router->post('/passwort/(?<token>[^/]+)', [PasswordController::class, 'reset']);
$router->get('/passwort', [PasswordController::class, 'request']);
$router->post('/passwort', [PasswordController::class, 'sendLink']);
$router->redirect('/lostpw', '/passwort');
$router->get('/register', [RegistrationController::class, 'form']);
$router->post('/register', [RegistrationController::class, 'register']);
$router->redirect('/changelog', 'https://www.webkicks.de/forum/viewtopic.php?f=29&t=22805');

// account
$auth = ['auth' => true];
$router->get('/changedata', [AccountController::class, 'show'], $auth);
$router->post('/changedata', [AccountController::class, 'save'], $auth);
$router->get('/delete', [AccountController::class, 'confirmDelete'], $auth);
$router->post('/delete', [AccountController::class, 'delete'], $auth);

// bot administration; {id} is the position of the bot in the user's bot list
$router->get('/admin/start', [AdminStartController::class, 'show'], $auth);
$router->get('/admin/addbot', [AddBotController::class, 'show'], $auth);
$router->post('/admin/addbot', [AddBotController::class, 'save'], $auth);
$router->get('/admin/config/(?<id>\d+)', [ConfigController::class, 'show'], $auth);
$router->post('/admin/config/(?<id>\d+)', [ConfigController::class, 'save'], $auth);
$router->get('/admin/quotes/(?<id>\d+)', [QuotesController::class, 'show'], $auth);
$router->post('/admin/quotes/(?<id>\d+)', [QuotesController::class, 'save'], $auth);
$router->get('/admin/quotelist/(?<id>\d+)', [QuotelistController::class, 'show'], $auth);
$router->get('/admin/hangman/(?<id>\d+)', [HangmanController::class, 'show'], $auth);
$router->post('/admin/hangman/(?<id>\d+)', [HangmanController::class, 'save'], $auth);
$router->get('/admin/wordmix/(?<id>\d+)', [WordmixController::class, 'show'], $auth);
$router->post('/admin/wordmix/(?<id>\d+)', [WordmixController::class, 'save'], $auth);
$router->get('/admin/quiz/(?<id>\d+)', [QuizController::class, 'show'], $auth);
$router->post('/admin/quiz/(?<id>\d+)', [QuizController::class, 'save'], $auth);
$router->get('/admin/greetings/(?<id>\d+)', [GreetingsController::class, 'show'], $auth);
$router->post('/admin/greetings/(?<id>\d+)', [GreetingsController::class, 'save'], $auth);
$router->get('/admin/cmds/(?<id>\d+)', [CmdsController::class, 'show'], $auth);
$router->post('/admin/cmds/(?<id>\d+)', [CmdsController::class, 'save'], $auth);
$router->get('/admin/ki/(?<id>\d+)', [KiController::class, 'show'], $auth);
$router->post('/admin/ki/(?<id>\d+)', [KiController::class, 'save'], $auth);
$router->get('/admin/polls/(?<id>\d+)', [PollsController::class, 'show'], $auth);
$router->post('/admin/polls/(?<id>\d+)', [PollsController::class, 'save'], $auth);
$router->get('/admin/calendar/(?<id>\d+)', [CalendarController::class, 'show'], $auth);
$router->post('/admin/calendar/(?<id>\d+)', [CalendarController::class, 'save'], $auth);
$router->get('/admin/log/(?<id>\d+)', [LogController::class, 'show'], $auth);
$router->get('/admin/master/(?<id>\d+)', [MasterController::class, 'show'], $auth);
$router->post('/admin/master/(?<id>\d+)', [MasterController::class, 'save'], $auth);
$router->get('/admin/removebot/(?<id>\d+)', [RemoveBotController::class, 'show'], $auth);
$router->post('/admin/removebot/(?<id>\d+)', [RemoveBotController::class, 'save'], $auth);
$router->redirect('/admin/(?:config|quotes|quotelist|hangman|wordmix|quiz|greetings|cmds|ki|polls|calendar|log|master|removebot)', '/admin/start');

// AJAX endpoints of the bot buttons (?id={n}); POST only, as they change state
$router->post('/js/botlogin\.php', [BotActionController::class, 'start'], $auth);
$router->post('/js/botlogout\.php', [BotActionController::class, 'stop'], $auth);

// machine endpoints: bot config (URL is baked into the bots' k8s secrets), stats, cron
$router->get('/api/config\.php', [ApiController::class, 'config']);
$router->get('/countbots\.php', [ApiController::class, 'countBots']);
$router->add(['GET', 'POST'], '/cronscripts/job\.php', [CronController::class, 'job'], ['cron' => true]);
// every minute: mails the links requested on /passwort
$router->add(['GET', 'POST'], '/cronscripts/password_resets\.php', [CronController::class, 'passwordResets'], ['cron' => true]);

// recoloured hangman images
$router->add(
    ['GET'],
    '/hangman/(?<mode>gerade|handgemalt|strichliste)/(?<color>[0-9a-f]{6})/hm(?<count>\d{1,2})\.gif',
    static fn (array $params) => HangmanImage::response($params['mode'], $params['color'], (int) $params['count'])->send(),
);

return $router;
