<?php

declare(strict_types=1);

namespace Wkqb\Http;

use Closure;

/**
 * Maps method + path to a handler. Paths are written like "/passwort/{token}"; a placeholder matches one
 * path segment, or what its pattern allows ("{mode:a|b}"), and is passed to the handler as a named
 * argument. A trailing slash is ignored, HEAD is answered like GET.
 *
 * A handler is a controller method ([Controller::class, 'method']), whose controller the $controllers
 * factory creates, or a closure. It returns the Response.
 *
 * Routes added with login: true are for logged-in users: before their handler runs, the $guard given to
 * the constructor is called with the request method; if it returns a Response (e.g. the "not logged in"
 * page, or a failed CSRF check), that is sent instead.
 *
 * @phpstan-type Handler Closure|array{class-string, string}
 */
final class Router
{
    /** @var list<array{method: string, pattern: string, handler: Handler, login: bool}> */
    private array $routes = [];

    /**
     * @param (Closure(class-string): object)|null $controllers creates the controller of a [Controller::class, 'method'] handler
     * @param (Closure(string): ?Response)|null    $guard       gets the request method; null if the request may go on, otherwise the response to send
     */
    public function __construct(private readonly ?Closure $controllers = null, private readonly ?Closure $guard = null)
    {
    }

    /** @param Handler $handler */
    public function get(string $path, Closure|array $handler, bool $login = false): self
    {
        return $this->add('GET', $path, $handler, $login);
    }

    /** @param Handler $handler */
    public function post(string $path, Closure|array $handler, bool $login = false): self
    {
        return $this->add('POST', $path, $handler, $login);
    }

    /**
     * GET route with a full regular expression instead of a path, for URLs that are in the wild and must keep
     * matching exactly what an old rewrite rule matched (e.g. case-insensitive, extra text at the end).
     * Named groups are passed to the handler as named arguments; groups that didn't match are left out.
     *
     * @param Handler $handler
     */
    public function getMatching(string $regex, Closure|array $handler): self
    {
        $this->routes[] = ['method' => 'GET', 'pattern' => $regex, 'handler' => $this->checked($handler), 'login' => false];
        return $this;
    }

    /** Redirect; permanent (301) unless another status is given. Placeholders in $from are ignored. */
    public function redirect(string $from, string $to, int $status = 301): self
    {
        return $this->add('GET', $from, static fn (string ...$params): Response => Response::redirect($to, $status));
    }

    /** @param Handler $handler */
    private function add(string $method, string $path, Closure|array $handler, bool $login = false): self
    {
        if ($login && $this->guard === null) {
            throw new \LogicException("Route {$path} for logged-in users needs a router with a guard");
        }
        $segments = array_map(
            static fn (string $s): string => preg_match('/^\{(\w+)(?::(.+))?\}$/', $s, $m) === 1
                ? "(?<{$m[1]}>" . (($m[2] ?? '') !== '' ? $m[2] : '[^/]+') . ')'
                : preg_quote($s, '#'),
            explode('/', trim($path, '/')),
        );
        $this->routes[] = ['method' => $method, 'pattern' => '#^/' . implode('/', $segments) . '/?$#D', 'handler' => $this->checked($handler), 'login' => $login];
        return $this;
    }

    /**
     * @param Handler $handler
     * @return Handler
     */
    private function checked(Closure|array $handler): Closure|array
    {
        if (is_array($handler) && $this->controllers === null) {
            throw new \LogicException("Controller handler {$handler[0]}::{$handler[1]} needs a router with a controller factory");
        }
        return $handler;
    }

    /** Response of the matching route; null if no route matches the path (404). */
    public function dispatch(string $method, string $path): ?Response
    {
        $method = $method === 'HEAD' ? 'GET' : $method;
        $allowed = [];
        foreach ($this->routes as $route) {
            if (preg_match($route['pattern'], $path, $m) !== 1) {
                continue;
            }
            if ($route['method'] !== $method) {
                $allowed[] = $route['method'];
                continue;
            }
            if ($route['login'] && $this->guard !== null) {
                $denied = ($this->guard)($method);
                if ($denied !== null) {
                    return $denied;
                }
            }
            // named groups only; a group that didn't match is '' (or missing) and is left to the parameter's default
            $params = array_filter($m, static fn (string $value, int|string $key): bool => is_string($key) && $value !== '', ARRAY_FILTER_USE_BOTH);
            return $this->call($route['handler'], $params);
        }
        if ($allowed !== []) {
            return new Response('', 405, ['Allow' => implode(', ', array_unique($allowed))]);
        }
        return null;
    }

    /**
     * @param Handler $handler
     * @param array<string, string> $params
     */
    private function call(Closure|array $handler, array $params): Response
    {
        if (is_array($handler)) {
            [$class, $method] = $handler;
            $handler = [($this->controllers ?? throw new \LogicException('No controller factory'))($class), $method];
            if (!is_callable($handler)) {
                throw new \LogicException("{$class}::{$method} is not a public method");
            }
        }
        $response = $handler(...$params);
        return $response instanceof Response ? $response : throw new \LogicException('A route handler must return a Response');
    }
}
