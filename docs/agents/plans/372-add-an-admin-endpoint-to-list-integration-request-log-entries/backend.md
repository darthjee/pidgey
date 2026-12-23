# Backend Plan: Add an admin endpoint to list integration request log entries

Main plan: [plan.md](plan.md)

## Steps

- [01 — Add the repository's paginated search method](backend/01-add-repository-search-method.md)
- [02 — Add validation rules and the response payload](backend/02-add-validation-and-payload.md)
- [03 — Add the handler and register the route](backend/03-add-handler-and-route.md)
- [04 — Update the admin API docs](backend/04-update-admin-api-docs.md)
- [05 — Add tests](backend/05-add-tests.md)

## CI Checks

- `source`: `make tests` (runs `composer lint && composer tests` in docker; integration needs
  MySQL and Mailpit).
- Complexity: `darthjee/tingle_php_complexity:0.9.0` against `source/tests`.

## Notes

- First paginated list endpoint in the API; the general "pagination" pending decision in
  `docs/agents/api/pending.md` stays open for other endpoints (see the issue's "Alternative
  solutions considered").
- The admin-users endpoints described in `docs/agents/api/endpoints/admin-users.md`
  (including `POST /admin/users/search.json`, cited in the issue as the precedent for this
  endpoint's `POST`-with-body shape) are **not yet implemented in `source/`** — no
  `AdminUser*`/`*Search*` handler or route exists today. Treat that doc as the project's
  stated convention to follow, not as working code to copy from; there is no existing handler
  of this exact "paginated search" shape to model line-for-line. `IntegrationsHandler` (list +
  create) and `SmtpConnectionTestHandler`/`IntegrationEnableHandler` (single-action `POST`,
  no body) are the closest real examples, used as the basis for step 03.
- `IntegerRules::range()` requires both a `min` and a `max`; `page` has no natural upper
  bound. Either pass a generous constant max, or add a min-only variant to `IntegerRules` if
  that reads better — implementer's call, not a new public contract either way.
