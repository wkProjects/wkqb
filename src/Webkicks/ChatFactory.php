<?php

declare(strict_types=1);

namespace Wkqb\Webkicks;

use GuzzleHttp\Client as HttpClient;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Uri;
use Psr\Http\Message\RequestInterface;
use wkprojects\wkapi\Chat;
use wkprojects\wkapi\ChatName;
use wkprojects\wkapi\Exception\ApiException;
use wkprojects\wkapi\Exception\WkApiException;

/**
 * Creates wkAPI chats for the Webkicks servers 1-4.
 *
 * If WEBKICKS_FETCH_URL is set (tests), requests go there instead of the real servers,
 * with "{server}" replaced by the server number, e.g. "http://127.0.0.1:8080/__webkicks/{server}/"
 * (same convention as wkstats).
 */
final class ChatFactory
{
    public const SERVERS = ['1', '2', '3', '4'];

    /**
     * @param ClientInterface|null $http for tests; WEBKICKS_FETCH_URL doesn't apply to it
     */
    public function __construct(private readonly string $fetchUrl = '', private ?ClientInterface $http = null)
    {
    }

    /**
     * @param array<string, mixed> $env $_ENV
     */
    public static function fromEnv(array $env): self
    {
        return new self((string) ($env['WEBKICKS_FETCH_URL'] ?? ''));
    }

    public static function isValidServer(mixed $server): bool
    {
        return in_array((string) (is_scalar($server) ? $server : ''), self::SERVERS, true);
    }

    /**
     * @param string $server the server number, 1-4
     * @param string $cid    the chat name in any case (wkAPI uses it in lower case)
     *
     * @throws \InvalidArgumentException                          for an unknown server or a chat name that isn't one
     * @throws \wkprojects\wkapi\Exception\ChatNotFoundException
     * @throws \wkprojects\wkapi\Exception\WkApiException
     */
    public function chat(string $server, string $cid, ?string $username = null, ?string $password = null, ?string $sid = null): Chat
    {
        if (!self::isValidServer($server)) {
            throw new \InvalidArgumentException("Unknown Webkicks server '{$server}'");
        }
        return new Chat('server' . $server, $cid, $username, $password, $sid, $this->http());
    }

    /**
     * Session id of a chat account, null if the chat doesn't exist, the credentials are wrong,
     * or Webkicks can't be reached (logged).
     */
    public function sessionId(string $server, string $cid, string $username, string $password): ?string
    {
        try {
            return $this->chat($server, $cid, $username, $password)->getApiSid();
        } catch (ApiException $e) {
            self::logFailure($e);
            return null;
        } catch (WkApiException | \InvalidArgumentException) {
            return null;
        }
    }

    /**
     * What Webkicks says about a chat: 'ok', 'missing' (404, or a redirect away from the chat),
     * 'locked' ("Chat gesperrt.") or 'unknown' (other status, network error, timeout, unknown server, a chat
     * name that isn't one).
     *
     * @param float $timeout seconds for the whole request, redirects included
     * @return 'ok'|'missing'|'locked'|'unknown'
     */
    public function chatState(string $server, string $cid, float $timeout = 5): string
    {
        if (!self::isValidServer($server) || !ChatName::isValid($cid)) {
            return 'unknown';
        }
        return Chat::state('server' . $server, $cid, $this->http(), $timeout)->value;
    }

    /** Logs a failed Webkicks request without the URL, which can contain the session id. */
    public static function logFailure(\Throwable $e): void
    {
        $previous = $e->getPrevious();
        error_log('Webkicks: ' . $e->getMessage() . ($previous !== null ? ' (' . get_class($previous) . ')' : ''));
    }

    private function http(): ClientInterface
    {
        if ($this->http !== null) {
            return $this->http;
        }
        $stack = HandlerStack::create();
        if ($this->fetchUrl !== '') {
            $fetchUrl = $this->fetchUrl;
            $stack->push(static function (callable $handler) use ($fetchUrl): callable {
                return static function (RequestInterface $request, array $options) use ($handler, $fetchUrl) {
                    return $handler(self::redirect($request, $fetchUrl), $options);
                };
            });
        }
        return $this->http = new HttpClient([
            'handler' => $stack,
            'timeout' => 10,
            'connect_timeout' => 5,
            'headers' => ['User-Agent' => 'wkQB (https://wkqb.de)'],
        ]);
    }

    /** https://server3.webkicks.de/chat/api → {fetchUrl with 3}chat/api */
    private static function redirect(RequestInterface $request, string $fetchUrl): RequestInterface
    {
        $uri = $request->getUri();
        if (preg_match('/^server(\d)\.webkicks\.de$/', $uri->getHost(), $m) !== 1) {
            return $request;
        }
        $target = str_replace('{server}', $m[1], $fetchUrl) . ltrim($uri->getPath(), '/');
        if ($uri->getQuery() !== '') {
            $target .= '?' . $uri->getQuery();
        }
        return $request->withUri(new Uri($target));
    }
}
