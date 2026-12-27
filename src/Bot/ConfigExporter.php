<?php

declare(strict_types=1);

namespace Wkqb\Bot;

/**
 * Turns a row of the `bots` table into the JSON config the bot downloads on start and
 * on !reload (WKQB_CONFIG_URL, see Wkqb\Kubernetes\BotManifests::secret()).
 *
 * The bot crashes on missing keys, invalid cron expressions and invalid regexes, so
 * everything the bot reads is always present, and broken entries are left out with a
 * warning instead of being passed on.
 *
 * Storage formats of the web interface: lists are newline-separated in parallel columns
 * (entry n of b_owncmds belongs to entry n of b_cmdout, ...), "%NEW%" separates the lines
 * of a reaction, "%SEP%" the questions/answers of a quiz.
 */
final class ConfigExporter
{
    /** Quote schedule used when the configured one is invalid; the quote list is empty then */
    private const FALLBACK_QUOTE_CRON = '0 0 * * *';

    /** Hangman pictures (see Wkqb\HangmanImage) */
    private const HANGMAN_IMAGE_SETS = ['gerade', 'handgemalt', 'strichliste'];
    /** Hangman as chat smilies :hangman0 to :hangman10, which chat admins can define for their own pictures */
    private const HANGMAN_SMILIES = 'smilies';

    /** @var list<string> */
    private array $warnings = [];

    /**
     * @param string|null $siteUrl of the web interface, for the Hangman pictures (none without it)
     */
    public function __construct(private readonly ?string $siteUrl = null)
    {
    }

    /**
     * @param array<string, mixed>    $bot a row of the `bots` table
     * @param \DateTimeImmutable      $now in the bots' time zone; decides about calendar entries with a year
     */
    public function export(array $bot, \DateTimeImmutable $now): ExportedConfig
    {
        $this->warnings = [];

        $botId = self::str($bot['b_id'] ?? '');
        $config = [
            'bot_id' => $botId,
            // where the bot changes settings that are managed in the chat, and reports its message counts
            'api' => [
                'ignored' => $this->siteUrl === null ? null : "{$this->siteUrl}/api/ignored.php?b_id=" . rawurlencode($botId),
                'points' => $this->siteUrl === null ? null : "{$this->siteUrl}/api/points.php?b_id=" . rawurlencode($botId),
                'stats' => $this->siteUrl === null ? null : "{$this->siteUrl}/api/stats.php?b_id=" . rawurlencode($botId),
            ],
            'guest_mode' => (int) ($bot['b_guestmode'] ?? 0),
            'command_sign' => self::commandSign($bot['b_cmdsign'] ?? null),
            'can_start_games' => max(0, min(4, (int) ($bot['b_canstartgames'] ?? 0))),
            'jointext' => self::str($bot['b_jointext'] ?? ''),
            'quote' => $this->quote($bot),
            'calendar' => ['entries' => $this->calendar($bot, $now)],
            'greeting' => $this->greeting($bot),
            'users' => [
                'master' => trim(self::str($bot['b_chatmaster'] ?? '')),
                'admins' => self::names($bot['b_admins'] ?? null),
                'mods' => self::names($bot['b_mods'] ?? null),
                'ignored' => self::names($bot['b_ignored'] ?? null),
            ],
            'commands' => ['list' => $this->commands($bot)],
            'pattern' => [
                'whisper' => (bool) ($bot['b_kifluest'] ?? true),
                'list' => $this->patterns($bot),
            ],
            'hangman' => [
                'show_solution' => (bool) ($bot['b_hmshow'] ?? false),
                'words' => self::lines($bot['b_hmwords'] ?? null),
                'picture' => $this->hangmanPicture(self::str($bot['b_hmout'] ?? 'text')),
            ],
            'wordmix' => [
                'show_solution' => (bool) ($bot['b_wmshow'] ?? false),
                'words' => self::lines($bot['b_wmwords'] ?? null),
                'hint' => (bool) ($bot['b_wmhint'] ?? false),
            ],
            'quiz' => [
                'show_solution' => (bool) ($bot['b_quizshow'] ?? false),
                'quizzes' => $this->quizzes($bot),
            ],
            // the points themselves are kept by wkqb-web (Wkqb\Bot\Points, /api/points.php)
            'points' => ['active' => (bool) ($bot['b_pointsactive'] ?? true)],
        ];

        return new ExportedConfig($config, $this->warnings);
    }

