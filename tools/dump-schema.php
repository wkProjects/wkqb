<?php

declare(strict_types=1);

// Writes schema.sql from the database of the .env (DDEV: "ddev dump-schema"), after "bin/console db:migrate"
// applied a new migration there. migrations/README.md has the whole workflow.

use Wkqb\Migrations;
use Wkqb\Tests\Support\SchemaDump;

/** @var Wkqb\App $app */
$app = require __DIR__ . '/../bootstrap.php';

$pending = Migrations::ofProject($app->db)->pending();
if ($pending !== []) {
    fwrite(STDERR, 'Not applied yet, run "bin/console db:migrate" first: ' . implode(', ', $pending) . "\n");
    exit(1);
}
file_put_contents(dirname(__DIR__) . '/schema.sql', SchemaDump::sql($app->db));
echo "schema.sql written.\n";
