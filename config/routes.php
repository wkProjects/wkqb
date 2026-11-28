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
use Wkqb\Controller\GreetingsController;
use Wkqb\Controller\HangmanController;
use Wkqb\Controller\HelpController;
use Wkqb\Controller\KiController;
use Wkqb\Controller\LegalController;
use Wkqb\Controller\LogController;
use Wkqb\Controller\MasterController;
use Wkqb\Controller\PasswordController;
use Wkqb\Controller\PointsController;
use Wkqb\Controller\QuizController;
use Wkqb\Controller\QuotelistController;
use Wkqb\Controller\QuotesController;
use Wkqb\Controller\RegistrationController;
use Wkqb\Controller\RemoveBotController;
use Wkqb\Controller\StartController;
use Wkqb\Controller\WordmixController;
use Wkqb\HangmanImage;
use Wkqb\Http\Response;
use Wkqb\Http\Router;

/*
 * All URLs of the web interface: controller methods ([Controller::class, 'method'], see src/Controller)
 * or closures. Placeholders ({id}) are passed to the method as named arguments.
 * Routes with login: true are the logged-in area: visitors are redirected to /start, POST requests need
 * the session's CSRF token (see web/index.php).
 */
return static function (Router $router): void {
    $router
        // public pages
        ->get('/', [StartController::class, 'show'])
        ->get('/index.php', [StartController::class, 'show'])
        ->get('/start', [StartController::class, 'show'])
        ->get('/impressum', [LegalController::class, 'impressum'])
        ->get('/nutzungsbedingungen', [LegalController::class, 'nutzungsbedingungen'])
        ->get('/datenschutz', [LegalController::class, 'datenschutz'])
        // help pages; the longer path first, as routes also match longer paths
        ->get('/hilfe/befehle', [HelpController::class, 'commands'])
        ->get('/hilfe/spiele', [HelpController::class, 'games'])
        ->get('/hilfe/punkte', [HelpController::class, 'points'])
        ->get('/hilfe/einrichten', [HelpController::class, 'setup'])
        ->get('/hilfe', [HelpController::class, 'index'])
        ->get('/login', [AuthController::class, 'form'])
        ->post('/login', [AuthController::class, 'login'])
        // Logout is a form (POST), so links and images on other sites can't log anyone out; old links just go to the start page
        ->post('/logout', [AuthController::class, 'logout'])
        ->redirect('/logout', '/start')
        ->get('/passwort', [PasswordController::class, 'request'])
        ->post('/passwort', [PasswordController::class, 'sendLink'])
        ->get('/passwort/{token}', [PasswordController::class, 'resetForm'])
        ->post('/passwort/{token}', [PasswordController::class, 'reset'])
        ->redirect('/lostpw', '/passwort')
        // the captcha widget's challenge (Captcha); before /register, as routes also match longer paths
        ->get('/register/challenge', [RegistrationController::class, 'challenge'])
        ->get('/register', [RegistrationController::class, 'form'])
        ->post('/register', [RegistrationController::class, 'register'])
        ->redirect('/changelog', 'https://www.webkicks.de/forum/viewtopic.php?f=29&t=22805', 302)

        // account
        ->get('/changedata', [AccountController::class, 'show'], login: true)
        ->post('/changedata', [AccountController::class, 'save'], login: true)
        ->get('/delete', [AccountController::class, 'confirmDelete'], login: true)
        ->post('/delete', [AccountController::class, 'delete'], login: true)

        // bot administration
        ->get('/admin/start', [AdminStartController::class, 'show'], login: true)
        ->get('/admin/addbot', [AddBotController::class, 'show'], login: true)
        ->post('/admin/addbot', [AddBotController::class, 'save'], login: true)
        // {id} is the position of the bot in the user's bot list (Controller::ownBot())
        ->get('/admin/config/{id}', [ConfigController::class, 'show'], login: true)
        ->post('/admin/config/{id}', [ConfigController::class, 'save'], login: true)
        ->get('/admin/quotes/{id}', [QuotesController::class, 'show'], login: true)
        ->post('/admin/quotes/{id}', [QuotesController::class, 'save'], login: true)
        ->get('/admin/quotelist/{id}', [QuotelistController::class, 'show'], login: true)
        ->get('/admin/hangman/{id}', [HangmanController::class, 'show'], login: true)
        ->post('/admin/hangman/{id}', [HangmanController::class, 'save'], login: true)
        ->get('/admin/wordmix/{id}', [WordmixController::class, 'show'], login: true)
        ->post('/admin/wordmix/{id}', [WordmixController::class, 'save'], login: true)
        ->get('/admin/points/{id}', [PointsController::class, 'show'], login: true)
        ->post('/admin/points/{id}', [PointsController::class, 'save'], login: true)
        ->get('/admin/quiz/{id}', [QuizController::class, 'show'], login: true)
        ->post('/admin/quiz/{id}', [QuizController::class, 'save'], login: true)
        ->get('/admin/greetings/{id}', [GreetingsController::class, 'show'], login: true)
        ->post('/admin/greetings/{id}', [GreetingsController::class, 'save'], login: true)
        ->get('/admin/cmds/{id}', [CmdsController::class, 'show'], login: true)
        ->post('/admin/cmds/{id}', [CmdsController::class, 'save'], login: true)
        ->get('/admin/ki/{id}', [KiController::class, 'show'], login: true)
        ->post('/admin/ki/{id}', [KiController::class, 'save'], login: true)
        ->get('/admin/calendar/{id}', [CalendarController::class, 'show'], login: true)
        ->post('/admin/calendar/{id}', [CalendarController::class, 'save'], login: true)
        ->get('/admin/log/{id}', [LogController::class, 'show'], login: true)
        ->get('/admin/master/{id}', [MasterController::class, 'show'], login: true)
        ->post('/admin/master/{id}', [MasterController::class, 'save'], login: true)
        ->get('/admin/removebot/{id}', [RemoveBotController::class, 'show'], login: true)
        ->post('/admin/removebot/{id}', [RemoveBotController::class, 'save'], login: true)
        ->redirect('/admin/{page:config|quotes|quotelist|hangman|wordmix|points|quiz|greetings|cmds|ki|calendar|log|master|removebot}', '/admin/start', 302)

        // AJAX endpoints of the bot buttons (?id={n}); POST only, as they change state
        ->post('/js/botlogin.php', [BotActionController::class, 'start'], login: true)
        ->post('/js/botlogout.php', [BotActionController::class, 'stop'], login: true)

        // machine endpoints: bot config (the URL is in the bots' k8s secrets), number of running bots
        // (the scheduled jobs are console commands, see bin/console)
        ->get('/api/config.php', [ApiController::class, 'config'])
        ->post('/api/ignored.php', [ApiController::class, 'ignored'])
        ->get('/api/points.php', [ApiController::class, 'points'])
        ->post('/api/points.php', [ApiController::class, 'points'])
        ->get('/countbots.php', [ApiController::class, 'countBots'])

        // recoloured hangman images: the URLs are in chat messages of the bots
        ->getMatching(
            '#^/hangman/(?<mode>gerade|handgemalt|strichliste)/(?<color>[0-9a-f]{6})/hm(?<count>\d{1,2})\.gif$#D',
            static fn (string $mode, string $color, string $count): Response => HangmanImage::response($mode, $color, (int) $count),
        );
};
