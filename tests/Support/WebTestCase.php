<?php

declare(strict_types=1);

namespace Wkqb\Tests\Support;

use PHPUnit\Framework\TestCase;

/**
 * Base class for tests against the running pages. The database is recreated once per test class, the fake Webkicks and
 * Kubernetes state before every test.
 * Every response is checked for PHP errors in the output, every test for errors in the server's error log.
 */
abstract class WebTestCase extends TestCase
{
    protected WebServer $server;
    protected Browser $browser;
    private string $zone;

    public static function setUpBeforeClass(): void
    {
        TestDatabase::reset();
    }

    protected function setUp(): void
    {
        // The pages run in German time (bootstrap.php); expected dates in the tests (date('j'), "today",
        // datetime-local values) must too, or they are off by a day between 22:00/23:00 and midnight UTC.
        $this->zone = date_default_timezone_get();
        date_default_timezone_set('Europe/Berlin');
        $this->server = WebServer::get();
        FakeKubernetes::reset();
        FakeWebkicks::reset();
        FakeRegistry::reset();
        $this->server->newErrors();   // ignore anything from before this test
        $this->browser = new Browser($this->server);
    }

    protected function tearDown(): void
    {
        date_default_timezone_set($this->zone);
        $errors = $this->server->newErrors();
        $this->assertSame('', $errors, "PHP logged errors during this test:\n{$errors}");
    }

    /** Fails on PHP errors/warnings in the output, the error page of bootstrap.php and server errors. */
    protected function assertClean(Response $response, string $what = ''): void
    {
        $this->assertNoPhpErrors($response->body, $what);
        $this->assertStringNotContainsString('<!-- uncaught-error -->', $response->body, "Error page of bootstrap.php {$what}");
        $this->assertLessThan(500, $response->status, "Server error {$what}");
    }

    protected function assertOk(Response $response, string $what = ''): void
    {
        $this->assertClean($response, $what);
        $this->assertSame(200, $response->status, "Status {$what}");
    }

    protected function assertRedirect(Response $response, string $location, string $what = ''): void
    {
        $this->assertClean($response, $what);
        $this->assertSame(302, $response->status, "Status {$what}");
        $this->assertSame($location, $response->header('Location'), "Location {$what}");
    }

    /** Runs a console command (bin/console, as production does) and fails on a non-zero exit code or PHP errors. */
    protected function runConsole(string ...$arguments): string
    {
        [$exit, $output] = $this->server->runConsole(...$arguments);
        $this->assertSame(0, $exit, "Exit code of bin/console {$arguments[0]}, output:\n{$output}");
        $this->assertNoPhpErrors($output, "bin/console {$arguments[0]}");
        return $output;
    }

    /** Log in as the master of the test bot (or another user) and fail if that doesn't work. */
    protected function loginAs(string $nick = TestDatabase::USER): void
    {
        $this->assertRedirect($this->browser->login($nick), '/admin/start', "login as {$nick}");
    }

    private function assertNoPhpErrors(string $output, string $what): void
    {
        $this->assertDoesNotMatchRegularExpression(
            '/\b(Fatal error|Warning|Notice|Deprecated|Parse error|Uncaught)\b.*? in .*? on line \d+/',
            $output,
            "PHP error in the output {$what}",
        );
    }
}
