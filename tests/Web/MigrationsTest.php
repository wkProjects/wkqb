<?php

declare(strict_types=1);

namespace Wkqb\Tests\Web;

use RuntimeException;
use WkProjects\WebCore\Database;
use WkProjects\WebCore\Migrations;
use WkProjects\WebCore\SchemaDump;
use Wkqb\Tests\Support\TestDatabase;
use Wkqb\Tests\Support\WebTestCase;

/**
 * Migrations (bin/console db:migrate) and schema.sql. The runner tests use a scratch database and migration
 * files in a temporary directory; tools/check-migrations.php checks the real migrations in CI.
 */
final class MigrationsTest extends WebTestCase
{
    private Database $db;
    private string $directory;

    protected function setUp(): void
    {
        parent::setUp();
        $this->db = TestDatabase::scratch('migrations_runner');
        $this->directory = sys_get_temp_dir() . '/wkqb-migrations-' . bin2hex(random_bytes(4));
        mkdir($this->directory);
    }

    protected function tearDown(): void
    {
        array_map(unlink(...), glob($this->directory . '/*') ?: []);
        rmdir($this->directory);
        TestDatabase::dropScratch('migrations_runner');
        parent::tearDown();
    }

    public function testAppliesThePendingMigrationsOnceInTheOrderOfTheirNames(): void
    {
        $this->file('0002-fill.sql', "INSERT INTO `a` (`x`) VALUES (1);\nINSERT INTO `a` (`x`) VALUES (2);");
        $this->file('0001-create.sql', 'CREATE TABLE `a` (`x` int NOT NULL);');
        $this->file('README.md', 'not a migration');
        $migrations = new Migrations($this->db, $this->directory);

        $this->assertSame(['0001-create.sql', '0002-fill.sql'], $migrations->pending());
        $this->assertSame(['0001-create.sql', '0002-fill.sql'], $migrations->migrate());
        $this->assertSame(2, $this->db->value('SELECT COUNT(*) FROM `a`'));

        $this->file('0003-more.sql', 'INSERT INTO `a` (`x`) VALUES (3);');
        $this->assertSame(['0003-more.sql'], $migrations->migrate());
        $this->assertSame([], $migrations->migrate());
        $this->assertSame(3, $this->db->value('SELECT COUNT(*) FROM `a`'));
    }

    public function testStopsAtTheFailingStatementAndDoesNotRecordItsMigration(): void
    {
        $this->file('0001-ok.sql', 'CREATE TABLE `a` (`x` int NOT NULL);');
        $this->file('0002-broken.sql', "CREATE TABLE `b` (`x` int NOT NULL);\nALTER TABLE `missing` ADD `y` int;\nCREATE TABLE `c` (`x` int NOT NULL);");
        $this->file('0003-later.sql', 'CREATE TABLE `d` (`x` int NOT NULL);');
        $migrations = new Migrations($this->db, $this->directory);
        $started = [];

        try {
            $migrations->migrate(function (string $name) use (&$started): void {
                $started[] = $name;
            });
            $this->fail('No exception for the failing migration');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('Migration 0002-broken.sql failed', $e->getMessage());
            $this->assertStringContainsString(".missing' doesn't exist", $e->getMessage());
        }
        $this->assertSame(['0001-ok.sql', '0002-broken.sql'], $started);
        $this->assertSame(['0002-broken.sql', '0003-later.sql'], $migrations->pending());
        // MariaDB commits each CREATE/ALTER: the statement before the error stays, the ones after it don't run
        $this->assertSame(['a', 'b', Migrations::TABLE], $this->tables());

        // Fixed so it can run again on top of what it already did (migrations/README.md)
        $this->file('0002-broken.sql', "CREATE TABLE IF NOT EXISTS `b` (`x` int NOT NULL);\nCREATE TABLE `c` (`x` int NOT NULL);");
        $this->assertSame(['0002-broken.sql', '0003-later.sql'], $migrations->migrate());
        $this->assertSame(['a', 'b', 'c', 'd', Migrations::TABLE], $this->tables());
    }

    public function testRejectsASqlFileWithAnotherName(): void
    {
        $this->file('add-something.sql', 'SELECT 1;');
        $this->expectExceptionMessage('Migration add-something.sql: the name must look like 0001-add-something.sql');
        (new Migrations($this->db, $this->directory))->pending();
    }

    public function testSchemaSqlIsADumpOfTheMigratedSchema(): void
    {
        $this->db->script((string) file_get_contents(dirname(__DIR__, 2) . '/schema.sql'));

        $this->assertSame([], (new Migrations($this->db, dirname(__DIR__, 2) . '/migrations'))->pending(), 'schema.sql lacks migrations: "ddev migrate", then "ddev dump-schema"');
        $this->assertSame(file_get_contents(dirname(__DIR__, 2) . '/schema.sql'), SchemaDump::sql($this->db), 'schema.sql is not as "ddev dump-schema" writes it');
    }

    public function testConsoleCommandFindsTheTestDatabaseUpToDate(): void
    {
        $this->assertStringContainsString('Datenbank ist aktuell.', $this->runConsole('db:migrate', '--status'));
        $this->assertStringContainsString('Datenbank ist aktuell.', $this->runConsole('db:migrate'));
    }

    private function file(string $name, string $sql): void
    {
        file_put_contents("{$this->directory}/{$name}", $sql);
    }

    /** @return list<string> */
    private function tables(): array
    {
        $tables = array_map(static fn (array $row): string => (string) array_values($row)[0], $this->db->all('SHOW TABLES'));
        sort($tables);
        return $tables;
    }
}
