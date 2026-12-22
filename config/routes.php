<?php

declare(strict_types=1);

use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;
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

/*
 * All URLs of the web interface as Symfony routes, run by WkProjects\WebCore\Http\Dispatcher: controller methods
 * ([Controller::class, 'method'], see src/Controller) or closures. Path variables ({id}) are passed to the
 * method as named arguments, except those starting with "_". One trailing slash is ignored.
 * Routes in the "member" collection are the logged-in area (_login): visitors are redirected to /start,
 * POST requests need the session's CSRF token (see web/index.php).
 */
return static function (RoutingConfigurator $routes): void {
    $redirect = static fn (string $to, int $status = 301): Closure => static fn (string ...$params): Response => new RedirectResponse($to, $status);

    // public pages
    $routes->add('home', '/')->methods(['GET'])->controller([StartController::class, 'show']);
    $routes->add('index_php', '/index.php')->methods(['GET'])->controller([StartController::class, 'show']);
    $routes->add('start', '/start')->methods(['GET'])->controller([StartController::class, 'show']);
    $routes->add('impressum', '/impressum')->methods(['GET'])->controller([LegalController::class, 'impressum']);
    $routes->add('nutzungsbedingungen', '/nutzungsbedingungen')->methods(['GET'])->controller([LegalController::class, 'nutzungsbedingungen']);
    $routes->add('datenschutz', '/datenschutz')->methods(['GET'])->controller([LegalController::class, 'datenschutz']);
    $routes->add('help', '/hilfe')->methods(['GET'])->controller([HelpController::class, 'index']);
    $routes->add('help_commands', '/hilfe/befehle')->methods(['GET'])->controller([HelpController::class, 'commands']);
    $routes->add('help_games', '/hilfe/spiele')->methods(['GET'])->controller([HelpController::class, 'games']);
    $routes->add('help_points', '/hilfe/punkte')->methods(['GET'])->controller([HelpController::class, 'points']);
    $routes->add('help_setup', '/hilfe/einrichten')->methods(['GET'])->controller([HelpController::class, 'setup']);
    $routes->add('login_form', '/login')->methods(['GET'])->controller([AuthController::class, 'form']);
    $routes->add('login', '/login')->methods(['POST'])->controller([AuthController::class, 'login']);
    // Logout is a form (POST), so links and images on other sites can't log anyone out; old links just go to the start page
    $routes->add('logout', '/logout')->methods(['POST'])->controller([AuthController::class, 'logout']);
    $routes->add('logout_link', '/logout')->methods(['GET'])->controller($redirect('/start'));
    $routes->add('password', '/passwort')->methods(['GET'])->controller([PasswordController::class, 'request']);
    $routes->add('password_send', '/passwort')->methods(['POST'])->controller([PasswordController::class, 'sendLink']);
    $routes->add('password_form', '/passwort/{token}')->methods(['GET'])->controller([PasswordController::class, 'resetForm']);
    $routes->add('password_reset', '/passwort/{token}')->methods(['POST'])->controller([PasswordController::class, 'reset']);
    $routes->add('lostpw', '/lostpw')->methods(['GET'])->controller($redirect('/passwort'));
    // the captcha widget's challenge (Captcha)
    $routes->add('register_challenge', '/register/challenge')->methods(['GET'])->controller([RegistrationController::class, 'challenge']);
    $routes->add('register_form', '/register')->methods(['GET'])->controller([RegistrationController::class, 'form']);
    $routes->add('register', '/register')->methods(['POST'])->controller([RegistrationController::class, 'register']);
    $routes->add('changelog', '/changelog')->methods(['GET'])->controller($redirect('https://www.webkicks.de/forum/viewtopic.php?f=29&t=22805', 302));

    $member = $routes->collection('member_')->defaults(['_login' => true]);

    // account
    $member->add('account', '/changedata')->methods(['GET'])->controller([AccountController::class, 'show']);
    $member->add('account_save', '/changedata')->methods(['POST'])->controller([AccountController::class, 'save']);
    $member->add('delete', '/delete')->methods(['GET'])->controller([AccountController::class, 'confirmDelete']);
    $member->add('delete_confirm', '/delete')->methods(['POST'])->controller([AccountController::class, 'delete']);

    // bot administration
    $member->add('admin_start', '/admin/start')->methods(['GET'])->controller([AdminStartController::class, 'show']);
    $member->add('addbot', '/admin/addbot')->methods(['GET'])->controller([AddBotController::class, 'show']);
    $member->add('addbot_save', '/admin/addbot')->methods(['POST'])->controller([AddBotController::class, 'save']);
    // {id} is the public id of the bot (Controller::ownBot()); every page shows and saves a form
    $botPages = [
        'config' => ConfigController::class,
        'quotes' => QuotesController::class,
        'quotelist' => QuotelistController::class,
        'hangman' => HangmanController::class,
        'wordmix' => WordmixController::class,
        'points' => PointsController::class,
        'quiz' => QuizController::class,
        'greetings' => GreetingsController::class,
        'cmds' => CmdsController::class,
        'ki' => KiController::class,
        'calendar' => CalendarController::class,
        'log' => LogController::class,
        'master' => MasterController::class,
        'removebot' => RemoveBotController::class,
    ];
    $readOnly = ['quotelist', 'log'];
    foreach ($botPages as $page => $controller) {
        $member->add($page, "/admin/{$page}/{id}")->methods(['GET'])->controller([$controller, 'show']);
        if (!in_array($page, $readOnly, true)) {
            $member->add("{$page}_save", "/admin/{$page}/{id}")->methods(['POST'])->controller([$controller, 'save']);
        }
    }
    // a bot page without bot goes to the bot list
    $routes->add('admin_page', '/admin/{page}')
        ->methods(['GET'])
        ->controller($redirect('/admin/start', 302))
        ->requirements(['page' => implode('|', array_keys($botPages))]);

    // AJAX endpoints of the bot buttons (?id={id}, as in the bot pages); POST only, as they change state
    $member->add('bot_start', '/js/botlogin.php')->methods(['POST'])->controller([BotActionController::class, 'start']);
    $member->add('bot_stop', '/js/botlogout.php')->methods(['POST'])->controller([BotActionController::class, 'stop']);

    // machine endpoints: bot config (the URL is in the bots' k8s secrets), number of running bots
    // (the scheduled jobs are console commands, see bin/console)
    $routes->add('api_config', '/api/config.php')->methods(['GET'])->controller([ApiController::class, 'config']);
    $routes->add('api_ignored', '/api/ignored.php')->methods(['POST'])->controller([ApiController::class, 'ignored']);
    $routes->add('api_points', '/api/points.php')->methods(['GET', 'POST'])->controller([ApiController::class, 'points']);
    $routes->add('countbots', '/countbots.php')->methods(['GET'])->controller([ApiController::class, 'countBots']);

    // recoloured hangman images: the URLs are in chat messages of the bots
    $routes->add('hangman_image', '/hangman/{mode}/{color}/hm{count}.gif')
        ->methods(['GET'])
        ->controller(static fn (string $mode, string $color, string $count): Response => HangmanImage::response($mode, $color, (int) $count))
        ->requirements(['mode' => 'gerade|handgemalt|strichliste', 'color' => '[0-9a-f]{6}', 'count' => '\d{1,2}']);
};
