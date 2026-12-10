# Infra Plan: Integrations S5: request selector on POST /v1/messages

Main plan: [plan.md](plan.md)

## Shared contracts

- **Relies on** the seeded API token being linked to its organization's `default` integration (slug `default`). The client integration specs use `default` and `no-such-integration`.
- **Relies on** the backend's OpenAPI change being additive.

## Implementation Steps

### Step 1 — Verify the client checks and the additive-only check

- Check that `clients/scripts/integration_seed.mjs` links the seeded token to the `default` integration, which S2 does by default. If it doesn't, link it explicitly through the admin API. No other seed change is needed: the specs never need a second integration.
- Run `make openapi-diff` on the branch and confirm the backend's OpenAPI change passes as non-breaking. If `scripts/check_openapi_breaking.sh` flags the new `422` response component or the pattern as breaking, fix the check's configuration, not the contract, and record why.
- Run `make clients-checks` and `make clients-integration` after the nodejs and cli changes land, and fix any script-level breakage, for example the pack check missing regenerated `dist/` files.

## Files to Change

- `clients/scripts/integration_seed.mjs`: only if the token is not already linked to `default`.
- `scripts/check_openapi_breaking.sh`: only if the additive change is wrongly flagged.

## CI Checks

- `make openapi-diff`, `make clients-checks`, `make clients-integration` (CI: `clients/scripts/checks.sh` and the OpenAPI breaking-change step in the backend checks job).

## Notes

- This is expected to be verification only. If nothing needs to change, say so in the PR.
