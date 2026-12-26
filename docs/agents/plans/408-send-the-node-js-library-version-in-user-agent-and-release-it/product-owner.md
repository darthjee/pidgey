# product-owner Plan: Send the Node.js library version in User-Agent and release it

Main plan: [plan.md](plan.md)

## Shared contracts

- `pidgey-client` `0.3.0` sends `User-Agent: pidgey-client-node/<VERSION>`, or `<application> pidgey-client-node/<VERSION>`, on every attempt.
- `application`: optional string, one `name/version` product of HTTP token characters, at most 100 characters; anything else but `undefined` throws `CLIENT_CONFIGURATION`.

Spec: [Client version logging](docs/agents/specs/client-version-logging.md)
Spec revision: `sha256:75acf950b1e2b00f4179be2f808524a18b34fc971a7fec08629960601263cf0c`
The spec wins on technical detail; the issue on scope.

## Implementation Steps

### Step 1 — Update the as-built library doc

In `docs/agents/clients/nodejs.md`: add `application` to the Options table with its rule, add the `User-Agent` header to the **Request** bullet of `send`, and record why the option is generic (a CLI-specific flag was rejected). Refresh the version values it quotes (`Version` row and the `VERSION` literal) to `0.3.0`, without claiming it is on npm before the tag is pushed.

Relies on: [Node.js library](../../specs/client-version-logging.md#nodejs-library)

## Files to Change

- `docs/agents/clients/nodejs.md` — option, header, version

## Notes

- Do not fold or remove the spec; that is the fold issue's work.
