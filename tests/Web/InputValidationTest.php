<?php

declare(strict_types=1);

namespace Wkqb\Tests\Web;

use PHPUnit\Framework\Attributes\DataProvider;
use Wkqb\Tests\Support\RestoresSeedBot;
use Wkqb\Tests\Support\TestDatabase;
use Wkqb\Tests\Support\WebTestCase;

/**
 * Input the bot can't handle is rejected when saving, with a message, instead of only showing up
 * as a warning in the bot log when the bot downloads its config (Wkqb\Bot\ConfigExporter).
 */
final class InputValidationTest extends WebTestCase
{
    use RestoresSeedBot;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::rememberSeedBot();
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->restoreSeedBot();
        $this->loginAs();
    }

    /** @return iterable<string, array{string, string}> */
    public static function validQuoteTimes(): iterable
    {
        yield 'list' => ['0,30', '*'];
        yield 'step' => ['*/5', '8-22'];
        yield 'spaces are removed' => ['0, 30', ' 8 - 16 '];
    }

    #[DataProvider('validQuoteTimes')]
    public function testValidQuoteTimesAreSaved(string $minutes, string $hours): void
    {
        $response = $this->browser->submit('admin/quotes/' . TestDatabase::BOT_PUBLIC_ID, $this->quotesForm($minutes, $hours));

        $this->assertOk($response);
        $this->assertStringContainsString('Die Einstellungen wurden gespeichert', $response->body);
        $this->assertSame((string) preg_replace('/\s+/', '', $minutes), $this->bot()['b_interval']);
        $this->assertSame((string) preg_replace('/\s+/', '', $hours), $this->bot()['b_hours']);
    }

    /** @return iterable<string, array{string, string}> */
    public static function invalidQuoteTimes(): iterable
    {
        yield 'minute 60' => ['60', '*'];
        yield 'hour 24' => ['0', '24'];
        yield 'slash lost' => ['*5', '*'];
        yield 'letters' => ['jede', '*'];
        yield 'two fields in one' => ['0 12', '*'];
    }

    #[DataProvider('invalidQuoteTimes')]
    public function testInvalidQuoteTimesAreRejected(string $minutes, string $hours): void
    {
        $response = $this->browser->submit('admin/quotes/' . TestDatabase::BOT_PUBLIC_ID, $this->quotesForm($minutes, $hours));

        $this->assertOk($response);
        $this->assertStringContainsString('Die Zeitangabe ist ungültig', $response->body);
        $this->assertSame('0,10,20,30,40,50', $this->bot()['b_interval']);
        $this->assertSame('*', $this->bot()['b_hours']);
    }

    /** @return array<string, string> */
    private function quotesForm(string $minutes, string $hours): array
    {
        return ['interval' => $minutes, 'hours' => $hours, 'prefix' => '', 'suffix' => '', 'quotes' => "Erster Spruch\nZweiter Spruch"];
    }

    public function testCalendarKeepsValidAndRemovesInvalidEntries(): void
    {
        $response = $this->browser->submit('admin/calendar/' . TestDatabase::BOT_PUBLIC_ID, [
            'tactiontext' => ['Kaffee!', 'Kaputt', 'Weihnachten', 'Nie'],
            'tactionminute' => ['0', '*5', '0', '0'],
            'tactionhour' => ['12', '*', '8', '0'],
            'tactionday' => ['', '*', '24', '31'],
            'tactionmonth' => ['*', '*', '12', '2'],
            'tactionwday' => ['1-5', '*', '*', '*'],
            'tactionyear' => ['', '*', '2026', '*'],
        ]);

        $this->assertOk($response);
        $this->assertStringContainsString('Der Eintrag "Kaputt" hat eine ungültige Zeitangabe', $response->body);
        $this->assertStringContainsString('Der Eintrag "Nie" hat eine ungültige Zeitangabe', $response->body);
        $this->assertSame("Kaffee!\nWeihnachten", $this->bot()['b_tactiontexts']);
        $this->assertSame("0 12 * * 1-5 *\n0 8 24 12 * 2026", $this->bot()['b_tactiontimes']);
    }

    public function testCalendarAcceptsSteps(): void
    {
        $this->browser->submit('admin/calendar/' . TestDatabase::BOT_PUBLIC_ID, [
            'tactiontext' => ['Jede Viertelstunde'],
            'tactionminute' => ['*/15'],
            'tactionhour' => ['8 - 22'],
            'tactionday' => ['*'],
            'tactionmonth' => ['*'],
            'tactionwday' => ['*'],
            'tactionyear' => ['*'],
        ]);

        $this->assertSame('*/15 8-22 * * * *', $this->bot()['b_tactiontimes']);
    }

    public function testKiRemovesInvalidRegexes(): void
    {
        $response = $this->browser->submit('admin/ki/' . TestDatabase::BOT_PUBLIC_ID, [
            'kireg' => ['guten morgen', '\\d{3}', '(kaputt', '\\p{L}+', '(klammer'],
            'kiout' => ['Morgen!', 'Zahl!', 'x', 'y', 'Klammer!'],
            'kimode' => ['0', '1', '1', '1', '0'],
            'kibname' => ['0', '0', '0', '0', '0'],
            'kigmode' => ['1', '1', '1', '1', '1'],
        ]);

        $this->assertOk($response);
        $this->assertStringContainsString('Der reguläre Ausdruck "(kaputt" ist ungültig', $response->body);
        $this->assertStringContainsString('Der reguläre Ausdruck "\\p{L}+" ist ungültig', $response->body);
        // plain text patterns are never interpreted as regex, so "(klammer" is fine there
        $this->assertSame("guten morgen\n\\d{3}\n(klammer", $this->bot()['b_kireg']);
        $this->assertSame("0\n1\n0", $this->bot()['b_kimode']);
    }

    public function testTooLongCommandSignIsRejected(): void
    {
        $response = $this->browser->submit('admin/config/' . TestDatabase::BOT_PUBLIC_ID, ['cmdsign' => '!!!!!!', 'jointext' => 'Hallo', 'guestmode' => '1', 'canstartgames' => '0']);

        $this->assertOk($response);
        $this->assertStringContainsString('Das Befehlszeichen darf höchstens 5 Zeichen lang sein', $response->body);
        $this->assertSame('!', $this->bot()['b_cmdsign']);
    }

    public function testZeroIsAValidText(): void
    {
        // empty() treats "0" as empty; a command or calendar entry "0" must not vanish
        $this->browser->submit('admin/cmds/' . TestDatabase::BOT_PUBLIC_ID, ['cmdname' => ['0'], 'cmdout' => ['0'], 'cmdfluest' => ['0'], 'cmdlevel' => ['0']]);
        $this->browser->submit('admin/calendar/' . TestDatabase::BOT_PUBLIC_ID, [
            'tactiontext' => ['0'], 'tactionminute' => ['0'], 'tactionhour' => ['12'], 'tactionday' => ['*'],
            'tactionmonth' => ['*'], 'tactionwday' => ['*'], 'tactionyear' => ['*'],
        ]);

        $this->assertSame('0', $this->bot()['b_owncmds']);
        $this->assertSame('0', $this->bot()['b_cmdout']);
        $this->assertSame('0', $this->bot()['b_tactiontexts']);
    }
}
