# Add the repository and wire it into the Container

Add `source/lib/Repository/IntegrationRequestLogRepository.php`: `final class`, constructed with `PDO $pdo` only, a private `COLUMNS` constant listing every column, and a single method:

```php
public function create(
    int $organizationId,
    ?int $integrationId,
    int $apiTokenId,
    string $recipient,
    IntegrationRequestLogStatus $status,
): IntegrationRequestLog
```

Per `docs/agents/persistence/repositories.md`: one `INSERT` with named placeholders, then re-read the row by `lastInsertId()` so `created_at` (the `CURRENT_TIMESTAMP` default) comes back populated, and return the `IntegrationRequestLog` built via `fromRow()`. No other method: no `findById()`/`findInOrganization()` is added here either, since nothing in this issue needs to read a single row back (the table has no unique key beyond `id`, and the next consumer, #372, needs a *list*, not a single-row lookup — leave that finder to #372, per the issue's "Scope" section). Do not add any update/status-change method — none is needed anywhere in this epic (the send flow is synchronous).

Wire it into `Pidgey\Http\Container` the same way `IntegrationRepository` is wired (see `source/lib/Container.php`'s `integrationRepository()` for the exact shape to copy): a private nullable property, a memoized getter `integrationRequestLogRepository(): IntegrationRequestLogRepository`, and the `use` import.

## Files to Change

- `source/lib/Repository/IntegrationRequestLogRepository.php` — new repository, `create()` only.
- `source/lib/Container.php` — add the property, `use` import and memoized getter.
