<?php

/*
 * Front controller: every request that doesn't hit a static file ends up here (see .htaccess).
 * Routes are in ../config/routes.php, controllers in ../src/Controller, templates in ../templates.
 */

// PHP built-in server (tests): serve existing static files directly
if (PHP_SAPI === 'cli-server') {
    $file = __DIR__ . parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
    if ($file !== __FILE__ && is_file($file)) {
        return false;
    }
}

require __DIR__ . '/../vendor/autoload.php';

set_exception_handler(static function (Throwable $e): void {
    error_log((string) $e);
    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: text/html; charset=UTF-8');
    }
    if (filter_var(ini_get('display_errors'), FILTER_VALIDATE_BOOL)) {
        echo '<pre>' . htmlspecialchars((string) $e) . '</pre>';
        return;
    }
    echo '<!DOCTYPE html><html lang="de"><head><meta charset="utf-8"><title>Fehler | wkqb.de</title></head>'
        . '<body style="font-family:Verdana,sans-serif;text-align:center;"><h1>Ein Fehler ist aufgetreten</h1>'
        . '<p>Bitte versuche es später erneut. Besteht das Problem weiter, wende dich an den Support.</p>'
        . '<p><a href="/start">Zur Startseite</a></p></body></html>';
});

/** @var \Wkqb\Router $router */
$router = require __DIR__ . '/../config/routes.php';

$requestPath = rawurldecode(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/');
$route = $router->match($_SERVER['REQUEST_METHOD'] ?? 'GET', $requestPath);

if ($route === null || !$route['allowed']) {
    http_response_code($route === null ? 404 : 405);
    header('Content-Type: text/html; charset=UTF-8');
    echo '<!DOCTYPE html><html lang="de"><head><meta charset="utf-8"><title>Nicht gefunden | wkqb.de</title></head>'
        . '<body style="font-family:Verdana,sans-serif;text-align:center;"><h1>Seite nicht gefunden</h1>'
        . '<p><a href="/start">Zur Startseite</a></p></body></html>';
    exit;
}

// route parameters take precedence over query parameters of the same name
$_GET = $route['params'] + $_GET;

if ($route['target'] instanceof Closure) {
    ($route['target'])($route['params']);
    exit;
}

// bootstrap: .env (doesn't override real environment variables), services, the session of logged-in users
Dotenv\Dotenv::createImmutable(__DIR__ . '/..')->safeLoad();
$app = \Wkqb\App::fromEnvironment($_ENV, $_SERVER, dirname(__DIR__));
\Wkqb\Session::resume($app->baseUrl);

if (($route['options']['auth'] ?? false) === true
    && $_SERVER['REQUEST_METHOD'] === 'POST'
    && !\Wkqb\Session::isValidCsrfToken($_POST['token'] ?? null)) {
    http_response_code(403);
    header('Content-Type: text/html; charset=UTF-8');
    echo '<!DOCTYPE html><html lang="de"><head><meta charset="utf-8"><title>Ungültige Anfrage | wkqb.de</title></head>'
        . '<body style="font-family:Verdana,sans-serif;text-align:center;"><h1>Ungültige Anfrage</h1>'
        . '<p>Die Anfrage konnte nicht überprüft werden, eventuell ist deine Sitzung abgelaufen. Bitte lade die Seite neu und versuche es erneut.</p>'
        . '<p><a href="/admin/start">Zurück</a></p></body></html>';
    exit;
}

if (($route['options']['cron'] ?? false) === true && !\Wkqb\CronAccess::isAllowed($_SERVER, $_GET, $_ENV)) {
    http_response_code(403);
    exit('Forbidden');
}

// the logged-in area redirects visitors to the start page
if (($route['options']['auth'] ?? false) === true && !\Wkqb\Session::isLoggedIn()) {
    \Wkqb\Http\Response::redirect('/start')->send();
    exit;
}

[$class, $method] = $route['target'];
(new $class($app))->$method($route['params'])->send();
