# Issue: Run migrations with a strict SQL mode so 0028 can make the FK column NOT NULL

## Description

The release migration step fails on `0028` with MySQL error 1832. The likely cause is a
non-strict session `sql_mode` in release. The fix makes the migrator's database connection
use a strict SQL mode, without editing any migration file.

## Problem

The latest release fails on the `release` job, step **Run migrations**:

```
Migration failed: .../migrations/0028_make_smtp_connections_integration_id_not_null.sql:
SQLSTATE[HY000]: General error: 1832 Cannot change column 'integration_id':
used in a foreign key constraint 'fk_smtp_connections_integration_id'
```

`0028` runs `ALTER TABLE smtp_connections MODIFY integration_id BIGINT NOT NULL`, and
`integration_id` carries `fk_smtp_connections_integration_id` (added in `0015`).

MySQL only lets you change a column that is part of a foreign key when it can do the ALTER
**in place**. If it has to fall back to `ALGORITHM=COPY` while `foreign_key_checks=1`, it
raises error 1832. Changing a column from NULL to NOT NULL runs in place **only when the
session's SQL mode is strict** (`STRICT_TRANS_TABLES` / `STRICT_ALL_TABLES`).

- Locally and in CI (`mysql:9` image, default strict mode) the migration passes.
- In release the session is most likely **not strict**. `PdoFactory` only sets `time_zone`
  and leaves `sql_mode` to the server, so MySQL falls back to COPY and fails.
- Not yet confirmed: `SELECT @@sql_mode;` on release has not been run.

`0023` (`organization_id` from NOT NULL to NULL) did not hit this because going to NULL can
always run in place.

### State of release

- `0025`–`0027` are applied. `0028` failed as a whole (a single DDL statement) and is not
  recorded in `schema_migrations`, so the next run retries it.
- Release has one organization and two SMTP connections. The org's `default` integration
  exists (`0017`/`0020`, recreated by `0025` if it had orphan rows), legacy connections were
  backfilled by `0018`/`0021`/`0026`, and connections created after S4 always set
  `integration_id`. So no NULLs are expected in `integration_id`; the failure is only about
  the ALTER algorithm. To check once DB access is available:
  `SELECT COUNT(*) FROM smtp_connections WHERE integration_id IS NULL;`

## Expected Behavior

`bin/migrate` applies `0028`–`0030` in release, whatever the server's global `sql_mode` is,
and the migrations behave the same in release as locally and in CI.

## Solution

Make the database connection used by the **migrator** (`bin/migrate`, built through
`DatabaseCommand` / `PdoFactory`) enforce a strict SQL mode for its session, e.g. by adding
this to its init command:

```sql
SET SESSION sql_mode = CONCAT_WS(',', @@sql_mode, 'STRICT_TRANS_TABLES')
```

No migration file changes: `0028` stays as merged and its checksum stays valid.

### Scope

In scope:
- strict `sql_mode` on the migrator's connection only (`migrate`, and the other
  `DatabaseCommand` actions if they share the connection);
- a note in `docs/agents/persistence/schema-migrations.md` (and wherever the runner's
  connection is documented) explaining why the migrator forces strict mode.

Out of scope:
- making the application's runtime connection strict (it would change insert/update
  behaviour in release). Possible follow-up issue;
- the backfill strategy (it stays "connections go into the org's `default` integration";
  no lowest-id fallback is needed).

### Alternatives considered

- **`SET foreign_key_checks = 0` around the ALTER inside 0028:** not possible.
  `Mysql::ATTR_MULTI_STATEMENTS` is `false` and the runner sends each file as a single
  statement. Splitting it into several files would mean editing or renumbering merged
  migrations, which `rollout.md` forbids, and it would rely on every migration sharing
  one connection.
- **Drop the FK, modify the column, re-add the FK (as new migrations):** works, but a
  failure in the middle leaves no FK and a rerun breaks on `DROP FOREIGN KEY`. Kept as the
  **fallback** if release still fails after this fix.
- **Global strict mode on every connection:** broader behaviour change for the app; out of
  scope here.

### Edge cases

- The server's `sql_mode` may already contain `STRICT_TRANS_TABLES`. The appended value
  must not break the statement (a duplicate entry in `sql_mode` is accepted by MySQL, but
  the implementation can also check for it first).
- The server's `sql_mode` may be empty, so `CONCAT_WS` must not produce a leading comma.

### Testing strategy

- Unit test: the PDO options / init command used by the migrator include strict mode,
  and the app connection's options are unchanged.
- Integration test (if practical): with the global `sql_mode` set to non-strict, running
  the migrations from scratch through `0028` succeeds.
- Release: the `release` job's **Run migrations** step passes and applies `0028`–`0030`.
