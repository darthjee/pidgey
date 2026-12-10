# Nodejs Plan: Integrations S3: token-scoped send resolution

Main plan: [plan.md](plan.md)

## Shared contracts

- Relies on `backend` having changed `source/openapi/v1.json`: the `409` description now says `(no SMTP connection is available for this API token)` and the example message is `No SMTP connection is available for this API token`. No schema change.
- No change to `PidgeyClient`, `PidgeyError`, the retry policy or `MESSAGE_FIELDS`. `409` is still never retried, and requests stay byte-identical.

## Implementation Steps

### Step 1 — Regenerate the OpenAPI types

After the backend change to `source/openapi/v1.json` is on the branch, run `yarn generate:types` in `clients/nodejs` (inside the `clients` compose service). Commit the regenerated `types/v1.ts`. The diff should be JSDoc text only, in the `409` description and example. `dist/` is not tracked; `yarn build:types` only has to succeed.

### Step 2 — Verify specs and fixtures

The library and integration specs (`specs/lib/*`, `specs/integration/Send_spec.js`, `specs/support/Fixtures.js`) assert only the code `NO_SMTP_CONNECTION`, not the old text. Confirm that with a search for `organization has no active`, and change only what still asserts it (expected: nothing). Run lint, typecheck, test and coverage. The integration seed (`clients/scripts/integration_seed.mjs`) already links tokens to the `default` integration through the admin API, so the client integration run needs no change.

## Files to Change

- `clients/nodejs/types/v1.ts` — regenerated (JSDoc text only).

## CI Checks

- `clients/nodejs`: `docker compose run --rm clients sh -c "cd clients/nodejs && yarn lint && yarn typecheck && yarn test"`, plus `clients/scripts/checks.sh` (CI job `clients_checks`, which also requires an unchanged working tree after generation). `clients_integration` (`make clients-integration`) covers the real-server path.

## Notes

- `pidgey-cli` has no change: no CLI file, spec or doc carries the old text. No release of either package is needed for S3.
