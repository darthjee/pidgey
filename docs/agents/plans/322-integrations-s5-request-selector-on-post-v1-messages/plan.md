# Plan: Integrations S5: request selector on POST /v1/messages

Issue: [322-integrations-s5-request-selector-on-post-v1-messages.md](../../issues/322-integrations-s5-request-selector-on-post-v1-messages.md)

## Overview

`POST /v1/messages` gains an optional `integration` body field (an integration slug). It narrows the S3 resolution to one of the token's linked integrations. The backend validates the field, passes it to the existing `findSendableForToken()` slug filter, and adds it to the idempotency fingerprint only when it is present. When nothing matches, one failure-path lookup separates `422 UNKNOWN_INTEGRATION` from `409 NO_SMTP_CONNECTION`. The OpenAPI document gets the field and the new code, the Node types are regenerated from it, `pidgey-client` sends the field, and `pidgey-cli` exposes it as `--integration`. The docs and the spec are updated in the same change set.

## Agents involved

Work order: backend → nodejs → cli. The Node types are generated from the backend's OpenAPI document, and the CLI depends on the library through `file:../nodejs`. Infra and product-owner can work alongside them.

- [backend](backend.md)
- [nodejs](nodejs.md)
- [cli](cli.md)
- [infra](infra.md)
- [product-owner](product-owner.md)

The architect updates the public guides under `docs/guides/` (a root-level folder, outside every specialist's scope). See [Guides](#guides-architect) below.

## Shared contracts

**Request field** (`POST /v1/messages` body, `SendMessageRequest`):

| Property | Type | Required | Rule |
| --- | --- | --- | --- |
| `integration` | string | no | `^[a-z0-9-]{1,64}$`. Never trimmed or lowercased. An absent or `null` value means no selector. |

Example: `{ "to": "user@example.com", "subject": "Hello", "text": "Hi!", "integration": "billing" }`

**Validation messages** (`400 VALIDATION_FAILED`, listed in `details` after `text or html is required`):

- `integration should not be empty` (for `""`)
- `integration must be a string`
- `integration must be shorter than or equal to 64 characters`
- `integration must contain only lowercase letters, digits and hyphens` (the existing `FieldRules::slug()` message)

**New error:** status `422`, code `UNKNOWN_INTEGRATION`, message `No integration with this slug is available to this API token`. It is returned for a well-formed slug that is not linked to the token (one that doesn't exist, one in the same organization that isn't linked, or one from another organization), with the same body in every case and the slug never echoed. A linked integration that is disabled or has no active connection keeps `409 NO_SMTP_CONNECTION` (`No SMTP connection is available for this API token`).

**Retry:** clients never retry `UNKNOWN_INTEGRATION`.

**Fingerprint:** `requestHash()` encodes `{to, subject, text, html}` exactly as today when there is no selector. With a selector, it appends `integration` after `html`.

**Client surface:** `pidgey-client` takes `send({ to, subject, text, integration })`, with `integration` added to `MESSAGE_FIELDS` and never validated by the library. `pidgey-cli` takes `--integration <slug>`, with no `PIDGEY_INTEGRATION` variable. Neither package gets a version bump in S5: each gets an `Unreleased` changelog entry saying the selector requires a Pidgey server with integration-selector support (#322).

**Integration fixtures:** the seeded API token is linked to its organization's `default` integration (slug `default`). The client integration specs use `default` as a known slug and `no-such-integration` as an unknown one.

## Guides (architect)

- `docs/guides/pidgey-api/sending-a-message.md`: the `integration` field, its value rules, and a warning that older servers silently ignore it.
- `docs/guides/pidgey-api/errors.md`: `422 UNKNOWN_INTEGRATION` (not retried), and how it differs from `409 NO_SMTP_CONNECTION`.
- `docs/guides/pidgey-api/idempotency.md`: the selector is part of the fingerprint when present. Retrying with a different selector gives `IDEMPOTENCY_KEY_REUSED`.
- `docs/guides/pidgey-api/limits-and-compatibility.md`: the selector needs a server and a client that support it.
- `docs/guides/pidgey-nodejs/sending.md` and `errors.md`: the `integration` message field and `UNKNOWN_INTEGRATION`.
