<?php

declare(strict_types=1);

namespace Wkqb\Tests\Unit\Kubernetes;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Wkqb\Kubernetes\BotManifests;

final class BotManifestsTest extends TestCase
{
    public function testTag(): void
    {
        self::assertSame('next', BotManifests::tag(BotManifests::image('next')));
        self::assertSame('main', BotManifests::tag(BotManifests::image(null)));
        self::assertNull(BotManifests::tag('ghcr.io/wkprojects/wkqb:'));
        self::assertNull(BotManifests::tag('ghcr.io/someone/else:main'));
        self::assertNull(BotManifests::tag(''));
    }

    public function testName(): void
    {
        self::assertSame('wkqb-abcdef1234', BotManifests::name('abcdef1234'));
    }

    public function testSecretDataIsBase64(): void
    {
        $secret = BotManifests::secret('abcdef1234', '2', 'testchat', 'TestBot', 'pä$$ "wort"', 'https://wkqb.de/');

        self::assertSame('Secret', $secret['kind']);
        self::assertSame('Opaque', $secret['type']);
        self::assertSame('wkqb-abcdef1234', $secret['metadata']['name']);
        self::assertSame('wkqb', $secret['metadata']['namespace']);
        self::assertSame([
            'WK_CHATURL' => 'https://server2.webkicks.de/testchat/',
            'WK_PASSWORD' => 'pä$$ "wort"',
            'WK_USERNAME' => 'TestBot',
            'WKQB_CONFIG_URL' => 'https://wkqb.de/api/config.php?b_id=abcdef1234',
        ], array_map('base64_decode', $secret['data']));

        $upper = BotManifests::secret('abcdef1234', '2', 'TestChat', 'TestBot', 'x', 'https://wkqb.de');
        self::assertSame('https://server2.webkicks.de/testchat/', base64_decode($upper['data']['WK_CHATURL']));
        foreach ($secret['data'] as $value) {
            self::assertNotFalse(base64_decode($value, true));
        }
    }

    public function testSecretLabels(): void
    {
        $secret = BotManifests::secret('abcdef1234', '1', 'testchat', 'TestBot', 'x', 'https://wkqb.de');

        self::assertSame(
            ['app' => 'wkqb', 'id' => 'abcdef1234', 'server' => 'server1', 'chat' => 'testchat', 'user' => 'TestBot'],
            $secret['metadata']['labels'],
        );
    }

    /** @return iterable<string, array{string, string}> */
    public static function labelValues(): iterable
    {
        yield 'umlaut bytes replaced' => ['Müller Bot', 'M__ller_Bot'];
        yield 'dots, dashes and underscores kept' => ['a.b-c_d', 'a.b-c_d'];
        yield 'leading and trailing separators trimmed' => ['--bot--', 'bot'];
        yield 'special characters at the ends' => ['!bot!', 'bot'];
        yield 'markup' => ['"><script>', 'script'];
        yield 'only 63 characters' => [str_repeat('a', 80), str_repeat('a', 63)];
        yield 'empty' => ['', ''];
    }

    #[DataProvider('labelValues')]
    public function testLabelValuesAreSanitized(string $chat, string $expected): void
    {
        $secret = BotManifests::secret('abcdef1234', '1', $chat, 'x', 'x', 'https://wkqb.de');

        self::assertSame($expected, $secret['metadata']['labels']['chat']);
    }

    public function testLabelNeverEndsWithSeparatorAfterTruncation(): void
    {
        $user = str_repeat('a', 62) . '-bbb';

        $pod = BotManifests::pod('abcdef1234', '1', 'c', $user, 'img', false);

        self::assertMatchesRegularExpression('/^[A-Za-z0-9]([A-Za-z0-9_.-]*[A-Za-z0-9])?$/', $pod['metadata']['labels']['user']);
    }

    public function testSelector(): void
    {
        self::assertSame(['app' => 'wkqb', 'id' => 'abcdef1234'], BotManifests::selector('abcdef1234'));
        self::assertSame(['app' => 'wkqb', 'id' => 'a_b'], BotManifests::selector('a/b'));
    }

    public function testPodIsNeverRestarted(): void
    {
        $pod = BotManifests::pod('abcdef1234', '1', 'testchat', 'TestBot', 'ghcr.io/wkprojects/wkqb:main', false);

        self::assertSame('Pod', $pod['kind']);
        self::assertSame('Never', $pod['spec']['restartPolicy']);
        self::assertSame('wkqb-abcdef1234', $pod['metadata']['name']);
        self::assertCount(1, $pod['spec']['containers']);
        $container = $pod['spec']['containers'][0];
        self::assertSame('ghcr.io/wkprojects/wkqb:main', $container['image']);
        self::assertSame([['secretRef' => ['name' => 'wkqb-abcdef1234']]], $container['envFrom']);
    }

    /** What the "restricted" Pod Security Standard requires, plus no API token and read-only files */
    public function testPodIsRestricted(): void
    {
        $spec = BotManifests::pod('abcdef1234', '1', 'testchat', 'TestBot', 'img', false)['spec'];

        self::assertFalse($spec['automountServiceAccountToken']);
        self::assertFalse($spec['enableServiceLinks']);
        self::assertTrue($spec['securityContext']['runAsNonRoot']);
        self::assertSame(65534, $spec['securityContext']['runAsUser']);
        self::assertSame(['type' => 'RuntimeDefault'], $spec['securityContext']['seccompProfile']);
        self::assertSame([
            'allowPrivilegeEscalation' => false,
            'capabilities' => ['drop' => ['ALL']],
            'readOnlyRootFilesystem' => true,
        ], $spec['containers'][0]['securityContext']);
    }

    public function testPodLogLevel(): void
    {
        $info = BotManifests::pod('a', '1', 'c', 'u', 'img', false)['spec']['containers'][0]['env'];
        $debug = BotManifests::pod('a', '1', 'c', 'u', 'img', true)['spec']['containers'][0]['env'];

        self::assertContains(['name' => 'LOGLEVEL', 'value' => 'INFO'], $info);
        self::assertContains(['name' => 'LOGLEVEL', 'value' => 'DEBUG'], $debug);
    }

    /** @return iterable<string, array{?string, string}> */
    public static function branches(): iterable
    {
        yield 'null' => [null, 'main'];
        yield 'empty' => ['', 'main'];
        yield 'whitespace only' => ['  ', 'main'];
        yield 'plain' => ['develop', 'develop'];
        yield 'trimmed' => [' develop ', 'develop'];
        yield 'with dots, dashes' => ['v1.2.3-rc_1', 'v1.2.3-rc_1'];
        yield 'slash' => ['feature/x', 'main'];
        yield 'registry injection' => ['main@sha256:abc', 'main'];
        yield 'starts with dash' => ['-x', 'main'];
        yield 'starts with dot' => ['.x', 'main'];
        yield 'space inside' => ['a b', 'main'];
        yield 'too long' => [str_repeat('a', 129), 'main'];
        yield 'longest allowed' => [str_repeat('a', 128), str_repeat('a', 128)];
    }

    #[DataProvider('branches')]
    public function testImageTagValidation(?string $branch, string $tag): void
    {
        self::assertSame('ghcr.io/wkprojects/wkqb:' . $tag, BotManifests::image($branch));
    }
}
