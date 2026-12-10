# Docs fold-in

Update `docs/agents/` in the same change set, following the spec's [fold-in map](../../../specs/integrations.md#fold-in-map), so every affected doc names the new rule instead of the retired one:

- `api/endpoints/pidgey-admin/integrations.md`: the full integration API as built, with the new `slug` messages, `"slug": null` as "not given", and a log line on every enable and disable.
- `api/endpoints/pidgey-admin/smtp-connections.md`: nested list and create, `integrationId` in the item, activation under the integration lock, the organization-wide routes removed.
- `api/endpoints/pidgey-admin.md`: the operator-log actions, and how the integration id is carried in the context.
- `api/conventions/errors.md`: `INTEGRATION_IN_USE` (409) in the specific-codes registry.
- `organizations/data-model/smtp-connections.md`, `organizations/data-model/integrations.md`, `organizations/data-model.md`, `email/smtp-connections.md`, `email/password-encryption.md`: at most one active connection **per integration**, `organization_id` nullable and no longer written (dropped in S6), the organization taken from the integration for the associated data.
- Other docs naming the retired rules: `overview/terminology.md`, `organizations/scope.md`, `organizations/entities.md`, `frontend/api-compatibility.md`.
- **Spec:** in `specs/integrations/admin-api.md` and `specs/integrations/rollout.md`, replace the five **Pending decision** notes with the decisions, including rollout.md's S4 rollback limits:
  - S4-created connections are invisible to the S3 screens;
  - a possible `500` on S3 activation in `default`;
  - no password-key rotation while rolled back.

  Update the migration-sequence row for S4 (nullable `organization_id` plus the index drop), and mark S4a as built in the spec headers, as S1–S3 did.

## Files to Change
- The files listed above under `docs/agents/`.
