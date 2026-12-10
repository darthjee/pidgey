# Nodejs Plan: Integrations S5: request selector on POST /v1/messages

Main plan: [plan.md](plan.md)

## Shared contracts

- **Relies on** the backend's `source/openapi/v1.json` having the optional `integration` property on `SendMessageRequest` (pattern `^[a-z0-9-]{1,64}$`) and the `422 UNKNOWN_INTEGRATION` response.
- **Produces** `send({ to, subject, text, html, integration })`: `integration` is a message field, sent as given and never validated locally. Omitted (`undefined`), the request body is byte-identical to today's. `UNKNOWN_INTEGRATION` surfaces as a `PidgeyError` with `status` `422` and is never retried. The cli agent consumes this.
- No version bump. A `## Unreleased` changelog entry.

## Implementation Steps

### Step 1 — Message field, types and retry policy

- Add `'integration'` to `MESSAGE_FIELDS` in `lib/request.js`, after `'html'`. The existing filter keeps omitted fields out of the body.
- Run `yarn generate:types` to regenerate `types/v1.ts` from the backend's updated document, then `yarn build:types`. Commit the result.
- Make sure the public message type exposes `integration?: string`, either from the generated `SendMessageRequest` or from the hand-written JSDoc or typedef if the message type is declared by hand.
- Add `'UNKNOWN_INTEGRATION'` to `NEVER_RETRIED` in `lib/retry.js`. A `422` is not retried today either, but naming it makes the intent explicit, as for `IDEMPOTENCY_KEY_REUSED`.
- Specs:
  - `request_spec.js`: `integration` is included when given, and the body has no `integration` key when it is omitted, so the serialized body equals today's;
  - `PidgeyClientSend_spec.js`: a `422 UNKNOWN_INTEGRATION` reply rejects with that code and status;
  - `RetryPolicy_spec.js` and `RetryPolicyAbort_spec.js`: add `['UNKNOWN_INTEGRATION', 422, false]`;
  - `specs/support/Fixtures.js`: add `['UNKNOWN_INTEGRATION', 422]` if the fixtures list API codes;
  - `specs/contract/OpenApi_spec.js` and `specs/types/consumer.ts`: a message with `integration` matches the schema and type-checks.

### Step 2 — Integration spec, changelog, README

- `specs/integration/Send_spec.js`: a send with `integration: 'default'` succeeds against the seeded server, and `integration: 'no-such-integration'` rejects with `UNKNOWN_INTEGRATION` (`422`).
- `CHANGELOG.md`, under `## Unreleased` → `### Added`: the `integration` message field, which requires a Pidgey server with integration-selector support (#322). Older servers ignore it and send through the token's default candidate.
- `README.md`: document the field in the `send` reference and add `UNKNOWN_INTEGRATION` to the error list, if the README lists either.

## Files to Change

- `clients/nodejs/lib/request.js`: `MESSAGE_FIELDS`.
- `clients/nodejs/lib/retry.js`: `NEVER_RETRIED`.
- `clients/nodejs/types/v1.ts`, `clients/nodejs/dist/`: regenerated.
- `clients/nodejs/specs/lib/request_spec.js`, `PidgeyClientSend_spec.js`, `RetryPolicy_spec.js`, `RetryPolicyAbort_spec.js`, `specs/support/Fixtures.js`, `specs/contract/OpenApi_spec.js`, `specs/types/consumer.ts`.
- `clients/nodejs/specs/integration/Send_spec.js`.
- `clients/nodejs/CHANGELOG.md`, `clients/nodejs/README.md`.

## CI Checks

- `clients/`: `make clients-checks` (CI: `clients/scripts/checks.sh`) and `make clients-integration`.

## Notes

- Do not edit `source/openapi/v1.json`. If the generated types look wrong, report it to the backend agent.
- Do not add a constructor default or an environment variable for `integration`.
