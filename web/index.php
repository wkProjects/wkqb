<?php

declare(strict_types=1);

// Front controller: every URL that is not a file ends up here (fallback rule in .htaccess).
// Routes are in ../config/routes.php, controllers in ../src/Controller, templates in ../templates.

use Wkqb\App;
use Wkqb\Http\Dispatcher;
use Wkqb\Http\Response;
use Wkqb\Session;

/** @var App $app */
$app = require __DIR__ . '/../bootstrap.php';

$dispatcher = new Dispatcher(
    Dispatcher::load(__DIR__ . '/../config/routes.php'),
    static fn (string $class): object => new $class($app),
    // Routes of the logged-in area (_login): forms need the session's CSRF token, visitors are sent to the start page
    static fn (string $method): ?Response => match (true) {
        $method === 'POST' && !Session::isValidCsrfToken($_POST['token'] ?? null) => $app->view()->page('error.html.twig', [
            'heading' => 'Ungültige Anfrage',
            'message' => 'Die Anfrage konnte nicht überprüft werden, eventuell ist deine Sitzung abgelaufen. Bitte lade die Seite neu und versuche es erneut.',
        ], 403),
        $app->user() === null => Response::redirect('/start'),
        default => null,
    },
);

$path = (string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$response = $dispatcher->dispatch($_SERVER['REQUEST_METHOD'] ?? 'GET', $path) ?? $app->view()->page('error.html.twig', [
    'heading' => 'Seite nicht gefunden',
    'message' => 'Diese Seite gibt es nicht (mehr). Über die Navigation oben findest du zurück.',
], 404);
$response->send();
