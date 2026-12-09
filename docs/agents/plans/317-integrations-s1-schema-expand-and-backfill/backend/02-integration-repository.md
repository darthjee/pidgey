# Integration model and repository

Add an `Integration` model (readonly, `fromRow`, same style as `SmtpConnection` / `Organization`, using `Row` helpers) with `id`, `organizationId`, `slug`, `name`, `enabled`, `createdAt`, `updatedAt`.

Add `IntegrationRepository` (PDO, `Sql` helpers like the other repositories):

- constants `DEFAULT_SLUG = 'default'` and `DEFAULT_NAME = 'Default'` — the only place these values live in PHP (the backfill SQL repeats them as literals);
- `createDefault(int $organizationId): Integration` — plain insert, enabled; used inside the registration transaction;
- `findDefault(int $organizationId): ?Integration` — select by `(organization_id, slug)`;
- `findOrCreateDefault(int $organizationId): Integration` — `INSERT INTO integrations (organization_id, slug, name, enabled) VALUES (…) ON DUPLICATE KEY UPDATE id = id`, then `findDefault`; race-safe through the unique `(organization_id, slug)`. Document it as the S1 deploy-window fallback, to be removed in S2.

Wire `integrationRepository()` in `Container` (lazy, like `smtpConnectionRepository()`).

Add `IntegrationRepositoryTest` (integration suite): `createDefault` values; `findOrCreateDefault` creates once and returns the existing row on a second call; the same slug in two organizations is accepted, a second `default` in one organization is rejected by the unique index.

## Files to Change

- `source/lib/Model/Integration.php` — new model
- `source/lib/Repository/IntegrationRepository.php` — new repository
- `source/lib/Container.php` — `integrationRepository()` factory
- `source/tests/integration/Repository/IntegrationRepositoryTest.php` — new tests
- `source/tests/integration/ContainerTest.php` — cover the new factory if the other factories are covered there
