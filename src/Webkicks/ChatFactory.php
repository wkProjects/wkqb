<?php

declare(strict_types=1);

namespace Wkqb\Webkicks;

use GuzzleHttp\Client as HttpClient;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\TransferStats;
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
     * Asks in lower case: Webkicks creates chats in lower case, and the lower-case name is canonical (some addresses
     * in other case work, /<chat> without the slash doesn't). Known chats redirect /<chat> to /<chat>/, unknown ones
     * answer /<chat> with 404 and /<chat>/ with a redirect to https://www.webkicks.de/.
     * Like WkStats\Webkicks::chatState().
     *
     * @param float $timeout seconds for the whole request, redirects included
     * @return 'ok'|'missing'|'locked'|'unknown'
     */
    public function chatState(string $server, string $cid, float $timeout = 5): string
    {
        $cid = ChatName::normalize($cid);
        if (!self::isValidServer($server) || $cid === null) {
            return 'unknown';
        }
        $finalUri = null;
        try {
            // http_errors false: 4xx/5xx are answers too (404 = chat doesn't exist), not exceptions
            $response = $this->http()->request('GET', "https://server{$server}.webkicks.de/" . rawurlencode($cid), [
                'http_errors' => false,
                'timeout' => $timeout,
                'on_stats' => static function (TransferStats $stats) use (&$finalUri): void {
                    $finalUri = $stats->getEffectiveUri();
                },
            ]);
        } catch (GuzzleException) {
            return 'unknown';
        }
        $status = $response->getStatusCode();
        $leftChat = $finalUri !== null && !str_ends_with(strtolower(rtrim(rawurldecode($finalUri->getPath()), '/')), '/' . $cid);
        return match (true) {
            $status === 404 => 'missing',
            $status === 200 && $leftChat => 'missing',
            $status === 200 && str_contains((string) $response->getBody(), 'Chat gesperrt.') => 'locked',
            $status === 200 => 'ok',
            default => 'unknown',
        };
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
