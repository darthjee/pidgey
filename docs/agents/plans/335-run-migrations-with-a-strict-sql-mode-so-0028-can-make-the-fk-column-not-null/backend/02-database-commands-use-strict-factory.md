# Database commands use the strict factory

In `DatabaseCommand::fromEnvironment`, build the factory as `new PdoFactory(strictSqlMode: true)`.
It is shared by `DatabaseServer` (wait-for-db, create-db, drop-db) and `MigrationRunner`
(migrate). Strict mode on the server-level commands is harmless, and one factory keeps the
code simple. Update the method's docblock to say the commands' sessions are strict.

`DatabaseCommandTest` builds the command through closures, so it should need no change. If a
test covers `fromEnvironment` wiring, check it still passes.

## Files to Change
- `source/lib/Infra/Cli/DatabaseCommand.php` — strict factory in `fromEnvironment`, docblock.
