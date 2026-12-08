# Frontend part

Create `docs/agents/specs/integrations/frontend.md`, written like `docs/agents/frontend/screens.md` (one subsection per screen: route, data loaded, actions, messages, error handling).

Contents:

- **Integrations list:** name, slug, enabled state, whether it has an active connection (from `activeSmtpConnectionId`); actions create, enable/disable, delete.
- **Integration create:** `name` and `slug` (slug format hint; immutable after creation, stated in the UI); `400` field errors shown inline.
- **Integration detail:** rename, enable/disable toggle, its SMTP connections listed and managed inside it (create, edit, delete, test, activate/deactivate — activation presented as choosing the integration's one active connection), and a clear state when it has no active connection or is disabled ("this integration cannot send").
- **Integration delete:** confirmation; a `409 INTEGRATION_IN_USE` answer is shown with guidance to disable the integration or revoke the linked tokens first.
- **API token creation:** a mandatory multi-select of the organization's integrations (from `GET /integrations.json`); the form cannot be submitted with none; the `400` is shown on the field. State that links cannot be changed later.
- **API token list:** each token's linked integrations shown read-only (from the `integrations` field).
- **SMTP connection screens:** the organization-wide connection list goes away; existing wording about "the organization's active connection" and `409 NO_SMTP_CONNECTION` is reworded for integrations.
- **Fixtures:** frontend fixtures copy the admin API examples of `admin-api.md` byte for byte once folded in, as `frontend/testing.md` requires.

## Files to Change

- `docs/agents/specs/integrations/frontend.md` — new spec part.