    /**
     * @param array<string, mixed> $bot
     * @return array{cron: string, prefix: string, suffix: string, quotes: list<string>}
     */
    private function quote(array $bot): array
    {
        $minutes = CronExpression::normalizeField(self::str($bot['b_interval'] ?? ''));
        $hours = CronExpression::normalizeField(self::str($bot['b_hours'] ?? ''));
        $cron = "{$minutes} {$hours} * * *";
        $quotes = self::lines($bot['b_quotes'] ?? null);

        if (!CronExpression::isValid($cron)) {
            if ($quotes !== []) {
                $this->warnings[] = "Sprüche deaktiviert: ungültige Zeitangabe (Minuten \"{$minutes}\", Stunden \"{$hours}\").";
            }
            $cron = self::FALLBACK_QUOTE_CRON;
            $quotes = [];
        }

        return [
            'cron' => $cron,
            'prefix' => self::str($bot['b_prefix'] ?? ''),
            'suffix' => self::str($bot['b_suffix'] ?? ''),
            'quotes' => $quotes,
        ];
    }

    /**
     * @param array<string, mixed> $bot
     * @return list<array{message: string, schedule: string}>
     */
    private function calendar(array $bot, \DateTimeImmutable $now): array
    {
        $texts = self::rawLines($bot['b_tactiontexts'] ?? null);
        $times = self::rawLines($bot['b_tactiontimes'] ?? null);
        if ($texts === []) {
            return [];
        }
        if (count($texts) !== count($times)) {
            $this->warnings[] = 'Kalender deaktiviert: Texte und Zeiten passen nicht zusammen. Bitte den Kalender neu speichern.';
            return [];
        }

        $entries = [];
        foreach ($texts as $index => $text) {
            $text = trim($text);
            if ($text === '') {
                continue;
            }
            // minute hour day month weekday [year]
            $parts = preg_split('/\s+/', trim($times[$index]), -1, PREG_SPLIT_NO_EMPTY) ?: [];
            $schedule = implode(' ', array_slice($parts, 0, 5));
            $year = $parts[5] ?? '*';

            if (count($parts) < 5 || count($parts) > 6 || !CronExpression::isValid($schedule)) {
                $this->warnings[] = sprintf('Kalendereintrag "%s" ignoriert: ungültige Zeitangabe "%s".', self::short($text), trim($times[$index]));
                continue;
            }
            // the bot has no year field: only pass entries for this year on
            if ($year !== '*' && $year !== (string) (int) $now->format('Y')) {
                continue;
            }
            $entries[] = ['message' => $text, 'schedule' => $schedule];
        }
        return $entries;
    }

    /**
     * @param array<string, mixed> $bot
     * @return array{hello: string, wb: string, custom: \stdClass}
     */
    private function greeting(array $bot): array
    {
        $hello = self::str($bot['b_hitext'] ?? '');
        $wb = self::str($bot['b_wbtext'] ?? '');

        // keyed by user name; an object, so it stays {} in JSON when empty
        $custom = new \stdClass();
        $names = self::rawLines($bot['b_greetname'] ?? null);
        $hellos = self::rawLines($bot['b_greethello'] ?? null);
        $wbs = self::rawLines($bot['b_greetwb'] ?? null);
        if ($names !== [] && (count($names) !== count($hellos) || count($names) !== count($wbs))) {
            $this->warnings[] = 'Eigene Begrüßungen deaktiviert: Namen und Texte passen nicht zusammen. Bitte die Begrüßungen neu speichern.';
            $names = [];
        }
        foreach ($names as $index => $name) {
            $name = trim($name);
            if ($name === '') {
                continue;
            }
            // an empty field is stored as "EMPTY" and means "use the default greeting"
            $custom->{$name} = [
                'hello' => self::orDefault($hellos[$index], $hello),
                'wb' => self::orDefault($wbs[$index], $wb),
            ];
        }

        return ['hello' => $hello, 'wb' => $wb, 'custom' => $custom];
    }

