<?php

declare(strict_types=1);

namespace Wkqb\Tests\Web;

use PHPUnit\Framework\Attributes\DataProvider;
use Wkqb\Tests\Support\RestoresSeedBot;
use Wkqb\Tests\Support\TestDatabase;
use Wkqb\Tests\Support\WebTestCase;

/**
 * Values from the database are HTML-escaped exactly once when the pages print them: stored markup
 * must neither appear raw (XSS) nor double-escaped (&amp;lt;).
 */
final class OutputEscapingTest extends WebTestCase
{
    use RestoresSeedBot;

    private const PAYLOADS = [
        'script in attribute' => '"><script>alert(1)</script>',
        'quotes, ampersand, tag' => '\'"&<b>x</b>',
    ];

    /** Column widths of the database, where the long payload doesn't fit (b_hmout: after "gerade:"). */
    private const MAX_LENGTH = ['b_cmdsign' => 5, 'b_name' => 20, 'b_cid' => 20, 'b_chatmaster' => 20, 'b_hmout' => 23];

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::rememberSeedBot();
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->restoreSeedBot();
        TestDatabase::run('DELETE FROM `user_bots` WHERE `u_id` = ?', [TestDatabase::OUTSIDER_ID]);
        $this->loginAs();
    }

    /**
     * Page => columns of the bot that it prints (each one set to the payload) and how often the
     * payload shows up on the page.
     *
     * @return array<string, array{array<string, string>, int}>
     */
    private static function specs(): array
    {
        return [
            'config' => [['b_cmdsign' => '', 'b_jointext' => ''], 2],
            'quotes' => [['b_interval' => '', 'b_hours' => '', 'b_prefix' => '', 'b_suffix' => '', 'b_quotes' => ''], 5],
            'quotelist' => [['b_quotes' => ''], 1],
            'hangman' => [['b_hmwords' => '', 'b_hmout' => 'gerade:'], 2],
            'wordmix' => [['b_wmwords' => ''], 1],
            'quiz' => [['b_quiztitles' => '', 'b_quizquestions' => '', 'b_quizanswers' => '', 'b_cmdsign' => ''], 4],
            'greetings' => [['b_hitext' => '', 'b_wbtext' => '', 'b_greetname' => '', 'b_greethello' => '', 'b_greetwb' => ''], 5],
            'cmds' => [['b_owncmds' => '', 'b_cmdout' => '', 'b_cmdfluest' => '0', 'b_cmdlevel' => '0'], 2],
            'ki' => [['b_kireg' => '', 'b_kiout' => '', 'b_kimode' => '0', 'b_kibname' => '0', 'b_kigmode' => '0'], 2],
            'calendar' => [['b_tactiontexts' => '', 'b_tactiontimes' => ' 1 1 1 * *'], 2],
            'master' => [['b_chatmaster' => '', 'b_admins' => '', 'b_mods' => '', 'b_ignored' => ''], 4],
        ];
    }

    /** @return iterable<string, array{string, string, array<string, string>, int}> */
    public static function pageFields(): iterable
    {
        foreach (self::PAYLOADS as $payloadName => $payload) {
            foreach (self::specs() as $page => [$columns, $count]) {
                yield "{$page}: {$payloadName}" => [$page, $payload, $columns, $count];
            }
        }
    }

    /**
     * @param array<string, string> $columns column => hint: '' payload alone, '0' the number 0, 'x:' payload after "x:", ' x' payload plus " x"
     */
    #[DataProvider('pageFields')]
    public function testBotFieldsAreEscapedOnce(string $page, string $payload, array $columns, int $count): void
    {
        $values = [];
        $expected = [];
        foreach ($columns as $column => $hint) {
            if ($hint === '0') {
                $values[$column] = '0';
                continue;
            }
            $fitted = self::fit($payload, self::MAX_LENGTH[$column] ?? 1000);
            $values[$column] = str_ends_with($hint, ':') ? $hint . $fitted : $fitted . $hint;
            $expected[$fitted] = ($expected[$fitted] ?? 0) + 1;
        }
        $this->setBotColumns($values);

        $response = $this->browser->get("admin/{$page}/" . TestDatabase::BOT_PUBLIC_ID);

        $this->assertOk($response, $page);
        foreach ($expected as $value => $occurrences) {
            $this->assertEscapedOnce($response->body, (string) $value, $occurrences);
        }
    }

    /** The payload, or a shorter one with the same characters for narrow columns. */
    private static function fit(string $payload, int $max): string
    {
        if (strlen($payload) <= $max) {
            return $payload;
        }
        return match (true) {
            $max >= 10 => '"><b>x</b>',
            default => '"><i>',
        };
    }

    /** @return iterable<string, array{string}> */
    public static function payloads(): iterable
    {
        foreach (self::PAYLOADS as $name => $payload) {
            yield $name => [$payload];
        }
    }

    #[DataProvider('payloads')]
    public function testLogIsEscapedOnce(string $payload): void
    {
        TestDatabase::run("INSERT INTO `system_logs` (`bot`, `level`, `logger`, `message`) VALUES (?, 'WARN', ?, ?)", [TestDatabase::BOT_ID, $payload, $payload]);

        $response = $this->browser->get('admin/log/' . TestDatabase::BOT_PUBLIC_ID);

        $this->assertOk($response);
        $this->assertEscapedOnce($response->body, $payload, 2);
    }

    /** @return iterable<string, array{string}> */
    public static function botPages(): iterable
    {
        foreach (['config', 'quotes', 'quotelist', 'hangman', 'wordmix', 'points', 'quiz', 'greetings', 'cmds', 'ki', 'calendar', 'log', 'master'] as $page) {
            yield $page => [$page];
        }
    }

    #[DataProvider('botPages')]
    public function testBotNameAndChatAreEscapedOnEveryPage(string $page): void
    {
        $payload = '\'"&<b>x</b>';   // fits the 20 characters of both columns
        $this->setBotColumns(['b_name' => $payload, 'b_cid' => $payload, 'b_hmout' => 'gerade:ff6600']);

        $response = $this->browser->get("admin/{$page}/" . TestDatabase::BOT_PUBLIC_ID);

        $this->assertOk($response, $page);
        $this->assertEscapedOnce($response->body, $payload, null);
    }

    public function testBotNameOnStartPage(): void
    {
        $payload = '"><b>x</b>';
        $this->setBotColumns(['b_name' => $payload]);

        $response = $this->browser->get('admin/start');

        $this->assertOk($response);
        $this->assertEscapedOnce($response->body, $payload, null);
    }

    public function testBotNameOnRemovebotPage(): void
    {
        $payload = '\'"&<b>x</b>';
        $this->setBotColumns(['b_name' => $payload, 'b_cid' => $payload]);
        $this->browser = new \Wkqb\Tests\Support\Browser($this->server);
        $this->loginAs(TestDatabase::COMANAGER);

        $response = $this->browser->get('admin/removebot/' . TestDatabase::BOT_PUBLIC_ID);

        $this->assertOk($response);
        $this->assertEscapedOnce($response->body, $payload, null);
    }

    public function testManagerNamesOnMasterPage(): void
    {
        $payload = '\'"&<b>x</b>';
        // the page shows the managers' current nicks
        TestDatabase::run('UPDATE `users` SET `nick` = ? WHERE `id` = ?', [$payload, TestDatabase::COMANAGER_ID]);
        try {
            $response = $this->browser->get('admin/master/' . TestDatabase::BOT_PUBLIC_ID);

            $this->assertOk($response);
            // the label and the info text of the manager's checkbox
            $this->assertEscapedOnce($response->body, $payload, 2);
        } finally {
            TestDatabase::run('UPDATE `users` SET `nick` = ? WHERE `id` = ?', [TestDatabase::COMANAGER, TestDatabase::COMANAGER_ID]);
        }
    }

    public function testAccountDataIsEscapedOnce(): void
    {
        $nick = '\'"&<b>x</b>';
        $mail = '"><script>alert(1)</script>';
        TestDatabase::run('UPDATE `users` SET `nick` = ?, `mail` = ? WHERE `id` = ?', [$nick, $mail, TestDatabase::MASTER_ID]);
        try {
            $response = $this->browser->get('changedata');

            $this->assertOk($response);
            $this->assertEscapedOnce($response->body, $nick, 1);
            $this->assertEscapedOnce($response->body, $mail, 1);
        } finally {
            TestDatabase::run('UPDATE `users` SET `nick` = ?, `mail` = ? WHERE `id` = ?', [TestDatabase::USER, 'tester@example.org', TestDatabase::MASTER_ID]);
        }
    }

    public function testInvalidHangmanWordInTheWarningIsEscapedOnce(): void
    {
        $this->setBotColumns(['b_hmout' => 'gerade:ff6600']);

        $response = $this->browser->submit('admin/hangman/' . TestDatabase::BOT_PUBLIC_ID, ['hmshow' => '1', 'hmwords' => '<b>x</b>&"', 'imgSet' => 'gerade', 'imgColor' => 'ff6600']);

        $this->assertOk($response);
        // element content: tags and & are escaped, quotes need not be
        $this->assertStringContainsString('Das Wort "&lt;b&gt;x&lt;/b&gt;&amp;"" enthielt', $response->body);
        $this->assertStringNotContainsString('&amp;lt;', $response->body);
    }

    public function testQuizMismatchWarningIsEscapedOnce(): void
    {
        $title = '<i>t</i>&';

        $response = $this->browser->submit('admin/quiz/' . TestDatabase::BOT_PUBLIC_ID, [
            'quiztitles' => ['Hauptstädte', $title],
            'quizquestions' => ['Deutschland?%SEP%Frankreich?', "a\nb"],
            'quizanswers' => ['Berlin%SEP%Paris', 'a'],
        ]);

        $this->assertOk($response);
        $this->assertStringContainsString('Quiz "&lt;i&gt;t&lt;/i&gt;&amp;" nicht', $response->body);
        $this->assertStringNotContainsString('&amp;lt;', $response->body);
    }

    /** @param array<string, string> $values */
    private function setBotColumns(array $values): void
    {
        $sets = implode(', ', array_map(static fn (string $c): string => "`{$c}` = ?", array_keys($values)));
        TestDatabase::run("UPDATE `bots` SET {$sets} WHERE `b_id` = ?", [...array_values($values), TestDatabase::BOT_ID]);
    }

    /** @param int|null $count exact number of occurrences, null for at least one */
    private function assertEscapedOnce(string $body, string $payload, ?int $count): void
    {
        $escaped = htmlspecialchars($payload, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        if ($count === null) {
            $this->assertStringContainsString($escaped, $body);
        } else {
            $this->assertSame($count, substr_count($body, $escaped), "'{$escaped}' should appear {$count} times");
        }
        foreach (['<script>alert', '"><script', '<b>x</b>', '"><b>', '"><i>', '&<b'] as $raw) {
            $this->assertStringNotContainsString($raw, $body, 'unescaped markup');
        }
        // the help texts of the forms are plain markup in <template class="info"> now, nothing is escaped twice
        foreach (['&amp;lt;', '&amp;gt;', '&amp;quot;', '&amp;#039;', '&amp;amp;'] as $doubleEscaped) {
            $this->assertStringNotContainsString($doubleEscaped, $body, 'double escaped');
        }
    }
}
