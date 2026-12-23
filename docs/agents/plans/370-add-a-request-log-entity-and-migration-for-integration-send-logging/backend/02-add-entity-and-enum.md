# Add the entity and status enum

Add `source/lib/Model/IntegrationRequestLogStatus.php`: a string-backed PHP enum per `docs/agents/persistence/entities.md#enums`, cases `Sent = 'sent'` and `Failed = 'failed'` (values match the `status` ENUM column exactly).

Add `source/lib/Model/IntegrationRequestLog.php`: `final readonly class` with public promoted constructor properties, one per column, camelCase (`id`, `organizationId`, `integrationId` as `?int`, `apiTokenId`, `recipient`, `status` as `IntegrationRequestLogStatus`, `createdAt` as `DateTimeImmutable`), plus the `fromRow()` static factory using `Pidgey\Model\Row` helpers (`Row::int()`, `Row::string()`, `Row::enum()`, `Row::dateTime()`; `integration_id` is nullable — follow the existing nullable-column pattern, e.g. how another entity reads an optional FK column). No `updatedAt` (the table has no `updated_at`).

Update `docs/agents/persistence/entities.md`:

- Add `integration_request_logs` → `IntegrationRequestLog` to the "Shape" table.
- Add `integration_request_logs.status` → `IntegrationRequestLogStatus` (`Sent`, `Failed`) to the "Enums" table.

## Files to Change

- `source/lib/Model/IntegrationRequestLogStatus.php` — new enum.
- `source/lib/Model/IntegrationRequestLog.php` — new entity.
- `source/tests/unit/Model/IntegrationRequestLogTest.php` — new unit test for `fromRow()`: every column converted to the right type, `integrationId` as `null` when the column is `NULL`, a missing column and an unknown `status` value both throwing (per `docs/agents/persistence/testing.md#entities-unit-suite`).
- `docs/agents/persistence/entities.md` — add the two table rows above.
