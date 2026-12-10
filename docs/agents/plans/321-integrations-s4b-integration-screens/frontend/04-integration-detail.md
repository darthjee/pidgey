# Integration detail

Create `Integration.jsx` for `#/integrations/:id`. It loads `IntegrationsClient.get(id)`; a `404` shows "Integration not found" with a link to `#/integrations`. The page shows, in order:
1. a header with the name, the read-only slug and an enabled/disabled badge;
2. the **cannot send** notice, listing each reason that applies (disabled, no active connection);
3. an inline rename form: name only, trimmed, 1–255 characters, with `400` details on the name field. `slug` is never sent;
4. **Enable**/**Disable**, using the same confirmation as the list;
5. **Delete**: `204` goes to `#/integrations`; `409 INTEGRATION_IN_USE` stays on the page with the message and the guidance; `404` goes to the list, which says the integration no longer exists;
6. the connections section from step 05.

A successful action replaces the shown integration with the item it returns. The page exposes a way for the connections section to refresh `activeSmtpConnectionId` after activate or deactivate (a callback that patches the item locally), so the notice updates without a reload.

Specs: loading and the `404`; rename never sending `slug`, and showing a `400` on the field; the notice for each reason and for both; enable/disable replacing the item; delete (`204` redirect, `409` with guidance).

## Files to Change
- `frontend/assets/js/components/resources/integrations/pages/Integration.jsx` — new.
- `frontend/assets/js/components/resources/integrations/pages/controllers/IntegrationController.js` — new.
- `frontend/assets/js/components/resources/integrations/pages/helpers/IntegrationHelper.jsx` — new; includes the cannot-send notice.
- `frontend/specs/assets/js/components/resources/integrations/**` — specs.
