<?php

declare(strict_types=1);

// Do the migrations turn the schema.sql of an older commit into the current one? Loads that schema.sql into a
// scratch database on the test server (TEST_DB_*, like the tests), runs the migrations and compares the result
// with schema.sql. CI runs it against the commit before a push or the base of a pull request.
//
//   php tools/check-migrations.php [<git ref>]      default: origin/main; in DDEV: ddev exec php tools/check-migrations.php

use WkProjects\WebCore\Migrations;
use WkProjects\WebCore\SchemaDump;
use Wkqb\Tests\Support\TestDatabase;

require __DIR__ . '/../vendor/autoload.php';

$root = dirname(__DIR__);
$ref = $argv[1] ?? 'origin/main';

$git = proc_open(['git', '-C', $root, 'show', "{$ref}:schema.sql"], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
if ($git === false) {
    fwrite(STDERR, "git can't be started\n");
    exit(1);
}
$base = (string) stream_get_contents($pipes[1]);
$gitError = (string) stream_get_contents($pipes[2]);
if (proc_close($git) !== 0) {
    fwrite(STDERR, "schema.sql of {$ref} can't be read: {$gitError}");
    exit(1);
}

$db = TestDatabase::scratch('migrations');
try {
    $db->script($base);
    $applied = (new Migrations($db, "{$root}/migrations"))->migrate();
    $actual = SchemaDump::sql($db);
} finally {
    TestDatabase::dropScratch('migrations');
}

echo "schema.sql of {$ref}, then " . ($applied === [] ? 'no migrations' : implode(', ', $applied)) . ".\n";
if ($actual === file_get_contents("{$root}/schema.sql")) {
    echo "Result matches schema.sql.\n";
    exit(0);
}

$actualFile = tempnam(sys_get_temp_dir(), 'schema');
file_put_contents($actualFile, $actual);
echo "The result differs from schema.sql (- schema.sql, + result of the migrations):\n";
passthru('diff -u ' . escapeshellarg("{$root}/schema.sql") . ' ' . escapeshellarg($actualFile));
unlink($actualFile);
echo "\nEither a change of the schema has no migration in migrations/ yet, or schema.sql wasn't written again after"
    . " it (\"ddev dump-schema\"). migrations/README.md has the workflow.\n";
exit(1);
