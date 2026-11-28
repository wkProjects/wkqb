<?php

declare(strict_types=1);

namespace Wkqb\Tests\Support;

/**
 * Minimal HTTP client against the test web server. Keeps the cookies itself (the session cookie is
 * "secure", which curl would not send over plain http) and never follows redirects.
 */
final class Browser
{
    /** @var array<string, string> */
    private array $cookies = [];

    public function __construct(private readonly WebServer $server)
    {
    }

    /** @param array<string, string> $headers */
    public function get(string $path, array $headers = []): Response
    {
        return $this->request('GET', $path, null, $headers);
    }

    /**
     * @param array<string, mixed> $data
     * @param array<string, string> $headers
     */
    public function post(string $path, array $data, array $headers = []): Response
    {
        return $this->request('POST', $path, http_build_query($data), $headers);
    }

    /**
     * POST with a JSON body (what the bot sends to the API).
     *
     * @param array<string, string> $headers
     */
    public function postJson(string $path, mixed $data, array $headers = []): Response
    {
        return $this->postRaw($path, json_encode($data, JSON_THROW_ON_ERROR), $headers);
    }

    /**
     * POST with the body as it is, declared as JSON; for requests that are not valid JSON.
     *
     * @param array<string, string> $headers
     */
    public function postRaw(string $path, string $body, array $headers = []): Response
    {
        return $this->request('POST', $path, $body, $headers + ['Content-Type' => 'application/json']);
    }

    /**
     * POST with the session's CSRF token, which the forms of routes with login: true require.
     *
     * @param array<string, mixed> $data
     */
    public function submit(string $path, array $data): Response
    {
        return $this->post($path, $data + ['token' => $this->csrfToken()]);
    }

    public function login(string $nick = TestDatabase::USER, string $password = TestDatabase::PASSWORD): Response
    {
        return $this->post('login', ['username' => $nick, 'password' => $password, 'submit' => 'Login']);
    }

    /** The logout button in the sidebar */
    public function logout(): Response
    {
        return $this->post('logout', []);
    }

    /** The CSRF token of the session, read from a page with a form of a route with login: true. */
    public function csrfToken(): string
    {
        $page = $this->get('changedata')->body;
        if (preg_match('/name="token" value="([0-9a-f]+)"/', $page, $m) !== 1) {
            throw new \RuntimeException('No CSRF token found; logged in?');
        }
        return $m[1];
    }

    public function cookie(string $name): ?string
    {
        return $this->cookies[$name] ?? null;
    }

    /**
     * @param non-empty-string $method
     * @param array<string, string> $headers
     */
    private function request(string $method, string $path, ?string $body, array $headers): Response
    {
        $ch = curl_init($this->server->url . ltrim($path, '/'));
        $responseHeaders = [];
        $headerLines = [];
        foreach ($headers as $name => $value) {
            $headerLines[] = "{$name}: {$value}";
        }
        if ($this->cookies !== []) {
            $headerLines[] = 'Cookie: ' . implode('; ', array_map(
                static fn (string $name, string $value): string => "{$name}={$value}",
                array_keys($this->cookies),
                $this->cookies,
            ));
        }
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_HTTPHEADER => $headerLines,
            CURLOPT_HEADERFUNCTION => static function ($ch, string $line) use (&$responseHeaders): int {
                if (str_contains($line, ':')) {
                    [$name, $value] = explode(':', $line, 2);
                    $responseHeaders[strtolower(trim($name))][] = trim($value);
                }
                return strlen($line);
            },
        ]);
        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }
        $responseBody = curl_exec($ch);
        if (!is_string($responseBody)) {
            throw new \RuntimeException("Request {$method} {$path} failed: " . curl_error($ch));
        }
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);

        foreach ($responseHeaders['set-cookie'] ?? [] as $cookie) {
            [$pair] = explode(';', $cookie, 2);
            [$name, $value] = array_map('trim', explode('=', $pair, 2) + [1 => '']);
            $expired = $value === '' || $value === 'deleted' || preg_match('/max-age=0|expires=Thu, 01[ -]Jan[ -]1970/i', $cookie) === 1;
            // deleting a cookie for another domain (legacy cookie cleanup) doesn't affect ours
            if ($expired && preg_match('/domain=/i', $cookie) === 1) {
                continue;
            }
            if ($expired) {
                unset($this->cookies[$name]);
            } else {
                $this->cookies[$name] = $value;
            }
        }
        return new Response($status, $responseHeaders, $responseBody);
    }
}
