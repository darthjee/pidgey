# Add token-scoped resolution to the SMTP connection repository

Add `SmtpConnectionRepository::findSendableForToken(int $apiTokenId, int $organizationId, ?string $integrationSlug = null): ?SmtpConnection`. It is the single query of the spec (`docs/agents/specs/integrations.md#performance-and-security`):

```sql
SELECT c.<COLUMNS>
FROM api_token_integrations l
JOIN integrations i ON i.id = l.integration_id
JOIN smtp_connections c ON c.active_integration_id = i.id
WHERE l.api_token_id = :api_token_id
  AND i.organization_id = :organization_id
  AND i.enabled = TRUE
  [AND i.slug = :slug]            -- only when $integrationSlug !== null
ORDER BY i.id
LIMIT 1
```

- Build the slug condition in PHP only when the argument is non-null, instead of `(:slug IS NULL OR ...)`, so the selector-less plan stays simple.
- Prefix the existing `COLUMNS` list with the `c.` alias (or add an aliased variant) and reuse `fetchOne`.
- Docblock: explain the rule (linked, same organization from the token row, enabled, active connection, lowest id). Say that the organization filter is applied even though links are created within one organization, and that S3 callers pass no slug (the selector is S5).
- Remove `findActiveInOrganization`. Its only caller is `SendMessageHandler` (step 02), and remove its tests in `SmtpConnectionRepositoryTest` too.

Repository tests (`source/tests/integration/Repository/SmtpConnectionRepositoryTest.php`, or a new `SmtpConnectionRepositorySendableTest.php` if the file grows too long), with rows built through `Fixtures`:

- a linked, enabled integration with an active connection is returned;
- a disabled integration, an integration without an active connection, and an unlinked usable integration of the same organization are skipped;
- with two candidates, the lowest integration id wins even when the higher one's link was inserted first;
- a link row to another organization's integration (inserted directly) is never returned, even when that integration is enabled and active;
- a token without links returns `null`;
- a connection whose `integration_id` is `NULL` is never returned;
- with a slug: it narrows to that integration, returns `null` for a disabled or connectionless one, and never returns an unlinked one.

## Files to Change

- `source/lib/Repository/SmtpConnectionRepository.php` — add `findSendableForToken`, remove `findActiveInOrganization`.
- `source/tests/support/Fixtures.php` — `smtpConnection()` gains `?int $integrationId = null` (written to `integration_id`); new `apiTokenIntegration(int $apiTokenId, int $integrationId): void` inserting into `api_token_integrations`. Keep both documented like the other helpers.
- `source/tests/integration/Repository/SmtpConnectionRepositoryTest.php` — new resolution tests, `findActiveInOrganization` tests removed.
