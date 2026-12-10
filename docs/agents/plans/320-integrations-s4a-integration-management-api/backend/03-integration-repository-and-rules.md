# Integration repository, rules and messages

**Repository** (`IntegrationRepository`), new methods:

- `create(int $organizationId, string $slug, string $name): Integration`. Inserts `enabled = TRUE`. Catches `PDOException` with MySQL error 1062 on `uq_integrations_organization_id_slug` and turns it into a domain signal (e.g. `SlugTakenException` or a `null` return), so two racing creations both end as a `400`, never a `500`.
- `findOverview(int $organizationId, int $id): ?IntegrationOverview`, with the same `LEFT JOIN` on `active_integration_id` as `listByOrganization`.
- `lockForUpdate(int $organizationId, int $id): ?Integration` (`FOR UPDATE`), used by delete, activation, deactivation, connection create, and `PATCH` if useful.
- `rename(int $id, string $name): void`, `setEnabled(int $id, bool $enabled): void` (a single-row update, no organization lock), `delete(int $id): void`.

**Token links** (`ApiTokenRepository`):
- `hasActiveTokenLinked(int $integrationId): bool`, true when a link exists to a token with `revoked_at IS NULL`.
- `deleteLinksOfIntegration(int $integrationId): void`, removing the revoked tokens' links. Run it only after the check above.

**Rules** (new `IntegrationRules`, modelled on `ApiTokenRules`/`SmtpConnectionRules` and using `FieldRules`):
- `name`: required on create; string, trimmed, `should not be empty`, at most 64 characters (follow the spec's rule table for the exact limit), no control characters, as the other names.
- `slug` on create: required string, 1–64 characters, `slug must contain only lowercase letters, digits and hyphens` (upper case is rejected, not lowercased).
- `slug` already used: `slug is already used in this organization`.
- `PATCH`: a `slug` that is present and **non-null** gives `slug cannot be changed`. Absent or `null` counts as not given, per the shared rule. `enabled` is dropped on create and `PATCH`.
- Messages are public constants, like `ApiTokenRules`, so the tests and docs share them.

**Operator log**: add `INTEGRATION_CREATE`, `INTEGRATION_UPDATE`, `INTEGRATION_DELETE`, `INTEGRATION_ENABLE` and `INTEGRATION_DISABLE` to `OperatorLog`. The context key for the resource id is `connectionId` today. API-token actions pass their own id through it, and the doc says "carry their own resource id", so do the same for integrations. Alternatively, add an optional key (e.g. `integrationId`) only if the docs are changed to match. Pick one and document it in step 07.

## Files to Change
- `source/lib/Repository/IntegrationRepository.php`: create, find, lock, rename, setEnabled, delete.
- `source/lib/Repository/ApiTokenRepository.php`: active-link check, link removal.
- `source/lib/Http/IntegrationRules.php`: new.
- `source/lib/Http/OperatorLog.php`: five new actions.
- `source/lib/Model/Integration.php`, `IntegrationOverview.php`: only if a new constructor or helper is needed.
