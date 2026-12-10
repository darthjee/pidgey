# Issue: Integrations S5: request selector on POST /v1/messages

## Description

Part of epic #311: **integrations** group SMTP connections (at most one active per integration), and API tokens are linked to them at creation, so the token decides which sender a client reaches. Contract: [specs/integrations.md](https://github.com/darthjee/pidgey/blob/main/docs/agents/specs/integrations.md); order and release constraints: [rollout.md](https://github.com/darthjee/pidgey/blob/main/docs/agents/specs/integrations/rollout.md).

This slice adds the **request selector**: an optional `integration` body field on `POST /v1/messages` that lets a client name which of its token's linked integrations sends the message. Decided in #313; spec: [sending.md › Request selector](https://github.com/darthjee/pidgey/blob/main/docs/agents/specs/integrations/sending.md#request-selector).

## Problem

Since S3, a token linked to several integrations always sends through the lowest-id candidate (the lowest-id enabled linked integration with an active connection). A client has no way to choose, for example, the `billing` sender over the `marketing` one with one token, short of creating one token per integration.

## Expected Behavior

### Scope

- Optional `integration` body field holding the slug, format-validated.
- Unknown, unlinked or foreign slug: one identical `422 UNKNOWN_INTEGRATION`, never echoing the slug. A linked non-candidate answers `409 NO_SMTP_CONNECTION`.
- The field enters the `Idempotency-Key` fingerprint only when present.
- OpenAPI document and regenerated Node types.
- `pidgey-client`: `integration` message field. `pidgey-cli`: `--integration <slug>`, no environment variable. Patch-level change for both (see Release).
- Client checks and the additive-only OpenAPI check.

