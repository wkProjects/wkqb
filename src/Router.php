<?php

declare(strict_types=1);

namespace Wkqb;

use Closure;

/**
 * Minimal regex router. Patterns are matched case-insensitively against the
 * request path (without query string). Like the old mod_rewrite rules, a
 * trailing slash and arbitrary extra path segments are tolerated.
 *
 * A route target is a controller method ([Controller::class, 'method'], gets the
 * named parameters and returns a Response), a legacy page file (relative to pages/)
 * or a closure, which receives the named parameters (redirects).
 */
final class Router
{
    /** @var list<array{methods: list<string>, regex: string, target: string|Closure|array{class-string, string}, options: array<string, mixed>}> */
    private array $routes = [];

    /**
     * @param list<string> $methods
     * @param string|Closure|array{class-string, string} $target
     * @param array<string, mixed> $options
     */
    public function add(array $methods, string $pattern, string|Closure|array $target, array $options = []): self
    {
        $this->routes[] = [
            'methods' => array_map('strtoupper', $methods),
            'regex' => '#^' . $pattern . '(?:/.*)?$#i',
            'target' => $target,
            'options' => $options,
        ];

        return $this;
    }

    /**
     * @param array{class-string, string} $action
     * @param array<string, mixed> $options
     */
    public function get(string $pattern, array $action, array $options = []): self
    {
        return $this->add(['GET'], $pattern, $action, $options);
    }

    /**
     * @param array{class-string, string} $action
     * @param array<string, mixed> $options
     */
    public function post(string $pattern, array $action, array $options = []): self
    {
        return $this->add(['POST'], $pattern, $action, $options);
    }

    /**
     * @param array<string, mixed> $options
     */
    public function page(string $pattern, string $page, array $options = []): self
    {
        return $this->add(['GET', 'POST'], $pattern, $page, $options);
    }

    public function redirect(string $pattern, string $location): self
    {
        return $this->add(['GET', 'POST'], $pattern, static function () use ($location): void {
            header('Location: ' . $location, true, 302);
        });
    }

    /**
     * Matches a request. Returns null if no route matches the path at all,
     * or a match with `allowed: false` if the path matches but the method doesn't.
     *
     * @return array{target: string|Closure|array{class-string, string}, params: array<string, string>, options: array<string, mixed>, allowed: bool}|null
     */
    public function match(string $method, string $path): ?array
    {
        $method = strtoupper($method);
        $pathMatched = null;

        foreach ($this->routes as $route) {
            if (preg_match($route['regex'], $path, $matches) !== 1) {
                continue;
            }

            $match = [
                'target' => $route['target'],
                'params' => array_filter($matches, 'is_string', ARRAY_FILTER_USE_KEY),
                'options' => $route['options'],
                'allowed' => true,
            ];

            if (in_array($method, $route['methods'], true) || ($method === 'HEAD' && in_array('GET', $route['methods'], true))) {
                return $match;
            }

            $pathMatched ??= ['allowed' => false] + $match;
        }

        return $pathMatched;
    }
}
