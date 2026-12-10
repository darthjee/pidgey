# Update the docs

Name the new rule, not the retired one:

- `organizations/data-model/smtp-connections.md`: remove the `organization_id` and `active_organization_id` rows, mark `integration_id` non-null, drop `organization_id` from "Indexes", remove the "until slice S6" notes, and add `0025`–`0030` to the migration list (with the narrowed `0025`).
- `organizations/data-model.md`: remove "`smtp_connections.organization_id` column still exists, unused, until it is dropped (S6)".
- `persistence/schema-migrations.md`: add a "Contract" table with `0025`–`0030`, and say why `0025` is narrowed.
- `deployment/operations.md`: replace the "redeploying #319 over #320" repair section with the S6 limit. Only the release with S4/S5 or later can be redeployed over the S6 schema, and older code fails because the column is gone. Add recovery for a `0028` failure: find the rows with `SELECT id FROM smtp_connections WHERE integration_id IS NULL`, assign or delete them, and rerun the workflow.
- `email/password-encryption.md`: keep "`integrations.organization_id`" and drop the "never the legacy `smtp_connections.organization_id`" wording.
- `specs/integrations/rollout.md`: mark S6 **Built** (#323), with as-built links, and record the `0025` narrowing. #324 deletes the file later.
- `architecture/database.md`: check that the expand/contract text needs no change.

## Files to Change

- `docs/agents/organizations/data-model/smtp-connections.md`
- `docs/agents/organizations/data-model.md`
- `docs/agents/persistence/schema-migrations.md`
- `docs/agents/deployment/operations.md`
- `docs/agents/email/password-encryption.md`
- `docs/agents/specs/integrations/rollout.md`
