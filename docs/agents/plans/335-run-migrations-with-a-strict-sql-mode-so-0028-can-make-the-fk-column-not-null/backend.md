# Backend Plan: Run migrations with a strict SQL mode so 0028 can make the FK column NOT NULL

Main plan: [plan.md](plan.md)

## Overview

Release fails on `0028` (`ALTER TABLE smtp_connections MODIFY integration_id BIGINT NOT NULL`)
with MySQL error 1832. The likely cause is a non-strict session `sql_mode`: NULL to NOT NULL
runs in place only in strict mode, and when MySQL has to copy the table instead, the foreign
key `fk_smtp_connections_integration_id` makes the ALTER fail. The fix makes the database
commands' connections strict, leaving the app's runtime connection unchanged.

## Context

- `source/lib/Infra/PdoFactory.php`: `options()` sets `Mysql::ATTR_INIT_COMMAND` to
  `SET time_zone = '+00:00'` and `ATTR_MULTI_STATEMENTS => false`. It is used by
  `Container` (app runtime), `DatabaseCommand::fromEnvironment` (the `bin/` commands) and the
  test support classes.
- `source/lib/Infra/Cli/DatabaseCommand.php:78` builds one `PdoFactory` and uses it for both
  `DatabaseServer` and `MigrationRunner`.
- Migration files must not change (checksums, `schema-migrations.md` rules).

## Steps

- [01 — Opt-in strict SQL mode in PdoFactory](backend/01-strict-mode-in-pdo-factory.md)
- [02 — Database commands use the strict factory](backend/02-database-commands-use-strict-factory.md)
- [03 — Regression test and docs](backend/03-regression-test-and-docs.md)

## CI Checks

- `source/`: `make tests` (runs `composer lint && composer tests` in the `tests` container;
  CI job running PHPUnit + linters on `source/`).

## Notes

- Init command (one statement, since multi-statements are off):
  `SET time_zone = '+00:00', sql_mode = CONCAT_WS(',', NULLIF(@@SESSION.sql_mode, ''), 'STRICT_TRANS_TABLES')`.
  `NULLIF` matters: `CONCAT_WS` skips NULL but not `''`, so an empty server `sql_mode` would
  otherwise give a leading comma. A duplicate `STRICT_TRANS_TABLES` when the server is already
  strict is accepted by MySQL.
- The cause is not confirmed on release yet (`SELECT @@sql_mode;`). The regression test in
  step 03 confirms the mechanism locally. If release still fails after this ships, the fallback
  is drop/modify/re-add the FK as new migrations (see the issue).
- Out of scope: making `Container`'s runtime connection strict.
