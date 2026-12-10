# Routes and navigation

Register the routes and page keys from the shared contract. `/integrations/new` and `/integrations/:integrationId/smtp-connections/new` must come before `/integrations/:id`, because the first match wins. Remove `/smtp-connections` and `/smtp-connections/new`, and the `smtp-connections` page key in `AppHelper`. Keep `/smtp-connections/:id/edit`.

In the header's **Organization** dropdown, replace **SMTP connections** with **Integrations** (`#/integrations`).

Specs:
- each new route resolves to its key;
- `#/integrations/new` and `#/integrations/3/smtp-connections/new` are not captured by `/integrations/:id`;
- `#/smtp-connections` and `#/smtp-connections/new` resolve to `home`;
- the header shows **Integrations** and no **SMTP connections**.

## Files to Change
- `frontend/assets/js/utils/routing/HashRouteResolver.js` — the route table.
- `frontend/assets/js/components/helpers/AppHelper.jsx` — the page keys: `integrations`, `integration-new` and `integration` added, `smtp-connections` removed.
- `frontend/assets/js/components/common/header/helpers/HeaderHelper.jsx` — the dropdown item.
- `frontend/specs/assets/js/utils/routing/HashRouteResolverSpec.js`, `frontend/specs/assets/js/components/helpers/AppHelperSpec.js`, `frontend/specs/assets/js/components/common/header/helpers/HeaderHelperSpec.js` — updated specs.
