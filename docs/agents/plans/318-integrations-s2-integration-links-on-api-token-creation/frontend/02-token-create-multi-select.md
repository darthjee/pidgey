# Mandatory integration multi-select on token create

On `#/api-tokens/new`, next to **Name** and **Scopes**:

- Load the integrations with `IntegrationsClient.list()` when the page mounts. Show a loading state, and show an error if the load fails, in the same style as the other list loads.
- Render a multi-select, either a checkbox list like the scopes or a react-bootstrap multi-select; match the scopes UI for consistency.
  - Each option shows `name` and `slug`.
  - Options with `enabled === false` or `activeSmtpConnectionId === null` are still selectable, and carry a "cannot send now" note.
- **Preselection:** when exactly one integration is returned, it starts selected. With two or more, nothing is selected. The user can always untick.
- With **no integrations** at all, the form says one is needed first and submit is disabled. This cannot happen after S2's backfill, but it is handled.
- **Client-side rule:** add `validateIntegrationIds(ids, field = 'integrationIds')` in `fieldValidators.js`. With none selected it returns an inline error and no call is made. Wire it into `ApiTokenFormRules.validate`.
- `ApiTokenFormRules.mapValidationDetails`: `fieldOf` also maps details matching `\bintegrationIds\b` to the `integrationIds` field, so a `400` (for example an integration deleted meanwhile) shows on the field.
- `ApiTokenNewController`: adds `toggleIntegration(id)` (like `toggleScope`) and sends `integrationIds: fields.integrationIds` on submit.
- Show a note on the form: the integrations of a token **cannot be changed later**; to change them, create a new token and revoke this one.
- The one-time token panel is unchanged.

Specs (Jasmine):
- the integrations load, and the load-failure state;
- one integration is preselected, several are not;
- the "cannot send now" marker;
- no call when none is selected;
- `integrationIds` is sent;
- a `400` detail is mapped to the field;
- the empty state;
- the immutability note.

## Files to Change
- `frontend/assets/js/components/resources/apiTokens/pages/ApiTokenNew.jsx` — state for integrations and selection
- `frontend/assets/js/components/resources/apiTokens/pages/controllers/ApiTokenNewController.js` — load, toggle, submit
- `frontend/assets/js/components/resources/apiTokens/pages/controllers/ApiTokenFormRules.js` — validate and map `integrationIds`
- `frontend/assets/js/components/resources/apiTokens/pages/helpers/ApiTokenNewHelper.jsx` — render the multi-select, notes and empty state
- `frontend/assets/js/utils/validation/fieldValidators.js` — `validateIntegrationIds`
- The matching specs under `frontend/specs/assets/js/...`
