# Migrations

Changes to the database schema, as plain SQL files. `bin/console db:migrate` applies the files the database hasn't
seen yet, in the order of their names, and records each one in the table `schema_migrations`. In production it runs
as the post-deployment command in Coolify, in the new container:

    php /var/www/bin/console db:migrate

Coolify runs the command after the new container is healthy. A migration error fails the deployment,
but the new container may already be serving requests.

The runner is `WkProjects\WebCore\Migrations` in `wkprojects/web-core`.

## Workflow

1. Write `migrations/NNNN-what-it-does.sql`: the next free number (`0001`, `0002`, …), then lower-case words with
   dashes. Statements are separated by `;`.
2. `ddev migrate` applies it to the DDEV database (`ddev migrate --status` lists what's pending).
3. `ddev dump-schema` writes `schema.sql` from the DDEV database. The tests build their database from it, and it
   lists the applied migrations, so a database loaded from it has none pending.
4. Commit the migration and `schema.sql` together.

Trying things by hand in the DDEV database (phpMyAdmin) is fine, but what gets committed has to come from the
migration: CI (`tools/check-migrations.php`) loads the `schema.sql` of the commit before, runs the migrations and
fails if the result isn't the new `schema.sql`. Locally: `ddev exec php tools/check-migrations.php [<git ref>]`
(default `origin/main`).

A migration that was deployed is never changed or renamed (the name is what's recorded): write a new one.

## Writing a migration

**There is no rollback.** MariaDB commits every `CREATE`, `ALTER` and `DROP` immediately. If a statement fails, the
ones before it stay applied, the migration is not recorded, and the deployment fails. You then fix the file and
deploy again, so it runs a second time on top of the half-done first run. Write it so that works:

- `ADD COLUMN IF NOT EXISTS`, `DROP COLUMN IF EXISTS`, `CREATE INDEX IF NOT EXISTS`, `DROP INDEX IF EXISTS`,
  `CREATE TABLE IF NOT EXISTS`, `DROP TABLE IF EXISTS`
- data changes that skip rows already done (`UPDATE … WHERE new_column IS NULL`)
- or a single statement per file

Data changes that must happen completely or not at all go between `START TRANSACTION;` and `COMMIT;`. Only
`INSERT`/`UPDATE`/`DELETE` there: a `CREATE`/`ALTER`/`DROP` inside commits the transaction.

**Old and new code usually overlap.** Make the schema work for the code before and after the deployment.

- New columns get a default (or allow `NULL`), so the old code's `INSERT`s still work.
- Remove a column or table only in a later deployment, once no deployed code uses it any more. Renaming is the same:
  add the new one, copy, switch the code, then drop the old one later.

**Big tables block.** An `ALTER` on a table with millions of rows can take minutes. Ask MariaDB not to lock it,
so it fails at once instead of blocking the site if it can't:

    ALTER TABLE `system_logs` ADD INDEX IF NOT EXISTS `example` (`level`), ALGORITHM=INPLACE, LOCK=NONE;

**Example**: the points of 2026 (table `points` instead of the column `bots.b_points`), written as migrations.
`0001-add-points.sql`, deployed with the code that uses the table:

    CREATE TABLE IF NOT EXISTS `points` (
      `b_id` varchar(10) NOT NULL,
      `p_key` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
      `p_name` varchar(50) NOT NULL,
      `p_points` int(11) NOT NULL,
      PRIMARY KEY (`b_id`,`p_key`),
      KEY `toplist` (`b_id`,`p_points`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

`0002-drop-bots-points.sql`, in a later deployment (before it, the old code still read the column):

    ALTER TABLE `bots` DROP COLUMN IF EXISTS `b_points`;

## Account bans and password changes

To restrict account access, set `users.banned` to `1` for the verified user ID. Any nonzero value blocks login and
ends existing sessions on their next check. Set it to `0` to lift the ban. Bots keep running and the supervisor
and machine API remain available. Any manual password replacement must also increment `password_version` and clear
both reset fields in the same statement.