    /**
     * @param array<string, mixed> $bot
     * @return list<array{command: string, reaction: list<string>, whisper_mode: int, min_level: int}>
     */
    private function commands(array $bot): array
    {
        $commands = self::rawLines($bot['b_owncmds'] ?? null);
        $reactions = self::rawLines($bot['b_cmdout'] ?? null);
        $whisper = self::rawLines($bot['b_cmdfluest'] ?? null);
        $levels = self::rawLines($bot['b_cmdlevel'] ?? null);
        if ($commands === []) {
            return [];
        }
        if (count(array_unique([count($commands), count($reactions), count($whisper), count($levels)])) !== 1) {
            $this->warnings[] = 'Eigene Befehle deaktiviert: die gespeicherten Daten passen nicht zusammen. Bitte die Befehle neu speichern.';
            return [];
        }

        $list = [];
        foreach ($commands as $index => $command) {
            $command = trim($command);
            $reaction = self::reaction($reactions[$index]);
            if ($command === '' || $reaction === []) {
                continue;
            }
            $list[] = [
                'command' => $command,
                'reaction' => $reaction,
                'whisper_mode' => (int) trim($whisper[$index]),
                'min_level' => (int) trim($levels[$index]),
            ];
        }
        return $list;
    }

    /**
     * @param array<string, mixed> $bot
     * @return list<array{pattern: string, type: string, reaction: list<string>, needs_bot_name: bool, guest_reaction: bool}>
     */
    private function patterns(array $bot): array
    {
        $patterns = self::rawLines($bot['b_kireg'] ?? null);
        $reactions = self::rawLines($bot['b_kiout'] ?? null);
        $modes = self::rawLines($bot['b_kimode'] ?? null);
        $guestModes = self::rawLines($bot['b_kigmode'] ?? null);
        $needsName = self::rawLines($bot['b_kibname'] ?? null);
        if ($patterns === []) {
            return [];
        }
        $counts = [count($patterns), count($reactions), count($modes), count($guestModes), count($needsName)];
        if (count(array_unique($counts)) !== 1) {
            $this->warnings[] = 'KI deaktiviert: die gespeicherten Daten passen nicht zusammen. Bitte die KI-Einstellungen neu speichern.';
            return [];
        }

        $list = [];
        foreach ($patterns as $index => $pattern) {
            $reaction = self::reaction($reactions[$index]);
            if (trim($pattern) === '' || $reaction === []) {
                continue;
            }
            $type = trim($modes[$index]) === '1' ? 'regex' : 'plain';
            if ($type === 'regex' && !PythonRegex::isValid($pattern)) {
                $this->warnings[] = sprintf('KI-Eintrag "%s" ignoriert: ungültiger regulärer Ausdruck.', self::short($pattern));
                continue;
            }
            $list[] = [
                'pattern' => $pattern,
                'type' => $type,
                'reaction' => $reaction,
                'needs_bot_name' => trim($needsName[$index]) === '1',
                'guest_reaction' => trim($guestModes[$index]) === '1',
            ];
        }
        return $list;
    }

