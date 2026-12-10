# Integrations list and create

Create `resources/integrations/pages/` following the existing page / controller / helper pattern.

**List** (`Integrations.jsx`):
- loads `IntegrationsClient.list()`, in API order;
- shows an empty state;
- each row shows the name (linking to `#/integrations/:id`), the slug, an enabled/disabled badge, and whether it has an active connection. A row that cannot send says so.
- **New integration** button;
- per-row **Enable**/**Disable** (disable confirms, with the warning about linked tokens) and **Delete**:
  - delete confirms first, saying its connections are deleted too and that this cannot be undone;
  - `204` removes the row;
  - `409 INTEGRATION_IN_USE` shows `error.message` plus the guidance (disable it, or revoke its tokens);
  - `404` reloads the list and says the integration no longer exists.
- Errors of row actions show on the list.

**Create** (`IntegrationNew.jsx`):
- fields: **Name** and **Slug**;
- the form states the slug format and that the slug cannot be changed later;
- client-side rules: name trimmed to 1–255 characters, slug matching `^[a-z0-9-]{1,64}$`. A failing rule shows an inline error and makes no call.
- `400 VALIDATION_FAILED` details go inline on the field they name; anything else is a submit error.
- On success, go to `#/integrations/:id`, where the detail page's notice says it cannot send until a connection is added and activated.

Put the confirm messages and the name/slug rules in shared modules (e.g. `IntegrationRules.js`, plus messages exported from a controller), so the detail page (step 04) reuses them.

Specs: the list states (empty, disabled, no active connection), enable/disable updating the row, delete (confirm, `204`, `409` with guidance, `404`), and create (client-side rules with no call, inline `400` details, the slug immutability text, the redirect).

## Files to Change
- `frontend/assets/js/components/resources/integrations/pages/Integrations.jsx`, `IntegrationNew.jsx` — new pages.
- `frontend/assets/js/components/resources/integrations/pages/controllers/IntegrationsController.js`, `IntegrationNewController.js`, `IntegrationRules.js` — new.
- `frontend/assets/js/components/resources/integrations/pages/helpers/IntegrationsHelper.jsx`, `IntegrationNewHelper.jsx` — new.
- `frontend/specs/assets/js/components/resources/integrations/**` — specs.
