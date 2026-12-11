<?php

declare(strict_types=1);

// Front controller: every URL that is not a file ends up here (fallback rule in .htaccess).
// Routes are in ../config/routes.php, controllers in ../src/Controller, templates in ../templates.

use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use WkProjects\WebCore\Http\Dispatcher;
use WkProjects\WebCore\Session;
use Wkqb\App;

/** @var App $app */
$app = require __DIR__ . '/../bootstrap.php';

$request = Request::createFromGlobals();
$app->useSession(Session::fromRequest($request, $app->db));

$dispatcher = new Dispatcher(
    $app->routes(),
    static fn (string $class): object => new $class($app, $request),
    // Routes of the logged-in area (_login): forms need the session's CSRF token, visitors are sent to the start page
    static fn (string $method): ?Response => match (true) {
        $method === 'POST' && !$app->session()->isValidCsrfToken($request->request->all()['token'] ?? null) => $app->view()->page('error.html.twig', [
            'heading' => 'Ungültige Anfrage',
            'message' => 'Die Anfrage konnte nicht überprüft werden, eventuell ist deine Sitzung abgelaufen. Bitte lade die Seite neu und versuche es erneut.',
        ], 403),
        $app->user() === null => new RedirectResponse($app->path('start')),
        default => null,
    },
);

// The real method: getMethod() would also follow an X-HTTP-Method-Override header
$path = (string) parse_url($request->getRequestUri(), PHP_URL_PATH);
$response = $dispatcher->dispatch($request->getRealMethod(), $path) ?? $app->view()->page('error.html.twig', [
    'heading' => 'Seite nicht gefunden',
    'message' => 'Diese Seite gibt es nicht (mehr). Über die Navigation oben findest du zurück.',
], 404);
// Responses of a request with a login session are personal: no cache may keep them. PHP's
// session.cache_limiter did this before; the session storage (Session) turns that off.
if (session_status() === PHP_SESSION_ACTIVE) {
    $response->headers->set('Cache-Control', 'no-store, private');
}
$response->prepare($request)->send();