    /**
     * @param array<string, mixed> $bot
     * @return list<array{name: string, questions: list<array{question: string, answer: string}>}>
     */
    private function quizzes(array $bot): array
    {
        $titles = self::rawLines($bot['b_quiztitles'] ?? null);
        $questions = self::rawLines($bot['b_quizquestions'] ?? null);
        $answers = self::rawLines($bot['b_quizanswers'] ?? null);
        if ($titles === []) {
            return [];
        }
        if (count($titles) !== count($questions) || count($titles) !== count($answers)) {
            $this->warnings[] = 'Quiz deaktiviert: die gespeicherten Daten passen nicht zusammen. Bitte die Quizze neu speichern.';
            return [];
        }

        $quizzes = [];
        foreach ($titles as $index => $title) {
            $title = trim($title);
            if ($title === '') {
                continue;
            }
            $quizQuestions = array_map('trim', explode('%SEP%', $questions[$index]));
            $quizAnswers = array_map('trim', explode('%SEP%', $answers[$index]));
            if (count($quizQuestions) !== count($quizAnswers)) {
                $this->warnings[] = sprintf('Quiz "%s" ignoriert: die Anzahl von Fragen und Antworten stimmt nicht überein.', self::short($title));
                continue;
            }
            $pairs = [];
            foreach ($quizQuestions as $q => $question) {
                if ($question !== '' && $quizAnswers[$q] !== '') {
                    $pairs[] = ['question' => $question, 'answer' => $quizAnswers[$q]];
                }
            }
            if ($pairs !== []) {
                $quizzes[] = ['name' => $title, 'questions' => $pairs];
            }
        }
        return $quizzes;
    }

    /**
     * As ConfigController checks it on saving: 1-5 characters, not a chat command; "!" otherwise.
     */
    private static function commandSign(mixed $value): string
    {
        $sign = trim(self::str($value));
        return $sign === '' || str_starts_with($sign, '/') || mb_strlen($sign) > 5 || preg_match('/\s/u', $sign) === 1
            ? '!'
            : $sign;
    }

    /**
     * What the bot shows with the Hangman state, "{n}" being the number of used tries (0-10); null for text.
     * b_hmout is "text", "smilies" or "<set>:<colour>", e.g. "gerade:ff6600" (see HangmanController).
     * Images only show if the bot is a chat admin; smilies work for every bot.
     */
    private function hangmanPicture(string $output): ?string
    {
        if ($output === self::HANGMAN_SMILIES) {
            return ':hangman{n}';
        }
        [$set, $color] = explode(':', $output, 2) + [1 => ''];
        if ($this->siteUrl === null || !in_array($set, self::HANGMAN_IMAGE_SETS, true) || preg_match('/^[0-9a-f]{6}$/', $color) !== 1) {
            return null;
        }
        return "<img src=\"{$this->siteUrl}/hangman/{$set}/{$color}/hm{n}.gif\">";
    }

    /**
     * Lines of a newline-separated column, trimmed, without empty ones.
     *
     * @return list<string>
     */
    private static function lines(mixed $value): array
    {
        return array_values(array_filter(
            array_map('trim', self::rawLines($value)),
            static fn (string $line): bool => $line !== '',
        ));
    }

    /**
     * Lines of a newline-separated column, keeping positions (for the parallel columns).
     *
     * @return list<string>
     */
    private static function rawLines(mixed $value): array
    {
        $value = trim(self::str($value));
        if ($value === '') {
            return [];
        }
        return array_map(static fn (string $line): string => rtrim($line, "\r"), explode("\n", $value));
    }

    /**
     * User names, one per line.
     *
     * @return list<string>
     */
    public static function names(mixed $value): array
    {
        $names = preg_split('/[\r\n]+/', self::str($value)) ?: [];
        return array_values(array_filter(array_map('trim', $names), static fn (string $name): bool => $name !== ''));
    }

    /**
     * @return list<string> the chat lines of a reaction ("%NEW%" starts a new line)
     */
    private static function reaction(string $value): array
    {
        return array_values(array_filter(explode('%NEW%', $value), static fn (string $line): bool => trim($line) !== ''));
    }

    private static function orDefault(string $value, string $default): string
    {
        $value = trim($value);
        return $value === '' || $value === 'EMPTY' ? $default : $value;
    }

    private static function short(string $value): string
    {
        return mb_strlen($value) > 40 ? mb_substr($value, 0, 40) . '…' : $value;
    }

    private static function str(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }
}
