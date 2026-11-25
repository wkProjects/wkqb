<?php

declare(strict_types=1);

namespace Wkqb\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Wkqb\Controller\PasswordController;
use Wkqb\Router;

final class RouterTest extends TestCase
{
    public function testMatchesPageAndExtractsNamedParams(): void
    {
        $router = (new Router())->page('/admin/config/(?<id>\d+)', 'admin_config.php', ['auth' => true]);

        $match = $router->match('GET', '/admin/config/12');

        self::assertNotNull($match);
        self::assertTrue($match['allowed']);
        self::assertSame('admin_config.php', $match['target']);
        self::assertSame(['id' => '12'], $match['params']);
        self::assertSame(['auth' => true], $match['options']);
    }

    public function testNoMatch(): void
    {
        $router = (new Router())->page('/start', 'start.php');

        self::assertNull($router->match('GET', '/gibtsnicht'));
        self::assertNull($router->match('GET', '/startx'));
        self::assertNull($router->match('GET', '/x/start'));
    }

    /** @return iterable<string, array{string}> */
    public static function tolerantPaths(): iterable
    {
        yield 'exact' => ['/start'];
        yield 'trailing slash' => ['/start/'];
        yield 'extra segments' => ['/start/foo/bar'];
        yield 'case insensitive' => ['/START'];
    }

    #[DataProvider('tolerantPaths')]
    public function testTolerantMatching(string $path): void
    {
        $match = (new Router())->page('/start', 'start.php')->match('GET', $path);

        self::assertNotNull($match);
        self::assertTrue($match['allowed']);
    }

    public function testIdMustBeNumeric(): void
    {
        $router = (new Router())->page('/admin/config/(?<id>\d+)', 'admin_config.php');

        self::assertNull($router->match('GET', '/admin/config/abc'));
        self::assertNull($router->match('GET', '/admin/config'));
    }

    public function testWrongMethodIsNotAllowed(): void
    {
        $router = (new Router())->add(['POST'], '/js/botlogin\.php', 'js/botlogin.php');

        $match = $router->match('GET', '/js/botlogin.php');

        self::assertNotNull($match);
        self::assertFalse($match['allowed']);
        self::assertTrue($router->match('POST', '/js/botlogin.php')['allowed'] ?? false);
    }

    public function testMethodIsCaseInsensitive(): void
    {
        $router = (new Router())->add(['post'], '/x', 'x.php');

        self::assertTrue($router->match('post', '/x')['allowed'] ?? false);
        self::assertTrue($router->match('POST', '/x')['allowed'] ?? false);
    }

    public function testHeadIsAllowedWhereGetIs(): void
    {
        $router = (new Router())
            ->add(['GET'], '/api', 'api.php')
            ->add(['POST'], '/post-only', 'p.php');

        self::assertTrue($router->match('HEAD', '/api')['allowed'] ?? false);
        self::assertFalse($router->match('HEAD', '/post-only')['allowed'] ?? true);
    }

    public function testLaterRouteWithMatchingMethodWinsOverEarlierWrongMethod(): void
    {
        $router = (new Router())
            ->add(['GET'], '/same', 'get.php')
            ->add(['POST'], '/same', 'post.php');

        self::assertSame('post.php', $router->match('POST', '/same')['target'] ?? null);
        self::assertSame('get.php', $router->match('GET', '/same')['target'] ?? null);
        self::assertFalse($router->match('DELETE', '/same')['allowed'] ?? true);
    }

    public function testFirstMatchingRouteWins(): void
    {
        $router = (new Router())->page('/a', 'first.php')->page('/a', 'second.php');

        self::assertSame('first.php', $router->match('GET', '/a')['target'] ?? null);
    }

    public function testPageAllowsGetAndPost(): void
    {
        $router = (new Router())->page('/p', 'p.php');

        self::assertTrue($router->match('GET', '/p')['allowed'] ?? false);
        self::assertTrue($router->match('POST', '/p')['allowed'] ?? false);
        self::assertFalse($router->match('PUT', '/p')['allowed'] ?? true);
    }

    public function testRedirectTargetIsAClosure(): void
    {
        $router = (new Router())->redirect('/changelog', 'https://example.org/');

        $match = $router->match('GET', '/changelog');

        self::assertNotNull($match);
        self::assertInstanceOf(\Closure::class, $match['target']);
    }

    public function testOptionsAreKept(): void
    {
        $router = (new Router())->page('/cron', 'job.php', ['cron' => true, 'bootstrap' => false]);

        self::assertSame(['cron' => true, 'bootstrap' => false], $router->match('GET', '/cron')['options'] ?? null);
    }

    public function testParamsContainOnlyNamedGroups(): void
    {
        $router = (new Router())->page('/h/(?<mode>a|b)/(\d+)', 'h.php');

        self::assertSame(['mode' => 'a'], $router->match('GET', '/h/a/5')['params'] ?? null);
    }

    public function testControllerRoutesByMethod(): void
    {
        $router = (new Router())
            ->get('/passwort/(?<token>[^/]+)', [PasswordController::class, 'resetForm'])
            ->post('/passwort/(?<token>[^/]+)', [PasswordController::class, 'reset']);

        $get = $router->match('GET', '/passwort/abc');
        $post = $router->match('POST', '/passwort/abc');
        $put = $router->match('PUT', '/passwort/abc');

        self::assertNotNull($get);
        self::assertSame([PasswordController::class, 'resetForm'], $get['target']);
        self::assertSame(['token' => 'abc'], $get['params']);
        self::assertNotNull($post);
        self::assertSame([PasswordController::class, 'reset'], $post['target']);
        self::assertNotNull($put);
        self::assertFalse($put['allowed']);
    }
}
