# Migrations

Changes to the database schema, as plain SQL files. `bin/console db:migrate` applies the files the database hasn't
seen yet, in the order of their names, and records each one in the table `schema_migrations`. In production it runs
as the post-deployment command in Coolify, in the new container:

    php /var/www/bin/console db:migrate

A failing migration makes the command and deployment fail. Coolify runs it once the new container is
healthy, so the new code may already be serving requests. **For the account renames in 0004–0006,
keep both versions offline until verification.** Follow the [account upgrade](#account-upgrade-00040006) below.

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

## Account upgrade 0004–0006

This is a coordinated exception to the usual overlap rule. Web-core 2 requires the renamed columns and the
previous image requires the old ones. Existing users must sign in again. Account IDs, password hashes, versions,
lockouts, reset links, queued requests, `bots.b_master` and `user_bots.u_id` stay intact.

### Test instance with a production copy

- Keep the instance private. Use a separate database and credentials, a dedicated hostname in `COOLIFY_URL`
  and a mail sink in `MAILER_DSN` (`null://null` discards mail). A copied queue can contain real recipients.
- Disable scheduled jobs and isolate Kubernetes, Webkicks and bot traffic **before starting the container**.
  Point `KUBE_API_ENDPOINT` and `WEBKICKS_FETCH_URL` at test services and use test credentials. Block live
  integrations at the network boundary. A copy contains working bot IDs and may have autostart enabled.
- Use the SQL files in [tools/account-migration](../tools/account-migration) from this checkout. They are
  outside the image and the forward migration directory. Use the preflight and verification steps below.
  Loading `schema.sql` or running `ddev seed` would overwrite data on the copy.
- After verification, use dedicated test accounts to check login, registration, a nickname change across bots,
  master transfer and deletion refusal, bot pages and the API. Test a password change with two sessions and
  two tabs. Only the changing browser should stay signed in. To test a full reset, direct mail to the sink,
  run `php /var/www/bin/console cron:password-resets` once and follow the captured link.

### Preflight and cutover

1. On the **legacy schema**, run [duplicate-mails.sql](../tools/account-migration/duplicate-mails.sql) privately
   before scheduling and again under the write freeze. It must return zero rows. The comparison uses the column
   collation, including case, accents and trailing spaces. Resolve each conflict with the account holders and
   clear `u_reset_hash` and `u_reset_expires` for changed addresses. Empty addresses can be shared.
   Migration 0004 also stops before the first rename if it finds duplicates.
2. Before deploying, serve HTTP 503 with `Retry-After` on all hostnames at the proxy, including `/api/*` and
   `/countbots.php`. Verify externally and use a private, database-independent health check. If this is unavailable,
   stop the app and migrate from a single isolated job with public routing disabled. Warn operators that bot
   commands using the API will be interrupted.
3. Pause and drain requests, external writers, other deploys and `cron:password-resets`, `cron:cleanup-bots`,
   `cron:supervise-bots` and `cron:cleanup-sessions`. Confirm the database, schema and migration records through
   0003. Recheck duplicates. Record row counts, next IDs, indexes and bot links. Save the previous image and
   a consistent backup and verify that it restores. Update any external SQL using the renamed columns.
4. Run **one** migration runner. Observe the Coolify post-deployment command or run
   `php /var/www/bin/console db:migrate` in the isolated job with the hook disabled. Stop on any error.
5. Check `php /var/www/bin/console db:migrate --status` and the three exact filenames in `schema_migrations`.
   Compare `SHOW CREATE TABLE` and `SHOW INDEX` for `users` and `reset_requests` with [schema.sql](../schema.sql).
   Verify all old names are gone, types and defaults match, `nick` and `mail` are unique, `mail_key` is virtual
   with `NULLIF(mail, '')`, and `idx_reset_hash` is present. Check next IDs separately against the backup.
   Compare the renamed fields, counts, reset state and bot links with the frozen source. All bans start at zero.
6. Keep production probes read-only. Even a login writes state. After verification, retire old containers, check
   health and reopen routing and jobs. Record when writes resumed and monitor login, reset and bot errors.

To restrict account access, set `users.banned` to `1` for the verified user ID. Any nonzero value blocks login and
ends existing sessions on their next check. Set it to `0` to lift the ban. Bots keep running and the supervisor
and machine API remain available. Any manual password replacement must also increment `password_version` and clear
both reset fields in the same statement.

### Recovery

Keep traffic, jobs and deployment hooks paused. Stop the candidate and check that no runner is active.

- **Interrupted DDL.** Inspect definitions and the ledger. A rename can commit before its file is recorded.
  Retry 0004 or 0005 only for the exact pre-step or post-step definitions, including the nickname index.
  Stop if both names exist, neither exists or a definition differs. Inspect each addition in 0006 separately.
  After fixing the cause, rerun `db:migrate` and repeat verification.
- **Before any application writes since backup.** To return to the previous image, verify which steps ran and
  that all objects to remove belong to this upgrade. Run [reverse.sql](../tools/account-migration/reverse.sql)
  under maintenance, stopping on errors. Verify the restored definitions, indexes, counters, rows and ownership
  links against the backup. Only then remove the matching records with the SQL below, confirm the prior ledger
  and redeploy the previous image. If reversal fails, restore the verified backup.
- **After any application writes.** Take a fresh snapshot and prefer a forward fix. Reversing the schema or
  restoring the earlier backup in place could lose edits, revocations, queue changes, bot settings or points.
  If necessary, restore separately, reconcile writes and external effects, and switch the image and database
  together. Prevent replay of consumed reset links and duplicate mail.

```sql
DELETE FROM `schema_migrations`
WHERE `name` IN ('0004-rename-user-columns.sql', '0005-rename-reset-request-columns.sql',
                 '0006-add-user-banned-and-mail-key.sql');
```
