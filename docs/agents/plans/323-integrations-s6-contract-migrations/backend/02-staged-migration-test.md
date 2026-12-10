# Staged-migration test for the re-runs and the contract

The shared test database is fully migrated, so window rows can't be seeded there. Add a test that builds its own throwaway database, created with the CI `root` user, the same way `DatabaseServer` / `db:create` does:

- create a uniquely named database (e.g. `<DB_NAME>_staged_<random>`), and drop it in `tearDown` (also on failure);
- copy `0001`–`0024` from `source/migrations/` into a temporary directory and migrate with `MigrationRunner` (constructor takes `PDO`, database name, directory and lock timeout);
- seed window rows the way 0.6.0 writes them, with plain SQL (not `Fixtures`, which targets the final schema);
- copy `0025`–`0030` into the directory and migrate again.

Cases:

1. **Window rows are fixed.** Set up: an organization registered without a `default` integration; a connection with `organization_id` set and `integration_id` `NULL`; a non-revoked token with no link; a revoked token with no link. After migrating: one `default` for that organization, the connection in it (`active` and `updated_at` kept), the live token linked to it, and the revoked token still with no link.
2. **A deleted `default` is not brought back.** An organization with only a non-default integration and no orphan rows still has no `default` afterwards.
3. **Idempotence.** Running the `0025`–`0027` SQL twice before `0028` duplicates nothing.
4. **Backstop.** Migrate up to `0027`, insert a connection with `integration_id` `NULL`, then apply `0028`: it fails with a `MigrationException`, and `integration_id` is still nullable (DDL is atomic).
5. **Final shape.** After `0030`, `smtp_connections` has no `organization_id` or `active_organization_id`, and the foreign key and index on it are gone.
6. **Password still decrypts.** A password encrypted with associated data `(organizationId, connectionId)` before the contract still decrypts after `0030`.

Delete `source/tests/integration/Schema/IntegrationsBackfillTest.php`: it seeds legacy rows on the migrated database, which `0028`/`0030` make impossible. Its re-run cases are covered above.

## Files to Change

- `source/tests/integration/Schema/ContractMigrationsTest.php` (new): the staged test above.
- `source/tests/integration/Schema/IntegrationsBackfillTest.php`: delete.
- `source/tests/support/` (optional): a small helper for the throwaway database, if it keeps the test readable.
