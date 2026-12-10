# Connection repository scoped through integrations

Make `SmtpConnectionRepository` stop reading and writing `smtp_connections.organization_id`. Every organization-scoped query joins `integrations i ON i.id = c.integration_id` and filters on `i.organization_id`.

- `COLUMNS` becomes a joined select that yields `i.organization_id AS organization_id` and `c.integration_id`, so `SmtpConnection::fromRow` keeps filling `$organizationId`. The password associated data and every cipher caller (`SmtpConnectionHandler`, `SmtpConnectionTestHandler`, `SendMessageHandler`, the re-encrypt command) then stay unchanged.
- Add `public int $integrationId` to `SmtpConnection` (and `fromRow`/`toArray`), and `integrationId` to `SmtpConnectionPayload` (read-only), placed after `id` as in the spec example.
- `create(int $integrationId, ...)`: drop the `organization_id` column from the `INSERT`. Read the row back by id through the join; the caller passes the organization for scoping.
- `findInOrganization`, `lockInOrganization` (`FOR UPDATE` on the joined row; lock `c` only via `FOR UPDATE OF c` if supported, otherwise rely on the integration lock taken by the caller), `findEncryptedPassword`, `lockEncryptedPassword`, `replaceEncryptedPassword`, `update` and `delete` now filter by `i.organization_id`. Use a multi-table `UPDATE ... JOIN` or `DELETE c FROM ... JOIN`, or a subquery on `integration_id IN (SELECT id FROM integrations WHERE organization_id = ?)`.
- `listByOrganization` becomes `listByIntegration(int $organizationId, int $integrationId)`, ordered by `c.id`.
- `listIdsWithPassword` reads `i.organization_id` through the join (the decided key-rotation fix).
- `activate(int $integrationId, int $id)` deactivates siblings `WHERE integration_id = :integration_id AND id <> :id AND active = TRUE`, then activates the target. `deactivate` is scoped the same way.
- Add `deleteByIntegration(int $integrationId)` for integration delete.
- `findSendableForToken` already uses the join. Leave it unchanged.

## Files to Change
- `source/lib/Repository/SmtpConnectionRepository.php`: joined queries, new and renamed methods, no `organization_id` writes.
- `source/lib/Model/SmtpConnection.php`: `integrationId`.
- `source/lib/Http/SmtpConnectionPayload.php`: `integrationId` in the item.
- `source/lib/Infra/Cli/ReencryptSmtpPasswordsCommand.php`: only if the shape of `listIdsWithPassword` changes.
