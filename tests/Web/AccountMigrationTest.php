<?php

declare(strict_types=1);

namespace Wkqb\Tests\Web;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use WkProjects\WebCore\Database;
use WkProjects\WebCore\Migrations;
use WkProjects\WebCore\PasswordReset;
use WkProjects\WebCore\SchemaDump;
use Wkqb\Tests\Support\TestDatabase;

/** Rehearse the real account migrations and operator SQL with populated pre-0004 tables. */
final class AccountMigrationTest extends TestCase
{
    private const ROOT = __DIR__ . '/../..';
    private const STEPS = [
        '0004-rename-user-columns.sql',
        '0005-rename-reset-request-columns.sql',
        '0006-add-user-banned-and-mail-key.sql',
    ];

    private Database $db;
    private Migrations $migrations;

    protected function setUp(): void
    {
        $this->db = TestDatabase::scratch('account_migration');
        $this->db->script((string) file_get_contents(self::ROOT . '/schema.sql'));
        $this->db->script((string) file_get_contents(self::ROOT . '/tests/fixtures/legacy-accounts.sql'));
        $this->forgetSteps();
        $this->migrations = new Migrations($this->db, self::ROOT . '/migrations');
    }

    protected function tearDown(): void
    {
        TestDatabase::dropScratch('account_migration');
    }

    public function testForwardAndReverseKeepDataAndCounters(): void
    {
        $before = SchemaDump::sql($this->db);
        $accounts = $this->db->all('SELECT * FROM users ORDER BY u_id');
        $queue = $this->db->all('SELECT * FROM reset_requests ORDER BY r_id');
        $links = $this->db->all('SELECT * FROM user_bots ORDER BY u_id');
        $bots = $this->db->all('SELECT * FROM bots ORDER BY b_id');
        $counters = $this->counters();
        self::assertSame([], $this->duplicates());
        self::assertSame(self::STEPS, $this->migrations->migrate());
        self::assertSame([], $this->migrations->migrate());
        self::assertSame(file_get_contents(self::ROOT . '/schema.sql'), SchemaDump::sql($this->db));

        self::assertSame($accounts, $this->db->all(
            'SELECT id AS u_id, nick AS u_nick, password AS u_pass, password_version AS u_password_version,
                    mail AS u_mail, registered_at AS u_reg, last_login AS u_last_login, reset_hash AS u_reset_hash,
                    reset_expires AS u_reset_expires, login_failures AS u_login_failures, login_locked_until AS u_login_locked_until
             FROM users ORDER BY id',
        ));
        self::assertSame($queue, $this->db->all('SELECT id AS r_id, login AS r_login, requested_at AS r_time FROM reset_requests ORDER BY id'));
        self::assertSame($links, $this->db->all('SELECT ub.* FROM user_bots ub JOIN users u ON u.id = ub.u_id ORDER BY ub.u_id'));
        self::assertSame($bots, $this->db->all('SELECT b.* FROM bots b JOIN users u ON u.id = b.b_master ORDER BY b.b_id'));
        self::assertSame($counters, $this->counters());
        self::assertSame(0, $this->db->value('SELECT COUNT(*) FROM users WHERE banned <> 0'));
        self::assertSame(['Master@example.org', null, null], array_column($this->db->all('SELECT mail_key FROM users ORDER BY id'), 'mail_key'));
        self::assertSame(['id' => 5, 'nick' => 'Müller'], (new PasswordReset($this->db))->accountForToken(str_repeat('a', 64)));

        $this->db->script((string) file_get_contents(self::ROOT . '/tools/account-migration/reverse.sql'));
        self::assertSame($accounts, $this->db->all('SELECT * FROM users ORDER BY u_id'));
        self::assertSame($queue, $this->db->all('SELECT * FROM reset_requests ORDER BY r_id'));
        self::assertSame($links, $this->db->all('SELECT * FROM user_bots ORDER BY u_id'));
        self::assertSame($bots, $this->db->all('SELECT * FROM bots ORDER BY b_id'));
        self::assertSame($counters, $this->counters());
        $this->forgetSteps();
        self::assertSame($before, SchemaDump::sql($this->db));
    }