See [sending.md](https://github.com/darthjee/pidgey/blob/main/docs/agents/specs/integrations/sending.md#request-selector). The Python client is out (#315).

### Out of scope

- The Python client (#315).
- The `200` body. It does not change, and the integration that was used is not echoed back.
- Rejecting unknown fields on `POST /v1/messages`.
- Any schema change. S5 has no migration, and S6's contract migrations stay in S6.
- A constructor default or environment default for the selector, in the library or the CLI.

### Edge cases of the value

| `integration` value | Answer |
| --- | --- |
| Absent or `null` | No selector, and not part of the fingerprint |
| `""` | `400 VALIDATION_FAILED`, `integration should not be empty` |
| Not a string | `400`, `integration must be a string` |
| Over 64 characters | `400`, `integration must be shorter than or equal to 64 characters` |
| Any character outside `a-z`, `0-9`, `-` (upper case, spaces and a trailing newline included) | `400`, `integration must contain only lowercase letters, digits and hyphens` |
| Well-formed, but not linked to the token (doesn't exist, isn't linked, or belongs to another organization) | `422 UNKNOWN_INTEGRATION` |
| Linked, but disabled or without an active connection | `409 NO_SMTP_CONNECTION` |

- **Format message:** the spec's wording `integration may contain only a-z, 0-9 and -` predates #320. #320 then fixed the admin API's slug message as `must contain only lowercase letters, digits and hyphens`. The spec asks for the two sets to stay consistent, so S5 reuses the existing `FieldRules::slug()` rule and its message, and updates the table in `sending.md`.
- **No trimming or lowercasing:** unlike the admin `slug` (`->trim()`), the send-side field is never trimmed, so it does not call `trim()`. `FieldRules::slug()` already anchors with `/D`, so a trailing newline is rejected.
- **Error order:** the field's errors come last in `details`, after `text or html is required`.

### Backward compatibility

- **Fingerprint:** `IdempotencyKeys::requestHash()` adds `'integration' => <slug>` after `html`, and only when the message carries a selector. A request without the field hashes exactly as today, so keys stored before S5 still replay. Tests pin this with a fixed hash.
- **Requests without the field:** they behave as in S3. The selector-free path of `findSendableForToken()` is unchanged.
- **Silently ignored selector:** an older server, an older `pidgey-client` or a misspelled field name drops the selector and sends through the lowest-id candidate. This is documented, not prevented. The client changelogs state the minimum server version, and the guides add a warning about it.
- **Rollback:** a server without the selector ignores the field. Retrying a selector request with the same `Idempotency-Key` then gets `422 IDEMPOTENCY_KEY_REUSED`, and nothing is sent twice. This is already documented in `rollout.md`.
- **OpenAPI:** additive only (a new optional property, a new error-code value, `422` gains an example), so it passes the additive-only check.

## Solution

### Alternatives

These were settled in #313 and are not reopened here: a `Pidgey-Integration` header, a `?integration=` query parameter, the name `integrationSlug`, `409 NO_SMTP_CONNECTION` or `400 VALIDATION_FAILED` for an unknown slug, and a `send(message, { integration })` option. See [sending.md](https://github.com/darthjee/pidgey/blob/main/docs/agents/specs/integrations/sending.md#request-selector).

### Performance & security

- **Successful send:** still one query. The slug goes into the existing `findSendableForToken()` filter (`AND i.slug = :slug`, built in S3).
- **Failure path:** when the query returns no row and a selector was given, one extra lookup tells `422` from `409`. That lookup checks whether the slug matches an integration **linked to this token**, and only the token's own links are queried. Without a selector, no extra lookup is made (`409` as in S3).
- **No oracle:** a slug that doesn't exist, one that isn't linked, and one from another organization all follow the same code path and the same query, and give the same body. Nothing lets a caller probe for slugs outside the token's links.
- **Nothing echoed:** neither the `422` body nor the `400` messages contain the submitted value, and the slug is not logged in error messages.
- **Nothing stored:** `422` and `409` release the `Idempotency-Key` claim.
- **Never retried:** the clients do not retry `UNKNOWN_INTEGRATION`. It is a `422`, which is already outside the retry policy, and a spec asserts it.

### Testing

- **Backend unit:** every row of the edge-case table, including the trailing newline, upper case, a 64-character value (accepted) and a 65-character value (rejected), and the error order in `details`. `requestHash()` is unchanged without the field, differs with it, and differs between two slugs.
- **Backend integration:**
  - the selector picks the named linked integration over the lowest-id one;
  - the same `422` body, byte for byte, for an unknown slug, an unlinked slug from the same organization and a slug from another organization;
  - `409` for a linked integration that is disabled or has no active connection;
  - nothing is stored and the key is released on `422` and `409`;
  - an idempotent replay with the same selector;
  - the same key with a different selector gives `IDEMPOTENCY_KEY_REUSED`;
  - a request without the field behaves as in S3.
- **OpenAPI:** the document validates, the additive-only check passes against `main`, and the regenerated Node types are committed (the check fails if they are stale).
- **`pidgey-client`:** `integration` is added to `MESSAGE_FIELDS` (`lib/request.js`) and is sent when given. Without it, the request body is byte-identical to today's. The library does not validate the value, and `UNKNOWN_INTEGRATION` is surfaced and not retried.
- **`pidgey-cli`:** `--integration <slug>` is passed through. Without the flag, the field is absent. `PIDGEY_INTEGRATION` is ignored. `--integration ""` is sent as `""` and not dropped, so the server answers `400`. This is the unset-variable case the spec calls out. `UNKNOWN_INTEGRATION` exits `1` (`EXIT.FAILURE`, the existing mapping in `cli/ExitCode.js`).
- **Client checks / integration** (`clients/scripts/`): one end-to-end send with `--integration` against the seeded server, and one with an unknown slug giving `UNKNOWN_INTEGRATION`.

### Release

- **Patch, not minor:** on `0.x`, a new message field or flag is not breaking, so it bumps only the patch ([clients.md › Versioning](https://github.com/darthjee/pidgey/blob/main/docs/agents/clients.md#versioning)). S5 rewords "a minor version of both packages" in `rollout.md` and `sending.md` to a patch release.
- **No version bump in S5:** both changelogs get an entry under `## Unreleased`, stating that the selector requires a Pidgey server with integration-selector support (#322). The release PR that follows does the version bump, adds the heading, writes the exact minimum server version once the backend release number is known, and raises the CLI's `pidgey-client` floor.

### Docs to update

Per [sending.md › Where the text changes](https://github.com/darthjee/pidgey/blob/main/docs/agents/specs/integrations/sending.md#where-the-text-changes) and the spec's fold-in map:

- as-built: `api/endpoints/sending.md` (the field and the `422`), `api/conventions/errors.md` (`UNKNOWN_INTEGRATION`), `api/endpoints/openapi.md`, `email/send-flow.md`, `clients/nodejs.md`, `clients/cli.md`;
- public guides under `docs/guides/` (API, Node.js and CLI), including the warning about the silently ignored selector;
- `source/openapi/v1.json` and the generated Node types;
- the spec: mark the request selector as built in `sending.md`, fix its format-message wording (see Edge cases above), and change "minor" to "patch" in `sending.md` and `rollout.md` (see Release).

### Order

After S3. Agents: backend, nodejs, cli, infra.

### Done when

- The behaviour above is built and tested.
- The affected docs under `docs/agents/` are updated in the same change set, naming the new rule instead of the retired one (see the spec's fold-in map).

## Benefits

- One token can send through any of its linked integrations, picked per message.
- A typo or an unlinked slug fails loudly (`422`) instead of sending from another sender.
- Fully additive on `/v1`: existing callers, stored idempotency keys and older clients keep working unchanged.
