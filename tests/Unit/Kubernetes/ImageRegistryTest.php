<?php

declare(strict_types=1);

namespace Wkqb\Tests\Unit\Kubernetes;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;
use Wkqb\Kubernetes\ImageRegistry;

final class ImageRegistryTest extends TestCase
{
    private const DIGEST = 'sha256:6ebb3c11a3ca44c996713ed3e69d557384fb8908e5caca864d9eff8ec5cf8ddb';

    /** @var list<RequestInterface> */
    private array $requests = [];

    public function testDigestOfATag(): void
    {
        $registry = $this->registry(
            new Response(200, [], '{"token":"abc"}'),
            new Response(200, ['Docker-Content-Digest' => self::DIGEST]),
        );

        self::assertSame(self::DIGEST, $registry->digest('wkprojects/wkqb', 'main'));

        [$token, $manifest] = $this->requests;
        self::assertSame('GET', $token->getMethod());
        self::assertSame('https://ghcr.io/token?scope=repository%3Awkprojects%2Fwkqb%3Apull', (string) $token->getUri());
        self::assertSame('HEAD', $manifest->getMethod());
        self::assertSame('https://ghcr.io/v2/wkprojects/wkqb/manifests/main', (string) $manifest->getUri());
        self::assertSame('Bearer abc', $manifest->getHeaderLine('Authorization'));
        self::assertStringContainsString('application/vnd.oci.image.index.v1+json', $manifest->getHeaderLine('Accept'));
    }

    public function testUnknownTag(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->registry(new Response(200, [], '{"token":"abc"}'), new Response(404))->digest('wkprojects/wkqb', 'weg');
    }

    public function testNoToken(): void
    {
        $this->expectExceptionMessage('no token');
        $this->registry(new Response(200, [], 'kaputt'))->digest('wkprojects/wkqb', 'main');
    }

    public function testMissingDigest(): void
    {
        $this->expectExceptionMessage("unexpected digest ''");
        $this->registry(new Response(200, [], '{"token":"abc"}'), new Response(200))->digest('wkprojects/wkqb', 'main');
    }

    public function testNetworkError(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->registry(new ConnectException('timeout', new Request('GET', 'https://ghcr.io/token')))->digest('wkprojects/wkqb', 'main');
    }

    private function registry(Response|\Throwable ...$answers): ImageRegistry
    {
        $stack = HandlerStack::create(new MockHandler(array_values($answers)));
        $stack->push(Middleware::mapRequest(function (RequestInterface $request): RequestInterface {
            $this->requests[] = $request;
            return $request;
        }));
        return new ImageRegistry(new Client(['handler' => $stack]));
    }
}
