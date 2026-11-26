<?php

declare(strict_types=1);

namespace Wkqb\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Wkqb\Http\Response;
use Wkqb\Http\Router;

final class RouterTest extends TestCase
{
    private function router(): Router
    {
        return (new Router())
            ->get('/impressum', fn () => new Response('impressum'))
            ->get('/ucp/{note}', fn (string $note) => new Response("note={$note}"))
            ->post('/login', fn () => new Response('login'))
            ->redirect('/old', '/impressum');
    }

    public function testMatchesPathWithAndWithoutTrailingSlash(): void
    {
        $this->assertSame('impressum', $this->router()->dispatch('GET', '/impressum')?->body);
        $this->assertSame('impressum', $this->router()->dispatch('GET', '/impressum/')?->body);
        $this->assertSame('impressum', $this->router()->dispatch('HEAD', '/impressum')?->body);
    }

    public function testPassesPlaceholdersAsArguments(): void
    {
        $this->assertSame('note=saved', $this->router()->dispatch('GET', '/ucp/saved')?->body);
        $this->assertNull($this->router()->dispatch('GET', '/ucp/a/b'));
    }

    public function testUnknownPathIsNull(): void
    {
        $this->assertNull($this->router()->dispatch('GET', '/impressumx'));
        $this->assertNull($this->router()->dispatch('GET', '/x/impressum'));
        $this->assertNull($this->router()->dispatch('GET', "/impressum\n"));
        $this->assertNull($this->router()->dispatch('GET', '/IMPRESSUM'), 'case-sensitive');
    }

    public function testDotsInPathsAreLiteral(): void
    {
        $router = (new Router())->get('/api/config.php', fn () => new Response('config'));
        $this->assertSame('config', $router->dispatch('GET', '/api/config.php')?->body);
        $this->assertNull($router->dispatch('GET', '/api/configXphp'));
    }

    public function testPlaceholderWithPattern(): void
    {
        $router = (new Router())->get('/admin/{page:config|quotes}', fn (string $page) => new Response($page));
        $this->assertSame('quotes', $router->dispatch('GET', '/admin/quotes')?->body);
        $this->assertNull($router->dispatch('GET', '/admin/other'));
        $this->assertNull($router->dispatch('GET', '/admin/configx'), 'the pattern must match the whole segment');
    }

    public function testWrongMethodIs405(): void
    {
        $response = $this->router()->dispatch('GET', '/login');
        $this->assertSame(405, $response?->status);
        $this->assertSame('POST', $response->headers['Allow']);
    }

    public function testLaterRouteWithMatchingMethodWins(): void
    {
        $router = (new Router())
            ->get('/same', fn () => new Response('show'))
            ->post('/same', fn () => new Response('save'));
        $this->assertSame('show', $router->dispatch('GET', '/same')?->body);
        $this->assertSame('save', $router->dispatch('POST', '/same')?->body);
        $this->assertSame('GET, POST', $router->dispatch('PUT', '/same')?->headers['Allow']);
    }

    public function testRedirect(): void
    {
        $response = $this->router()->dispatch('GET', '/old');
        $this->assertSame(301, $response?->status);
        $this->assertSame('/impressum', $response->headers['Location']);

        $temporary = (new Router())->redirect('/admin/{page}', '/admin/start', 302)->dispatch('GET', '/admin/config');
        $this->assertSame(302, $temporary?->status, 'placeholders are ignored');
        $this->assertSame('/admin/start', $temporary->headers['Location']);
    }

    public function testControllerHandlers(): void
    {
        $created = [];
        $router = (new Router(function (string $class) use (&$created): object {
            $created[] = $class;
            return new $class('from the factory');
        }))->get('/c/{name}', [RouterTestController::class, 'show']);

        $this->assertSame('from the factory: x', $router->dispatch('GET', '/c/x')?->body);
        $this->assertSame([RouterTestController::class], $created);
    }

    public function testControllerHandlerNeedsFactory(): void
    {
        $this->expectException(\LogicException::class);
        (new Router())->get('/c', [RouterTestController::class, 'show']);
    }

    public function testLoggedInRoutes(): void
    {
        $methods = [];
        $routes = fn (Router $router): Router => $router
            ->get('/codes', fn () => new Response('codes'), login: true)
            ->post('/codes', fn () => new Response('saved'), login: true)
            ->get('/impressum', fn () => new Response('impressum'));
        $visitor = $routes(new Router(null, fn () => new Response('login first', 403)));
        $member = $routes(new Router(null, function (string $method) use (&$methods): ?Response {
            $methods[] = $method;
            return null;
        }));

        $this->assertSame('login first', $visitor->dispatch('GET', '/codes')?->body);
        $this->assertSame('impressum', $visitor->dispatch('GET', '/impressum')?->body, 'public route not checked');
        $this->assertSame('codes', $member->dispatch('HEAD', '/codes')?->body);
        $this->assertSame('saved', $member->dispatch('POST', '/codes')?->body);
        $this->assertSame(['GET', 'POST'], $methods, 'the guard gets the method (HEAD as GET)');
    }

    public function testLoggedInRouteNeedsGuard(): void
    {
        $this->expectException(\LogicException::class);
        (new Router())->get('/codes', fn () => new Response('codes'), login: true);
    }

    public function testRegexRoutes(): void
    {
        $router = (new Router())->getMatching('#^/t/(?<key>[a-z]+)(?<today>/today)?#i', fn (string $key, string $today = '') => new Response("{$key}|{$today}"));
        $this->assertSame('abc|', $router->dispatch('GET', '/t/abc')?->body);
        $this->assertSame('ABC|/today', $router->dispatch('GET', '/T/ABC/today/more')?->body);
        $this->assertNull($router->dispatch('GET', '/t/1'));
    }
}

/** A controller for testControllerHandlers(). */
final readonly class RouterTestController
{
    public function __construct(private string $origin)
    {
    }

    public function show(string $name): Response
    {
        return new Response("{$this->origin}: {$name}");
    }
}
