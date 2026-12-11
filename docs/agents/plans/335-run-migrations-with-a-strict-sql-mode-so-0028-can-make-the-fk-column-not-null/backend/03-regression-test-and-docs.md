# Regression test and docs

Add an integration test reproducing the release failure, following the throwaway-database
pattern of `tests/integration/Schema/ContractMigrationsTest.php` (copy migrations up to a
version into a temp directory, run a `MigrationRunner` on a `ThrowawayDatabase`):

- **Non-strict session fails (documents the cause):** migrate up to `0027` with a connection
  whose session ran `SET SESSION sql_mode = ''`, then applying `0028` fails with error 1832.
  If MySQL 9 turns out to allow the ALTER even in non-strict mode, the cause in the issue is
  wrong. Then do not ship this fix as is: report it on the PR and fall back to the
  drop/modify/re-add FK approach from the issue.
- **Strict factory succeeds:** same setup, but the runner's connection comes from
  `new PdoFactory(strictSqlMode: true)` after a `SET SESSION sql_mode = ''`-style non-strict
  start. Since the init command runs at connect time, use a session where the strict init
  command is applied on top of the non-strict mode (e.g. connect with the strict factory,
  `SET SESSION sql_mode = ''`, then re-run the factory's init command, or assert
  `@@SESSION.sql_mode` includes `STRICT_TRANS_TABLES` on a fresh strict connection and run
  0028 on it). `0028` applies and `integration_id` is `NOT NULL`.
- **Empty `sql_mode` gives no leading comma:** on a strict-factory connection, after
  `SET SESSION sql_mode = ''` and re-running the init command's `sql_mode` expression,
  `@@SESSION.sql_mode` is exactly `STRICT_TRANS_TABLES`.

Docs:
- `docs/agents/persistence/connection.md`: the init command table row; describe the strict
  variant, that only the `bin/` database commands use it, and why (in-place ALTER of FK
  columns, error 1832 on release for `0028`).
- `docs/agents/persistence/schema-migrations.md` (or `architecture/database.md#migrations`,
  wherever the runner's connection is described): one line saying migrations run in a strict
  session whatever the server's `sql_mode`.

## Files to Change
- `source/tests/integration/Schema/StrictMigrationSessionTest.php` (new) — the tests above.
- `docs/agents/persistence/connection.md` — strict init command.
- `docs/agents/persistence/schema-migrations.md` — migrations run in a strict session.
