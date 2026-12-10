# Frontend Plan: Integrations S4b: integration screens

Main plan: [plan.md](plan.md)

## Shared contracts

The route → page key table, the redirect targets, the `IntegrationsClient` and `SmtpConnectionsClient` method contracts, and the wording rule in [plan.md](plan.md#shared-contracts). The frontend produces all of them. The screen behaviour is in `docs/agents/specs/integrations/frontend.md`; the decisions it left open are in the issue file's **Solution** section.

## Steps

- [01 — Clients and fixtures](frontend/01-clients-and-fixtures.md)
- [02 — Routes and navigation](frontend/02-routes-and-navigation.md)
- [03 — Integrations list and create](frontend/03-integrations-list-and-create.md)
- [04 — Integration detail](frontend/04-integration-detail.md)
- [05 — Connections inside the integration](frontend/05-connections-section.md)
- [06 — Connection form: nested create and edit](frontend/06-connection-form.md)

## CI Checks

- `frontend`: `yarn lint` and `yarn test` (CI job: `frontend_checks`)

## Notes

- `main` already lacks `GET` and `POST /smtp-connections.json` (#320), so no step may keep calling them.
- Follow the existing page / controller / helper split (see `resources/apiTokens/` and `resources/smtpConnections/`): controllers take injectable `client` and `confirm`, and helpers are object modules.
- Do not edit `docs/agents/`: the product-owner owns it.
- Manual check before marking the PR ready, against the dev stack: create an integration, add two connections, activate one then the other, disable and enable the integration, try to delete it while a token is linked (`409`), then revoke the token and delete it.
