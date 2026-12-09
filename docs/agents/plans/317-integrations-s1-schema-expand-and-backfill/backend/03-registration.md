# Default integration at registration

Inject `IntegrationRepository` into `Registration` and call `createDefault($organization->id)` right after `$this->organizations->create(...)`, inside the existing `$this->transaction->run(...)`, so the organization, its `default` integration and its first user are committed or rolled back together. Update the `Container::registration()` wiring.

The `INTEGRITY_VIOLATION` handling stays as is: a fresh organization cannot collide on `(organization_id, slug)`.

Tests: registering creates exactly one `default` integration for the new organization; a registration that fails (e.g. username taken) leaves no organization and no integration behind. Update unit tests that construct `Registration` directly.

## Files to Change

- `source/lib/Auth/Registration.php` — create the `default` integration in the transaction
- `source/lib/Container.php` — pass the repository to `Registration`
- `source/tests/integration/Auth/` (registration tests) — new assertions
- `source/tests/unit/Auth/` (registration unit tests, if any) — constructor update
