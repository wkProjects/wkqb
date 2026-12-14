<?php

declare(strict_types=1);

namespace Wkqb\Tests\Web;

use AltchaOrg\Altcha\Algorithm\Pbkdf2;
use AltchaOrg\Altcha\Altcha;
use AltchaOrg\Altcha\CreateChallengeOptions;
use AltchaOrg\Altcha\Payload;
use AltchaOrg\Altcha\SolveChallengeOptions;
use PHPUnit\Framework\Attributes\DataProvider;
use Wkqb\Tests\Support\FakeWebkicks;
use Wkqb\Tests\Support\Response;
use Wkqb\Tests\Support\TestDatabase;
use Wkqb\Tests\Support\WebServer;
use Wkqb\Tests\Support\WebTestCase;

/**
 * /register: a new account always comes with a bot, by its id or with the credentials of its chat account,
 * and only after the captcha. The tests sign their own captcha challenges with the test key, but cheap ones.
 */
final class RegistrationTest extends WebTestCase
{
    private const NICK = 'neuling';
    private const PASSWORD = 'geheim123';
    private const CAPTCHA_ERROR = 'Die Prüfung, ob du ein Mensch bist, ist fehlgeschlagen oder abgelaufen.';

    protected function setUp(): void
    {
        parent::setUp();
        TestDatabase::reset();
    }

    public function testFormRenders(): void
    {
        $response = $this->browser->get('register');

        $this->assertOk($response);
        foreach (['username', 'userpass', 'userpass2', 'usermail', 'botid', 'chatserver', 'chatname', 'botname', 'passwort', 'tos'] as $field) {
            $this->assertStringContainsString("name=\"{$field}\"", $response->body);
        }
        $this->assertStringContainsString('<altcha-widget challenge="/register/challenge" language="de" name="altcha">', $response->body);
        $this->assertStringContainsString('src="/js/altcha/vendor/altcha.min.js', $response->body, 'the widget is served by us');
    }

    public function testChallengeIsSignedAndExpires(): void
    {
        $response = $this->browser->get('register/challenge');

        $this->assertOk($response);
        $this->assertSame('application/json; charset=utf-8', $response->header('Content-Type'));
        $this->assertSame('no-store, private', $response->header('Cache-Control'));
        $challenge = json_decode($response->body, true);
        $this->assertIsArray($challenge);
        $this->assertSame('PBKDF2/SHA-256', $challenge['parameters']['algorithm'] ?? null);
        $this->assertSame(2000, $challenge['parameters']['cost'] ?? null);
        $this->assertEqualsWithDelta(time() + 600, $challenge['parameters']['expiresAt'] ?? 0, 5);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', (string) ($challenge['signature'] ?? ''));
        $this->assertNotSame($response->body, $this->browser->get('register/challenge')->body, 'a new one every time');
    }

