# Plan: Run migrations with a strict SQL mode so 0028 can make the FK column NOT NULL

Issue: [335-run-migrations-with-a-strict-sql-mode-so-0028-can-make-the-fk-column-not-null.md](../../issues/335-run-migrations-with-a-strict-sql-mode-so-0028-can-make-the-fk-column-not-null.md)

## Overview

`PdoFactory` gets an opt-in strict SQL mode, added to the session by its init command.
`DatabaseCommand::fromEnvironment` turns it on for the connections it opens (migrate,
create-db, drop-db, wait-for-db). The app's runtime connection (`Container`) keeps today's
options. No migration file changes.

See [backend.md](backend.md) for the full plan.
