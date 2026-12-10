# Connections inside the integration

Turn the standalone `SmtpConnections` page into a section component, e.g. `IntegrationSmtpConnections.jsx`, that takes `integrationId` (and the step-04 callback) and is rendered inside the detail page. Reuse the existing table, row buttons, test modal and controllers; delete the old page and its page key.

- `SmtpConnectionsController.load` calls `client.list(integrationId)`.
- **New connection** links to `#/integrations/:integrationId/smtp-connections/new`.
- Activate: the returned item becomes the only active row of this integration. Then call the integration callback so its `activeSmtpConnectionId` follows. Deactivate does the same, with `null`.
- Reword `NoActiveConnectionNotice` and the deactivate / delete-active confirmations per integration: this integration stops sending until another of its connections is activated. Drop the organization wording.
- Activating while the integration is disabled is allowed, and the test email works whatever the integration's state.

Specs: the nested list call; activation affecting only the shown integration's rows and calling the callback; the reworded confirmations and notice (including an empty list); the New connection link.

## Files to Change
- `frontend/assets/js/components/resources/smtpConnections/pages/SmtpConnections.jsx` — becomes the section component (renamed or replaced), mounted by `Integration.jsx`.
- `frontend/assets/js/components/resources/smtpConnections/pages/controllers/SmtpConnectionsController.js` — `integrationId`, the callback, the reworded messages.
- `frontend/assets/js/components/resources/smtpConnections/pages/helpers/SmtpConnectionsHelper.jsx` — the New connection link.
- `frontend/assets/js/components/resources/smtpConnections/pages/connections/NoActiveConnectionNotice.jsx`, `ActivateConnectionButton.jsx`, `DeactivateConnectionButton.jsx` — wording and JSDoc.
- `frontend/specs/assets/js/components/resources/smtpConnections/**` — updated specs.
