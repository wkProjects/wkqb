<?php

/*
 * Router script of PHP's built-in test server (see WebServer): the fake Webkicks, Kubernetes and registry
 * APIs, static files, and everything else through the front controller like web/.htaccess.
 */

declare(strict_types=1);

use Wkqb\Tests\Support\FakeKubernetes;
use Wkqb\Tests\Support\FakeRegistry;
use Wkqb\Tests\Support\FakeWebkicks;

$path = (string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if (preg_match('#^/__webkicks/\d(/.*)$#', $path, $m) === 1) {
    require dirname(__DIR__, 2) . '/vendor/autoload.php';
    [$status, $type, $body] = FakeWebkicks::handle($method, $m[1], $_POST);
    http_response_code($status);
    header("Content-Type: {$type}");
    echo $method === 'HEAD' ? '' : $body;
    return true;
}

if (preg_match('#^/__k8s(/.*)$#', $path, $m) === 1) {
    require dirname(__DIR__, 2) . '/vendor/autoload.php';
    [$status, $body] = FakeKubernetes::handle(
        $method,
        $m[1],
        (string) parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_QUERY),
        $_SERVER['HTTP_AUTHORIZATION'] ?? '',
        (string) file_get_contents('php://input'),
    );
    http_response_code($status);
    header('Content-Type: application/json');
    echo $body;
    return true;
}

if (preg_match('#^/__registry(/.*)$#', $path, $m) === 1) {
    require dirname(__DIR__, 2) . '/vendor/autoload.php';
    [$status, $headers, $body] = FakeRegistry::handle(
        $method,
        $m[1],
        (string) parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_QUERY),
        $_SERVER['HTTP_AUTHORIZATION'] ?? '',
    );
    http_response_code($status);
    foreach ($headers as $name => $value) {
        header("{$name}: {$value}");
    }
    echo $method === 'HEAD' ? '' : $body;
    return true;
}

// existing files are served as usual, everything else goes to the front controller (fallback rule in web/.htaccess)
$file = $_SERVER['DOCUMENT_ROOT'] . $path;
if ($path !== '/' && !str_contains($path, '..') && is_file($file)) {
    return false;
}

require dirname(__DIR__, 2) . '/web/index.php';
return true;