    /**
     * What the browser does: fetch a challenge, solve it with the widget's code (the npm package, run by Node),
     * send the form. Fails when an update of the widget or of the PHP library no longer fits the other.
     * Needs `npm ci`; skipped without it, except in CI.
     */
    public function testRegisterWithAChallengeSolvedByTheWidgetCode(): void
    {
        $root = dirname(__DIR__, 2);
        if (!is_dir("{$root}/node_modules/altcha") && getenv('CI') === false) {
            $this->markTestSkipped('node_modules/altcha missing, run npm ci --ignore-scripts');
        }
        $challenge = $this->browser->get('register/challenge')->body;

        $process = proc_open(['node', "{$root}/tests/Support/altcha-solve.mjs"], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        $this->assertIsResource($process);
        fwrite($pipes[0], $challenge);
        fclose($pipes[0]);
        $payload = (string) stream_get_contents($pipes[1]);
        $errors = (string) stream_get_contents($pipes[2]);
        $this->assertSame(0, proc_close($process), "altcha-solve.mjs: {$errors}");

        $this->assertRegistered($this->register(['altcha' => $payload]));
    }

    public function testWithoutCaptchaNothingHappens(): void
    {
        $this->assertRejected($this->register(['altcha' => '', 'username' => '']), self::CAPTCHA_ERROR);
        $this->assertStringNotContainsString('Bitte gib einen Namen ein.', $this->browser->post('register', ['username' => ''])->body, 'the form is not checked without captcha');
        $this->assertSame([], FakeWebkicks::requests());
    }

    /** @return iterable<string, array{string}> */
    public static function invalidCaptchas(): iterable
    {
        yield 'not base64' => ['%%%'];
        yield 'not JSON' => [base64_encode('kaputt')];
        yield 'empty object' => [base64_encode('{}')];
        yield 'wrong types' => [base64_encode('{"challenge":{"parameters":"x","signature":1},"solution":{"counter":"a","derivedKey":[]}}')];
        yield 'wrong key' => [self::captcha(key: 'falscher-schluessel')];
        yield 'expired' => [self::captcha(expiresAt: time() - 1)];
        yield 'wrong solution' => [self::captcha(wrongSolution: true)];
    }

    #[DataProvider('invalidCaptchas')]
    public function testInvalidCaptchaIsRejected(string $payload): void
    {
        $this->assertRejected($this->register(['altcha' => $payload]), self::CAPTCHA_ERROR);
        $this->assertSame([], FakeWebkicks::requests());
    }

    public function testCaptchaWorksOnlyOnce(): void
    {
        $captcha = self::captcha();
        // used up even though the form has an error, so one solution can't try many bots
        $this->assertRejected($this->register(['altcha' => $captcha, 'passwort' => 'falsch']), 'Diese Bot-Daten stimmen nicht');

        $this->assertRejected($this->register(['altcha' => $captcha]), self::CAPTCHA_ERROR);
        $this->assertCount(1, array_filter(FakeWebkicks::requests(), static fn (string $r): bool => str_ends_with($r, '/api')), 'Webkicks was asked once');
    }

    public function testExpiredCaptchasAreForgotten(): void
    {
        TestDatabase::run('INSERT INTO `captcha_used` (`signature`, `expires`) VALUES (?, ?)', [str_repeat('a', 64), time() - 10]);

        $this->assertRegistered($this->register());
        $this->assertSame(0, (int) TestDatabase::value('SELECT COUNT(*) FROM `captcha_used` WHERE `expires` < ?', [time()]));
        $this->assertSame(1, (int) TestDatabase::value('SELECT COUNT(*) FROM `captcha_used`'), 'the one just used');
    }

    public function testRegisterWithBotId(): void
    {
        $response = $this->register(['username' => '  ' . self::NICK . ' ', 'botid' => strtoupper(TestDatabase::BOT_ID), 'chatname' => '', 'botname' => '', 'passwort' => '']);

        $this->assertRegistered($response);
        $user = $this->user();
        $this->assertNotNull($user);
        $this->assertSame('neuling@example.org', $user['mail']);
        $this->assertSame(0, $user['password_version']);
        $this->assertSame(0, $user['banned']);
        $this->assertTrue(password_verify(self::PASSWORD, (string) $user['password']));
        $this->assertNotNull($user['last_login'], 'registering logs in');
        $link = TestDatabase::row('SELECT * FROM `user_bots` WHERE `u_id` = ?', [$user['id']]);
        $this->assertSame(TestDatabase::BOT_ID, $link['b_id'] ?? null);
        $this->assertSame('id', $link['type'] ?? null);
        $this->assertSame(self::NICK, $link['u_name'] ?? null);
        $this->assertSame(TestDatabase::MASTER_ID, (int) TestDatabase::value('SELECT `b_master` FROM `bots` WHERE `b_id` = ?', [TestDatabase::BOT_ID]), 'the master stays');
        $this->assertSame([], FakeWebkicks::requests(), 'an id needs no Webkicks');
    }

    public function testRegisterWithNewBot(): void
    {
        $response = $this->register(['chatserver' => '2', 'chatname' => 'NeuerChat', 'botname' => 'NeuBot']);

        $this->assertRegistered($response);
        $user = $this->user();
        $this->assertNotNull($user);
        $bot = TestDatabase::row('SELECT * FROM `bots` WHERE `b_name` = ?', ['NeuBot']);
        $this->assertNotNull($bot);
        $this->assertSame('2', $bot['b_server']);
        $this->assertSame('neuerchat', $bot['b_cid']);
        $this->assertSame((int) $user['id'], (int) $bot['b_master']);
        $this->assertNotSame(FakeWebkicks::PASSWORD, $bot['b_sodium_pw']);
        $this->assertSame('data', TestDatabase::value('SELECT `type` FROM `user_bots` WHERE `u_id` = ? AND `b_id` = ?', [$user['id'], $bot['b_id']]));
    }

    public function testRegisterWithCredentialsOfAKnownBot(): void
    {
        $response = $this->register();

        $this->assertRegistered($response);
        $this->assertSame(1, (int) TestDatabase::value('SELECT COUNT(*) FROM `bots`'), 'no second bot');
        $this->assertSame(TestDatabase::MASTER_ID, (int) TestDatabase::value('SELECT `b_master` FROM `bots` WHERE `b_id` = ?', [TestDatabase::BOT_ID]));
        $this->assertSame('data', TestDatabase::value('SELECT `type` FROM `user_bots` WHERE `b_id` = ? AND `u_name` = ?', [TestDatabase::BOT_ID, self::NICK]));
    }

    public function testMailIsOptional(): void
    {
        TestDatabase::run("UPDATE users SET mail = '' WHERE id = ?", [TestDatabase::OUTSIDER_ID]);
        $this->assertRegistered($this->register(['usermail' => '']));
        $this->assertSame('', $this->user()['mail'] ?? null);
        $this->assertSame(2, TestDatabase::value('SELECT COUNT(*) FROM users WHERE mail_key IS NULL'));
    }

    /** @return iterable<string, array{string, string}> */
    public static function duplicateKeys(): iterable
    {
        yield 'nick' => ["nick = 'TESTER'", 'Dieser Name ist leider schon vergeben.'];
        yield 'mail' => ["mail = 'Tester@example.org'", 'Diese E-Mail-Adresse wird bereits benutzt.'];
    }

    #[DataProvider('duplicateKeys')]
    public function testLateDuplicateRollsBackRegistrationAndNewBot(string $conflict, string $error): void
    {
        // Both inserts have succeeded by the time the bot is assigned.
        TestDatabase::run("CREATE TRIGGER duplicate_account BEFORE INSERT ON user_bots FOR EACH ROW
            UPDATE users SET {$conflict} WHERE id = NEW.u_id");
        $this->assertRejected($this->register(['chatname' => 'NeuerChat', 'botname' => 'NeuBot']), $error);
        $this->assertSame(3, TestDatabase::value('SELECT COUNT(*) FROM users'));
        $this->assertNull($this->browser->cookie('PHPSESSID'));
    }

    public function testWithoutBotNothingIsStored(): void
    {
        $response = $this->register(['chatname' => '', 'botname' => '', 'passwort' => '']);

        $this->assertRejected($response, 'Gib bitte die ID deines Bots oder seine Zugangsdaten an.');
    }

    public function testUnknownBotId(): void
    {
        $this->assertRejected($this->register(['botid' => 'ffffffffff']), 'Es gibt keinen Bot mit dieser ID.');
    }

    public function testWrongBotPassword(): void
    {
        $this->assertRejected($this->register(['passwort' => 'falsch']), 'Diese Bot-Daten stimmen nicht');
    }

    public function testIncompleteCredentials(): void
    {
        $this->assertRejected($this->register(['botname' => '']), 'Es wurden nicht alle Felder ausgefüllt');
        $this->assertSame([], FakeWebkicks::requests());
    }

    public function testUnknownChat(): void
    {
        $this->assertRejected($this->register(['chatname' => 'gibtsnicht1']), 'Der Chat konnte nicht gefunden werden');
    }

    public function testWebkicksDown(): void
    {
        $this->assertRejected($this->register(['chatname' => 'kaputtchat', 'botname' => 'NeuBot']), 'Webkicks ist gerade nicht erreichbar');
        $this->assertStringContainsString('Webkicks:', $this->server->newErrors());   // logged, which the test expects
    }

    /** @return iterable<string, array{array<string, string>, string}> */
    public static function invalidAccounts(): iterable
    {
        yield 'no name' => [['username' => '  '], 'Bitte gib einen Namen ein.'];
        yield 'name too long' => [['username' => str_repeat('x', 21)], 'höchstens 20 Zeichen'];
        yield 'name taken' => [['username' => TestDatabase::OUTSIDER], 'Dieser Name ist leider schon vergeben.'];
        yield 'name taken, other case' => [['username' => strtoupper(TestDatabase::OUTSIDER)], 'Dieser Name ist leider schon vergeben.'];
        yield 'short password' => [['userpass' => 'kurz', 'userpass2' => 'kurz'], 'mindestens 8 Zeichen'];
        yield 'passwords differ' => [['userpass2' => 'anders123'], 'nicht identisch'];
        yield 'invalid mail' => [['usermail' => 'kein-mail'], 'kein gültiges Format'];
        yield 'mail taken' => [['usermail' => 'outsider@example.org'], 'Diese E-Mail-Adresse wird bereits benutzt.'];
        yield 'terms not accepted' => [['tos' => ''], 'Nutzungsbedingungen'];
    }

    /** @param array<string, string> $overrides */
    #[DataProvider('invalidAccounts')]
    public function testInvalidAccountNeverReachesWebkicks(array $overrides, string $message): void
    {
        $this->assertRejected($this->register($overrides + ['chatname' => 'NeuerChat', 'botname' => 'NeuBot']), $message);
        $this->assertSame([], FakeWebkicks::requests(), 'Webkicks is only asked when the rest of the form is fine');
        $this->assertNull(TestDatabase::row('SELECT * FROM `bots` WHERE `b_name` = ?', ['NeuBot']));
    }

    public function testErrorsKeepTheInputButNotThePasswords(): void
    {
        $response = $this->register(['usermail' => 'kein-mail', 'chatserver' => '3', 'chatname' => 'meinchat', 'botname' => 'Botti']);

        $this->assertStringContainsString('value="' . self::NICK . '"', $response->body);
        $this->assertStringContainsString('value="kein-mail"', $response->body);
        $this->assertStringContainsString('<option value="3" selected="selected">', $response->body);
        $this->assertStringContainsString('value="meinchat"', $response->body);
        $this->assertStringContainsString('value="Botti"', $response->body);
        $this->assertStringContainsString('checked="checked"', $response->body);
        $this->assertStringNotContainsString(self::PASSWORD, $response->body);
        $this->assertStringNotContainsString(FakeWebkicks::PASSWORD, $response->body);
    }

    public function testInputIsEscaped(): void
    {
        $response = $this->register(['username' => '"><b>x', 'usermail' => '"><script>']);

        $this->assertStringNotContainsString('"><b>x', $response->body);
        $this->assertStringNotContainsString('"><script>', $response->body);
    }

    public function testOldActivationLinkIsGone(): void
    {
        $this->assertSame(404, $this->browser->get('activate/' . md5('tester%tester@example.org'))->status);
    }

    public function testLoggedInUsersAreSentToTheirBots(): void
    {
        $this->loginAs();

        $this->assertRedirect($this->browser->get('register'), '/admin/start');
        $this->assertRedirect($this->register(), '/admin/start');
        $this->assertNull($this->user());
    }

    public function testNewAccountCanLogInAgain(): void
    {
        $this->assertRegistered($this->register());
        $this->browser->logout();

        $this->assertRedirect($this->browser->login(self::NICK, self::PASSWORD), '/admin/start');
    }

    /** @param array<string, string> $overrides */
    private function register(array $overrides = []): Response
    {
        return $this->browser->post('register', $overrides + [
            'altcha' => self::captcha(),
            'username' => self::NICK,
            'userpass' => self::PASSWORD,
            'userpass2' => self::PASSWORD,
            'usermail' => 'neuling@example.org',
            'tos' => '1',
            'botid' => '',
            'chatserver' => TestDatabase::BOT_SERVER,
            'chatname' => TestDatabase::BOT_CHAT,
            'botname' => TestDatabase::BOT_NAME,
            'passwort' => FakeWebkicks::PASSWORD,
        ]);
    }

    /** A solved captcha as the widget sends it; cost and counter 1 instead of thousands, so it takes no time */
    private static function captcha(string $key = WebServer::ALTCHA_HMAC_KEY, ?int $expiresAt = null, bool $wrongSolution = false): string
    {
        $altcha = new Altcha($key);
        $challenge = $altcha->createChallenge(new CreateChallengeOptions(algorithm: new Pbkdf2(), cost: 1, counter: 1, expiresAt: $expiresAt ?? time() + 600));
        $solution = $altcha->solveChallenge(new SolveChallengeOptions(algorithm: new Pbkdf2(), challenge: $challenge));
        if ($solution === null) {
            throw new \RuntimeException('captcha not solved');
        }
        $payload = (new Payload($challenge, $solution))->toArray();
        if ($wrongSolution) {
            $payload['solution']['derivedKey'] = str_repeat('0', 64);
        }
        return base64_encode((string) json_encode($payload));
    }

    /** Registered, logged in and sent to the new account's bots */
    private function assertRegistered(Response $response): void
    {
        $this->assertClean($response);
        $this->assertSame(303, $response->status, $response->body);
        $this->assertSame('/admin/start', $response->header('Location'));
        $this->assertOk($this->browser->get('admin/start'), 'logged in (visitors are redirected)');
    }

    private function assertRejected(Response $response, string $message): void
    {
        $this->assertClean($response);
        $this->assertSame(422, $response->status);
        $this->assertStringContainsString($message, $response->body);
        $this->assertNull($this->user(), 'no account');
        $this->assertSame(0, (int) TestDatabase::value('SELECT COUNT(*) FROM `user_bots` WHERE `u_name` = ?', [self::NICK]));
        $this->assertSame(1, (int) TestDatabase::value('SELECT COUNT(*) FROM `bots`'));
    }

    /** @return array<string, mixed>|null */
    private function user(): ?array
    {
        return TestDatabase::row('SELECT * FROM `users` WHERE `nick` = ?', [self::NICK]);
    }
}
