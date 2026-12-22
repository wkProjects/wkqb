<?php

declare(strict_types=1);

namespace Wkqb\Tests\Web;

use PHPUnit\Framework\Attributes\DataProvider;
use Wkqb\Tests\Support\WebTestCase;

final class PublicPagesTest extends WebTestCase
{

    /** @return iterable<string, array{string}> */
    public static function pages(): iterable
    {
        foreach (['/', '/start', '/impressum', '/datenschutz', '/nutzungsbedingungen', '/hilfe', '/hilfe/befehle', '/hilfe/spiele', '/hilfe/punkte', '/hilfe/einrichten', '/login', '/passwort'] as $path) {
            yield $path => [$path];
        }
    }

    #[DataProvider('pages')]
    public function testPageRendersCleanly(string $path): void
    {
        $response = $this->browser->get($path);

        $this->assertOk($response, $path);
        $this->assertStringContainsString('<html', $response->body);
        $this->assertStringContainsString('wkqb', strtolower($response->body));
    }

    #[DataProvider('pages')]
    public function testAnonymousVisitorGetsNoCookie(string $path): void
    {
        $this->browser->get($path);

        $this->assertNull($this->browser->cookie('PHPSESSID'));
    }

    public function testStartExplainsTheBot(): void
    {
        $this->assertStringContainsString('Was ist der wkQB', $this->browser->get('/start')->body);
    }

    public function testLoginFormHasUsernameAndPassword(): void
    {
        $body = $this->browser->get('/login')->body;

        $this->assertStringContainsString('name="username"', $body);
        $this->assertStringContainsString('name="password"', $body);
    }

    public function testRegisterPageRenders(): void
    {
        $this->assertOk($this->browser->get('/register'));
    }

    public function testUnknownUrlIs404(): void
    {
        $response = $this->browser->get('/gibtsnicht');

        $this->assertSame(404, $response->status);
        $this->assertClean($response);
        $this->assertStringContainsString('Seite nicht gefunden', $response->body);
    }

    public function testBotPageWithNonNumericIdRedirectsToStart(): void
    {
        $this->assertRedirect($this->browser->get('/admin/config/abc'), '/start', 'visitors, like every page of the logged-in area');
        $this->loginAs();
        $this->assertRedirect($this->browser->get('/admin/config/abc'), '/admin/start');
    }

    public function testBotPageWithoutNumberRedirectsToStart(): void
    {
        $this->assertRedirect($this->browser->get('/admin/config'), '/admin/start');
    }

    public function testHangmanImageIsServed(): void
    {
        $response = $this->browser->get('/hangman/gerade/ff6600/hm3.gif');

        $this->assertClean($response);
        $this->assertSame(200, $response->status);
    }

    public function testStaticFileIsServed(): void
    {
        $this->assertSame(200, $this->browser->get('/style/style.css')->status);
    }
}
