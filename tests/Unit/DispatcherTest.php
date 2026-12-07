<?php

declare(strict_types=1);

namespace Wkqb\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;
use Wkqb\Http\Dispatcher;

final class DispatcherTest extends TestCase
{
    /** @var list<string> methods the guard was called with */
    private array $guarded = [];

    /**
     * @param array<string, Route> $routes
     */
    private function dispatcher(array $routes, ?Response $denied = null): Dispatcher
    {
        $collection = new RouteCollection();
        foreach ($routes as $name => $route) {
            $collection->add($name, $route);
        }
        return new Dispatcher(
            $collection,
            static fn (string $class): object => new $class('from the factory'),
            function (string $method) use ($denied): ?Response {
                $this->guarded[] = $method;
                return $denied;
            },
        );
    }

    /**
     * @param array<string, mixed>  $defaults
     * @param array<string, string> $requirements
     */
    private static function get(string $path, mixed $controller, array $defaults = [], array $requirements = [], string $method = 'GET'): Route
    {
        return new Route($path, ['_controller' => $controller] + $defaults, $requirements, methods: [$method]);
    }

    private function default(): Dispatcher
    {
        return $this->dispatcher([
            'impressum' => self::get('/impressum', fn () => new Response('impressum')),
            'note' => self::get('/ucp/{note}', fn (string $note) => new Response("note={$note}")),
            'login' => self::get('/login', fn () => new Response('login'), method: 'POST'),
        ]);
    }

    public function testMatchesPathWithAndWithoutTrailingSlash(): void
    {
        $this->assertSame('impressum', $this->default()->dispatch('GET', '/impressum')?->getContent());
        $this->assertSame('impressum', $this->default()->dispatch('GET', '/impressum/')?->getContent());
        $this->assertSame('impressum', $this->default()->dispatch('HEAD', '/impressum')?->getContent());
        $this->assertNull($this->default()->dispatch('GET', '/impressum//'), 'only one trailing slash');
    }

    public function testPassesPathVariablesAsArguments(): void
    {
        $this->assertSame('note=saved', $this->default()->dispatch('GET', '/ucp/saved')?->getContent());
        $this->assertNull($this->default()->dispatch('GET', '/ucp/a/b'));
    }

    public function testUnknownPathIsNull(): void
    {
        $this->assertNull($this->default()->dispatch('GET', '/impressumx'));
        $this->assertNull($this->default()->dispatch('GET', '/x/impressum'));
        $this->assertNull($this->default()->dispatch('GET', "/impressum\n"));
        $this->assertNull($this->default()->dispatch('GET', '/IMPRESSUM'), 'case-sensitive');
    }

    public function testWrongMethodIs405(): void
    {
        $response = $this->default()->dispatch('GET', '/login');
        $this->assertSame(405, $response?->getStatusCode());
        $this->assertSame('POST', $response->headers->get('Allow'));

        $same = $this->dispatcher([
            'show' => self::get('/same', fn () => new Response('show')),
            'save' => self::get('/same', fn () => new Response('save'), method: 'POST'),
        ]);
        $this->assertSame('show', $same->dispatch('GET', '/same')?->getContent());
        $this->assertSame('save', $same->dispatch('POST', '/same')?->getContent());
        $this->assertSame('GET, POST', $same->dispatch('PUT', '/same')?->headers->get('Allow'));
    }

    public function testControllerMethods(): void
    {
        $dispatcher = $this->dispatcher(['c' => self::get('/c/{name}', [DispatcherTestController::class, 'show'])]);
        $this->assertSame('from the factory: x', $dispatcher->dispatch('GET', '/c/x')?->getContent());
    }

    public function testMissingOptionalVariableUsesTheParameterDefault(): void
    {
        $dispatcher = $this->dispatcher(['t' => self::get(
            '/{_t}/{key}/{today}',
            fn (string $key, string $today = 'default') => new Response("{$key}|{$today}"),
            ['today' => ''],
            ['_t' => '(?i:t)', 'key' => '[a-z]+', 'today' => 'today'],
        )]);
        $this->assertSame('abc|default', $dispatcher->dispatch('GET', '/t/abc')?->getContent());
        $this->assertSame('abc|today', $dispatcher->dispatch('GET', '/T/abc/today/')?->getContent(), 'variables starting with _ are not passed');
        $this->assertNull($dispatcher->dispatch('GET', '/t/abc/today/more'));
    }

    public function testLoggedInRoutes(): void
    {
        $routes = [
            'codes' => self::get('/codes', fn () => new Response('codes'), ['_login' => true]),
            'save' => self::get('/codes', fn () => new Response('saved'), ['_login' => true], method: 'POST'),
            'impressum' => self::get('/impressum', fn () => new Response('impressum')),
        ];
        $visitor = $this->dispatcher($routes, new Response('login first', 403));
        $this->assertSame('login first', $visitor->dispatch('GET', '/codes')?->getContent());
        $this->assertSame('impressum', $visitor->dispatch('GET', '/impressum')?->getContent(), 'public route not checked');

        $this->guarded = [];
        $member = $this->dispatcher($routes);
        $this->assertSame('codes', $member->dispatch('HEAD', '/codes')?->getContent());
        $this->assertSame('saved', $member->dispatch('POST', '/codes')?->getContent());
        $this->assertSame(['GET', 'POST'], $this->guarded, 'the guard gets the method (HEAD as GET)');
    }

    public function testControllerMustReturnResponse(): void
    {
        $this->expectException(\LogicException::class);
        $this->dispatcher(['x' => self::get('/x', fn () => 'text')])->dispatch('GET', '/x');
    }
}

/** A controller for testControllerMethods(). */
final readonly class DispatcherTestController
{
    public function __construct(private string $origin)
    {
    }

    public function show(string $name): Response
    {
        return new Response("{$this->origin}: {$name}");
    }
}
