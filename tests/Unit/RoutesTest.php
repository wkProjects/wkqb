<?php

declare(strict_types=1);

namespace Wkqb\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Wkqb\Controller\ApiController;
use Wkqb\Controller\BotActionController;
use Wkqb\Controller\ConfigController;
use Wkqb\Controller\HelpController;
use Wkqb\Controller\LogController;
use Wkqb\Controller\StartController;
use Wkqb\Http\Dispatcher;
use Wkqb\Http\Response;

/**
 * The routes of config/routes.php, above all the URLs outside the site that must keep working: the bots' config
 * and points API, the hangman images in chat messages, and old links.
 */
final class RoutesTest extends TestCase
{
    /** @var list<string> */
    private static array $guarded = [];

    /** Dispatcher for config/routes.php whose controllers answer with the method and arguments they got. */
    private static function dispatcher(): Dispatcher
    {
        return new Dispatcher(
            Dispatcher::load(dirname(__DIR__, 2) . '/config/routes.php'),
            static fn (string $class): object => new class ($class) {
                public function __construct(private readonly string $class)
                {
                }

                /** @param array<string, string> $args */
                public function __call(string $method, array $args): Response
                {
                    return new Response("{$this->class}::{$method} " . json_encode($args));
                }
            },
            static function (string $method): ?Response {
                self::$guarded[] = $method;
                return null;
            },
        );
    }

    /** @return iterable<string, array{string, string, string, bool}> method, path, expected body, logged-in area */
    public static function urls(): iterable
    {
        yield 'start' => ['GET', '/', StartController::class . '::show []', false];
        yield 'old start' => ['GET', '/index.php', StartController::class . '::show []', false];
        yield 'help' => ['GET', '/hilfe/', HelpController::class . '::index []', false];
        yield 'help page' => ['GET', '/hilfe/befehle', HelpController::class . '::commands []', false];
        yield 'bot config' => ['GET', '/api/config.php', ApiController::class . '::config []', false];
        yield 'points API GET' => ['GET', '/api/points.php', ApiController::class . '::points []', false];
        yield 'points API POST' => ['POST', '/api/points.php', ApiController::class . '::points []', false];
        yield 'ignored API' => ['POST', '/api/ignored.php', ApiController::class . '::ignored []', false];
        yield 'bot count' => ['GET', '/countbots.php', ApiController::class . '::countBots []', false];
        yield 'bot page' => ['GET', '/admin/config/2', ConfigController::class . '::show {"id":"2"}', true];
        yield 'bot page save' => ['POST', '/admin/config/2', ConfigController::class . '::save {"id":"2"}', true];
        yield 'bot log' => ['GET', '/admin/log/1/', LogController::class . '::show {"id":"1"}', true];
        yield 'bot button' => ['POST', '/js/botlogin.php', BotActionController::class . '::start []', true];
    }

    #[DataProvider('urls')]
    public function testUrls(string $method, string $path, string $expected, bool $login): void
    {
        self::$guarded = [];
        $this->assertSame($expected, self::dispatcher()->dispatch($method, $path)?->body);
        $this->assertSame($login ? [$method] : [], self::$guarded, 'login checked');
    }

    /** @return iterable<string, array{string, string, int}> */
    public static function redirects(): iterable
    {
        yield 'logout link' => ['/logout', '/start', 301];
        yield 'old password page' => ['/lostpw', '/passwort', 301];
        yield 'changelog' => ['/changelog', 'https://www.webkicks.de/forum/viewtopic.php?f=29&t=22805', 302];
        yield 'bot page without bot' => ['/admin/quotes', '/admin/start', 302];
        yield 'bot log without bot' => ['/admin/log/', '/admin/start', 302];
    }

    #[DataProvider('redirects')]
    public function testRedirects(string $path, string $location, int $status): void
    {
        $response = self::dispatcher()->dispatch('GET', $path);
        $this->assertSame($status, $response?->status);
        $this->assertSame($location, $response->headers['Location']);
    }

    public function testReadOnlyBotPages(): void
    {
        $this->assertSame(405, self::dispatcher()->dispatch('POST', '/admin/log/1')?->status);
        $this->assertSame(405, self::dispatcher()->dispatch('POST', '/admin/quotelist/1')?->status);
        $this->assertSame(405, self::dispatcher()->dispatch('GET', '/js/botlogout.php')?->status);
    }

    public function testUnknownUrls(): void
    {
        foreach (['/admin/other', '/admin/configx', '/admin/config/1/2', '/hangman/gerade/ABCDEF/hm1.gif', '/hangman/schief/abcdef/hm1.gif', '/hangman/gerade/abcdef/hm123.gif', '/hangman/gerade/abcdef/hm1Xgif'] as $path) {
            $this->assertNull(self::dispatcher()->dispatch('GET', $path), $path);
        }
    }

    public function testHangmanImages(): void
    {
        foreach (['gerade', 'handgemalt', 'strichliste'] as $mode) {
            $response = self::dispatcher()->dispatch('GET', "/hangman/{$mode}/00ff00/hm10.gif");
            $this->assertSame(200, $response?->status, $mode);
            $this->assertSame('image/gif', $response->headers['Content-Type'] ?? null, $mode);
        }
    }
}
