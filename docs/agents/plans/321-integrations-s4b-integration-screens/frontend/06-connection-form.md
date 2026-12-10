# Connection form: nested create and edit

Keep `SmtpConnectionForm` shared.

**Create** (`SmtpConnectionNew.jsx`):
- reads `integrationId` with `Router.extractParams('/integrations/:integrationId/smtp-connections/new', …)`;
- loads the integration first, to show its name in the heading. A `404` shows "Integration not found" with a link to `#/integrations`, and no form;
- posts with `client.create(integrationId, attributes)`.

**Edit** (`SmtpConnectionEdit.jsx`) keeps `#/smtp-connections/:id/edit` and takes `integrationId` from the loaded item. A `404` shows "SMTP connection not found" with a link to `#/integrations`.

After create or save, and on Cancel, both go to `#/integrations/:integrationId`. Replace the fixed `LIST_PATH` and `LIST_HREF` (`/smtp-connections`).

Specs: the create path's params, the integration-not-found state, the redirect targets after create, save and cancel, and the connection-not-found link.

## Files to Change
- `frontend/assets/js/components/resources/smtpConnections/pages/SmtpConnectionNew.jsx`, `SmtpConnectionEdit.jsx` — route params, loading the integration, not-found states.
- `frontend/assets/js/components/resources/smtpConnections/pages/controllers/SmtpConnectionFormController.js` — `integrationId`, the nested create, the redirect target.
- `frontend/assets/js/components/resources/smtpConnections/pages/helpers/SmtpConnectionFormHelper.jsx` — back and cancel links.
- `frontend/specs/assets/js/components/resources/smtpConnections/pages/**` — updated specs.
