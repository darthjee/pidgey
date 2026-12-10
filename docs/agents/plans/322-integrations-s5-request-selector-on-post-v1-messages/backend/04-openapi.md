# OpenAPI document

In `source/openapi/v1.json`, all changes additive:

- `SendMessageRequest.properties.integration`: `{ "type": "string", "pattern": "^[a-z0-9-]{1,64}$", "description": "Slug of one of the token's linked integrations to send through. Optional; without it, the lowest-id candidate sends. Requires a server with selector support: older servers ignore it.", "examples": ["billing"] }`. It is not added to `required`.
- The `422` response of `POST /v1/messages` must now document both `IDEMPOTENCY_KEY_REUSED` and `UNKNOWN_INTEGRATION`. Add a response component (e.g. `SendMessageUnprocessable`) whose description lists both codes, with an `examples` entry for each body, and point the operation's `422` at it. Remove the old `IdempotencyKeyReused` component only if `V1DocumentTest` and `make openapi-diff` stay green; otherwise keep it.
- If the document has an error-code list or an enum, add `UNKNOWN_INTEGRATION` to it.
- Leave the `409` response unchanged.

Run `make openapi-diff` and confirm the change is reported as non-breaking. Extend `V1DocumentTest` so that `SendMessageRequest` has an optional `integration` with that pattern, and the `422` response mentions both codes.

## Files to Change

- `source/openapi/v1.json`: the `integration` property and the `422` response covering `UNKNOWN_INTEGRATION`.
- `source/tests/unit/OpenApi/V1DocumentTest.php`: the new assertions.
