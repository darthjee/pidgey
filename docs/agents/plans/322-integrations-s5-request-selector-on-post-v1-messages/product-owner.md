# Product-owner Plan: Integrations S5: request selector on POST /v1/messages

Main plan: [plan.md](plan.md)

## Shared contracts

Document exactly the contract in [plan.md › Shared contracts](plan.md#shared-contracts): the `integration` field and its validation messages, `422 UNKNOWN_INTEGRATION`, `409` unchanged, the fingerprint rule, the client field and flag, and no environment variable.

## Implementation Steps

### Step 1 — Fold the selector into the as-built docs

- `docs/agents/api/endpoints/sending.md`: the optional `integration` field, its value table, `422 UNKNOWN_INTEGRATION` in the order of checks (after the `Idempotency-Key` claim, stores nothing), the no-oracle rule, and the silently ignored selector.
- `docs/agents/api/conventions/errors.md`: `UNKNOWN_INTEGRATION` (`422`, never retried, never echoes the slug).
- `docs/agents/api/endpoints/openapi.md`: the new property and the `422` response.
- `docs/agents/email/send-flow.md`: resolution narrowed by the selector, and the failure-path lookup that separates `422` from `409`.
- `docs/agents/api/endpoints/sending.md` or the idempotency doc it links to: the fingerprint includes `integration` only when present.
- `docs/agents/clients/nodejs.md`: the `integration` message field, `UNKNOWN_INTEGRATION` in `NEVER_RETRIED`, and the minimum server version stated by feature (#322).
- `docs/agents/clients/cli.md`: the `--integration <slug>` flag, no environment variable, the `""` pass-through, and exit `1`.
- `docs/agents/clients.md`: under Compatibility, the selector needs a server and a client that support it (a new request field needs a client release).

### Step 2 — Update the spec

- `docs/agents/specs/integrations/sending.md`: mark the request selector as built. Change the format message in the edge-case table to `integration must contain only lowercase letters, digits and hyphens` and drop the "keep consistent" caveat, which is now satisfied. In "OpenAPI and clients", change "a minor version of both packages" to a patch-level change released later, with the changelogs stating the server floor by feature (#322).
- `docs/agents/specs/integrations/rollout.md`: in S5, change "minor" to "patch", and say that the version bump is left to the release PR.
- `docs/agents/specs/integrations.md`: note that S5 is built (the line saying S5 and S6 are not described in the as-built docs becomes S6 only).

## Files to Change

- `docs/agents/api/endpoints/sending.md`, `docs/agents/api/conventions/errors.md`, `docs/agents/api/endpoints/openapi.md`, `docs/agents/email/send-flow.md`, `docs/agents/clients.md`, `docs/agents/clients/nodejs.md`, `docs/agents/clients/cli.md`.
- `docs/agents/specs/integrations.md`, `docs/agents/specs/integrations/sending.md`, `docs/agents/specs/integrations/rollout.md`.

## Notes

- Do not delete the spec: S6 is still to come.
- The public guides under `docs/guides/` are the architect's (see plan.md).