    public function testDuplicatePreflightUsesTheMailCollationAndStopsBeforeRenaming(): void
    {
        $this->db->query("UPDATE users SET u_mail = 'mástER@EXAMPLE.ORG ' WHERE u_id = 9");
        $duplicates = $this->duplicates();
        self::assertSame([5, 9], array_column($duplicates, 'u_id'));
        self::assertSame('[mástER@EXAMPLE.ORG ]', $duplicates[1]['mail']);
        $before = SchemaDump::sql($this->db);
        try {
            $this->migrations->migrate();
            self::fail('Duplicate nonempty email should stop 0004');
        } catch (RuntimeException $e) {
            self::assertStringContainsString('Duplicate email addresses', $e->getMessage());
        }
        self::assertSame($before, SchemaDump::sql($this->db));
        $this->db->query("UPDATE users SET u_mail = '' WHERE u_id = 9");
        self::assertSame(self::STEPS, $this->migrations->migrate());
    }

    /** @return iterable<string, array{int}> */
    public static function steps(): iterable
    {
        foreach (self::STEPS as $index => $name) {
            yield $name => [$index];
        }
    }

    #[DataProvider('steps')]
    public function testRetryAfterDdlCommittedWithoutItsRecord(int $step): void
    {
        foreach (self::STEPS as $i => $name) {
            $this->db->script((string) file_get_contents(self::ROOT . '/migrations/' . $name));
            if ($i === $step) {
                break;
            }
            $this->db->query('INSERT INTO schema_migrations (name) VALUES (?)', [$name]);
        }

        self::assertSame(array_slice(self::STEPS, $step), $this->migrations->migrate());
        self::assertSame(file_get_contents(self::ROOT . '/schema.sql'), SchemaDump::sql($this->db));
        self::assertSame(3, $this->db->value('SELECT COUNT(*) FROM users'));
        self::assertSame(2, $this->db->value('SELECT COUNT(*) FROM reset_requests'));
    }

    /** @return iterable<string, array{string, int}> */
    public static function unexpectedSchemas(): iterable
    {
        yield 'user' => ['ALTER TABLE users DROP COLUMN u_last_login', 0];
        yield 'queue' => ['ALTER TABLE reset_requests DROP COLUMN r_time', 1];
        yield 'missing nickname index' => ['DROP INDEX u_nick ON users', 0];
        yield 'unrelated mail index' => ['CREATE INDEX mail ON users (u_mail)', 2];
    }

    #[DataProvider('unexpectedSchemas')]
    public function testGuardsRejectUnexpectedSchema(string $damage, int $step): void
    {
        $this->db->script($damage);
        try {
            $this->migrations->migrate();
            self::fail('Unexpected schema went unnoticed');
        } catch (RuntimeException $e) {
            self::assertStringContainsString(self::STEPS[$step], $e->getMessage());
            self::assertStringContainsString('Unexpected', $e->getMessage());
        }
        self::assertSame(array_slice(self::STEPS, $step), $this->migrations->pending());
    }

    public function testResumeWhenTheMailIndexWasNeverCreated(): void
    {
        $this->migrations->migrate();
        $this->db->query('DELETE FROM schema_migrations WHERE name = ?', [self::STEPS[2]]);
        $this->db->script('DROP INDEX mail ON users');

        self::assertSame([self::STEPS[2]], $this->migrations->migrate());
        self::assertSame(file_get_contents(self::ROOT . '/schema.sql'), SchemaDump::sql($this->db));
    }

    private function forgetSteps(): void
    {
        $this->db->query('DELETE FROM schema_migrations WHERE name IN (?, ?, ?)', self::STEPS);
    }

    /** @return list<array<string, mixed>> */
    private function counters(): array
    {
        return $this->db->all("SELECT TABLE_NAME, AUTO_INCREMENT FROM information_schema.TABLES
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('users', 'reset_requests') ORDER BY TABLE_NAME");
    }

    /** @return list<array<string, mixed>> */
    private function duplicates(): array
    {
        return $this->db->all((string) file_get_contents(self::ROOT . '/tools/account-migration/duplicate-mails.sql'));
    }
}
