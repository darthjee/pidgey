# Routing and navigation

Wire the new page key into the hash router, the page map and the Organization dropdown, the
same three places every existing route touches.

- `frontend/assets/js/utils/routing/HashRouteResolver.js` — add `['/request-logs',
  'request-logs']` to the `ROUTES` array, next to the other flat (param-less) entries like
  `['/integrations', 'integrations']` / `['/api-tokens', 'api-tokens']`, before the catch-all
  `['/', 'home']`.
- `frontend/assets/js/components/helpers/AppHelper.jsx` — import the new page component (built
  in Step 03) and add `['request-logs', <RequestLogs />]` to the `PAGES` map.
- `frontend/assets/js/components/common/header/helpers/HeaderHelper.jsx` —
  `renderOrganizationDropdown`: add `<NavDropdown.Item href="#/request-logs">Request
  log</NavDropdown.Item>` right after the existing `#/api-tokens` item. Update the function's
  JSDoc (which currently lists Settings/Integrations/API tokens by name) to mention Request log
  too.

## Files to Change

- `frontend/assets/js/utils/routing/HashRouteResolver.js` — new route entry.
- `frontend/assets/js/components/helpers/AppHelper.jsx` — new page-map entry + import.
- `frontend/assets/js/components/common/header/helpers/HeaderHelper.jsx` — new dropdown item +
  JSDoc update.
