<?php

declare(strict_types=1);

namespace Wkqb\Tests\Support;

/**
 * Fake Webkicks servers behind /__webkicks/{server}/ (WEBKICKS_FETCH_URL), answering the
 * requests wkAPI makes:
 *
 * - chats named "gibtsnicht…" don't exist (404), chats named "kaputt…" fail with 503,
 *   chats named "gesperrt…" are blocked (their page says "Chat gesperrt.")
 * - in chats named "eingeloggt…" the account is still logged in (checkUser(): CORRECT_AND_LOGGED_IN),
 *   chats named "wartung…" answer the status check with a page wkAPI doesn't know (USER_STATUS_UNKNOWN)
 * - every account accepts PASSWORD only; its session id is SID
 * - messages sent to /cgi-bin/chat.cgi are recorded, see messages(); every request is, see requests()
 */
final class FakeWebkicks
{
    public const PASSWORD = 'botpass';
    public const SID = 'fakesid42';

    /**
     * @param array<string, string> $post
     * @return array{int, string, string} status, content type, body
     */
    public static function handle(string $method, string $path, array $post): array
    {
        self::append('requests', "{$method} {$path}");
        if ($path === '/cgi-bin/chat.cgi') {
            if (($post['pass'] ?? '') !== self::SID) {
                return [200, 'text/html', 'Fehler: Timeout. Bitte neu einloggen.'];
            }
            self::record($post);
            return [200, 'text/html', ''];
        }

        if (preg_match('#^/([^/]+)(/.*)?$#', $path, $m) !== 1) {
            return [404, 'text/plain', 'Not Found'];
        }
        $chat = rawurldecode($m[1]);
        $rest = $m[2] ?? '';
        if (str_starts_with($chat, 'gibtsnicht')) {
            return [404, 'text/plain', 'Not Found'];
        }
        if (str_starts_with($chat, 'kaputt')) {
            return [503, 'text/plain', 'Service Unavailable'];
        }

        if ($rest === '/api' && $method === 'POST') {
            if (($post['job'] ?? '') === 'get_sid') {
                $ok = ($post['pass'] ?? '') === self::PASSWORD;
                return [200, 'application/json', (string) json_encode($ok ? ['sid' => self::SID] : ['error' => 'Login fehlgeschlagen'])];
            }
            return [200, 'application/json', '{}'];
        }
        if (preg_match('#^/index/[^/]+/([^/]+)/start/main$#', $rest, $index) === 1) {
            if (rawurldecode($index[1]) !== self::SID) {
                return [200, 'text/html', '<html><body><a href="pass_remind">Passwort vergessen?</a></body></html>'];
            }
            return match (true) {
                str_starts_with($chat, 'eingeloggt') => [200, 'text/html', '<html><head><title>Chat-Input</title></head></html>'],
                str_starts_with($chat, 'wartung') => [200, 'text/html', '<html><body>Wartungsarbeiten</body></html>'],
                default => [200, 'text/html', '<html><body>Fehler: Timeout. Bitte neu einloggen.</body></html>'],
            };
        }
        if (str_starts_with($chat, 'gesperrt')) {
            return [200, 'text/html', '<html><body>Chat gesperrt.</body></html>'];
        }
        return [200, 'text/html', "<html><head><title>{$chat}</title></head></html>"];
    }

    /** @return list<array<string, string>> the messages sent to the chats, oldest first */
    public static function messages(): array
    {
        $messages = [];
        foreach (self::load('messages') as $message) {
            if (is_array($message)) {
                $messages[] = array_map(static fn (mixed $value): string => is_scalar($value) ? (string) $value : '', $message);
            }
        }
        return $messages;
    }

    /** @return list<string> every request to the fake servers ("POST /chat/api"), oldest first */
    public static function requests(): array
    {
        return array_values(array_filter(self::load('requests'), is_string(...)));
    }

    public static function reset(): void
    {
        @unlink(self::file('messages'));
        @unlink(self::file('requests'));
    }

    /** @param array<string, string> $post */
    private static function record(array $post): void
    {
        self::append('messages', $post);
    }

    private static function append(string $log, mixed $entry): void
    {
        $entries = self::load($log);
        $entries[] = $entry;
        file_put_contents(self::file($log), json_encode($entries), LOCK_EX);
    }

    /** @return list<mixed> */
    private static function load(string $log): array
    {
        $file = self::file($log);
        $entries = is_file($file) ? json_decode((string) file_get_contents($file), true) : [];
        return is_array($entries) ? array_values($entries) : [];
    }

    private static function file(string $log): string
    {
        return (getenv('FAKE_STATE_DIR') ?: sys_get_temp_dir()) . "/webkicks-{$log}.json";
    }
}
