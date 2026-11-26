<?php

declare(strict_types=1);

// Loaded first by web/index.php and bin/console: autoloader, configuration, error handling, security headers,
// time zone. Returns the services (App). Lives outside the web root on purpose; classes are in src/
// (namespace Wkqb, PSR-4 via Composer).

use Symfony\Component\Dotenv\Dotenv;
use Wkqb\App;

require_once __DIR__ . '/vendor/autoload.php';

// Local configuration (.env.example). Variables the environment already has win (container, test server);
// the Docker image has no .env and gets everything from the environment.
if (is_file(__DIR__ . '/.env')) {
    (new Dotenv())->load(__DIR__ . '/.env');
}

// Stack traces in logs must not contain function arguments (query parameters, passwords)
ini_set('zend.exception_ignore_args', '1');

// Last line of defence: log every uncaught error, show visitors a generic page instead of details
set_exception_handler(static function (Throwable $e): void {
    error_log('Uncaught ' . $e);
    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, 'Fehler: ' . $e->getMessage() . "\n");
        exit(1);
    }
    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: text/html; charset=UTF-8');
    }
    // The comment marks this page for the tests (tests/Support/WebTestCase.php)
    echo '<!DOCTYPE html><html lang="de"><head><meta charset="utf-8"><title>Fehler | wkqb.de</title></head>'
        . '<body style="font-family:Verdana,sans-serif;text-align:center;"><!-- uncaught-error --><h1>Ein Fehler ist aufgetreten</h1>'
        . '<p>Bitte versuche es später erneut. Besteht das Problem weiter, wende dich an den Support.</p>'
        . '<p><a href="/start">Zur Startseite</a></p></body></html>';
});

if (PHP_SAPI !== 'cli') {
    // 'unsafe-inline': the old pages have inline scripts and style attributes
    header("Content-Security-Policy: default-src 'self'; script-src 'self' 'unsafe-inline'; style-src 'self' 'unsafe-inline'; frame-ancestors 'none'; form-action 'self'; base-uri 'self'; manifest-src 'none'");
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: no-referrer');
}

// German time for date() and Twig's date filter. Set here because PHP ignores the TZ environment variable,
// and the runtime image's php.ini sets date.timezone = UTC.
date_default_timezone_set('Europe/Berlin');

// The PHP CLI often has no $_ENV (variables_order without "E"); the real environment comes first there
return App::fromEnvironment($_ENV + getenv(), $_SERVER, __DIR__);
