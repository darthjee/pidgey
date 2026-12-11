# Persistence

Database access rules, the database scripts and the migrations runner are specified in
[architecture/database.md](architecture/database.md); the tables themselves in
[organizations/data-model.md](organizations/data-model.md). This doc builds on both and
does not repeat them.

```
Handler / Service                      (owns the transaction)
  → Repository  (Pidgey\Repository\)   (repositories.md; SQL, prepared statements)
  → PDO         (Container::pdo())     (connection.md; one per request)
  ← row → Entity (Pidgey\Model\)       (entities.md; readonly, fromRow())
```

| File | Content |
| --- | --- |
| [connection.md](persistence/connection.md) | The runtime connection: `PdoFactory` options, UTC session time zone, one PDO per request through `Container::pdo()`, transaction ownership and the `Transaction` helper. |
| [schema-migrations.md](persistence/schema-migrations.md) | Migration files: the initial ones (one table per file, names, numbering, foreign-key order) and the integrations expand, backfill, backfill re-run, S4 and contract changes. |
| [entities.md](persistence/entities.md) | `Pidgey\Model\` entities: readonly classes, `fromRow()`, column-to-property mapping, PHP types for dates, booleans, enums and JSON. |
| [repositories.md](persistence/repositories.md) | `Pidgey\Repository\` classes: construction, column lists, finders, inserts, updates, locking, organization scoping, time parameters. |
| [testing.md](persistence/testing.md) | Repository and schema tests: transaction-rollback isolation, fixtures, what each table must test. |
