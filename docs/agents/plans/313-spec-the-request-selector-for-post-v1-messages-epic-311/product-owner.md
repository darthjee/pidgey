# Product Owner Plan: Spec the request selector for POST /v1/messages (epic #311)

Main plan: [plan.md](plan.md)

## Overview
The issue's `## Decisions` section is the single source of truth. Every change below is a rewrite of the spec as decided, in English, in the same style as the existing pages (`**Pending decision**` markers are replaced by the decision; rejected alternatives are kept only in the "Alternatives" style the spec already uses). The code and as-built docs stay untouched: S5 folds the decisions in.

## Context
The decisions, in short (full text in the issue):

- Carrier: optional body field `integration` holding the slug.
- Unknown, unlinked or other-organization slug: identical `422 UNKNOWN_INTEGRATION` (`No integration with this slug is available to this API token`); a linked but unusable integration stays `409 NO_SMTP_CONNECTION`.
- Edge cases: absent or `null` means no selector; `""`, a non-string, over 64 characters or characters outside `a-z0-9-` answer `400 VALIDATION_FAILED` (messages in the issue); no trimming or lowercasing; errors listed last in `details`.
- Idempotency: `integration` is appended to the fingerprint only when the request carries it; the key scope stays per organization.
- OpenAPI: optional `integration` property with pattern `^[a-z0-9-]{1,64}$`, `UNKNOWN_INTEGRATION` added to the codes and to the `422` response. `pidgey-client` takes it as a message field (added to `MESSAGE_FIELDS`); `pidgey-cli` gets `--integration`, with no environment variable; minor releases of both.
- A server or client without selector support silently ignores it: documented, no echo in the `200` body, no rejection of unknown fields.
- The Python client is out of scope (#315).

## Steps

- [01 — Request selector in the sending spec](product-owner/01-sending-spec.md)
- [02 — Close the pending decisions in the spec hub](product-owner/02-spec-hub.md)
- [03 — Update the rollout spec](product-owner/03-rollout-spec.md)
- [04 — Update the docs index and check consistency](product-owner/04-index-and-consistency.md)

## CI Checks
No CI job applies: only Markdown files under `docs/agents/` change. Check links and anchors by hand (step 04).

## Notes
- Do not edit the as-built docs (`api/`, `email/`, `clients/`, `frontend/`), `source/` or `clients/`.
- The status code of the `400` messages for length and characters is wording chosen in the issue; the admin API spec still leaves its own slug messages pending, so keep both consistent and mention it where relevant.
- The issue file is deleted by the later flow, not by this plan.
