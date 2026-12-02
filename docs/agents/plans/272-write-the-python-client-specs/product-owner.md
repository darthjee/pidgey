# Plan: Write the Python client specs

Issue: [272-write-the-python-client-specs.md](../../issues/272-write-the-python-client-specs.md)

## Overview

Write the specs of the Python client (epic #271) as a hub plus six detail files, mirroring the former Node client specs (`git show 1da0826^:docs/agents/specs/node-client.md` and its `node-client/*.md` files, deleted by #229) and the as-built `docs/agents/clients.md`. Decided items are stated; everything else is a pending-decision marker owned by exactly one enhancement sub-issue. No code, CI, Makefile, agent or as-built doc change.

## Context

- Epic #271 decides: a Python library for `POST /v1/messages` only (v1 fields `to` — single —, `subject`, `text`, `html`; `From:` set by the server), an optional Django email backend shipped as an extra, publication on PyPI with a TestPyPI dry run.
- Non-goals confirmed by the user: no Python CLI (`pidgey-cli` covers it), no async API in the first version (#275 must not block it later), admin API out, future message fields out, no backend changes, no changes in consumer projects (Majora wiring happens in Majora's repository).
- Pending owners: #273 name/location, #274 Python versions, #275 dependencies, #276 parity with the Node client, #277 Django adapter, #278 docker image, #279 tests, #280 lint, #281 CI, #282 release flow, #283 performance/security, #284 specialist agent. #285 creates the implementation sub-issues; #286 folds the specs into the as-built docs.
- As-built sources the spec must agree with (they win on conflicts): `docs/agents/api/endpoints/sending.md`, `docs/agents/api/endpoints/openapi.md`, `docs/agents/api/conventions/errors.md`, `docs/agents/email/failures.md`, `docs/agents/email/message-scope.md`, `docs/agents/clients.md`, `docs/agents/clients/nodejs.md`.

## Steps

- [01 — Write the hub](product-owner/01-write-the-hub.md)
- [02 — Write the library and errors files](product-owner/02-write-library-and-errors.md)
- [03 — Write the Django, packaging, development and testing files](product-owner/03-write-remaining-detail-files.md)
- [04 — Index the hub and verify](product-owner/04-index-and-verify.md)

## CI Checks

No CI job covers `docs/agents/` and there is no link checker; `make tests` is unaffected. Verification is the manual checklist in step 04.

## Notes

- Marker format, exactly: `**Pending decision** (#<issue>): <one-line question>`. A question touching several topics has one owning marker; other files link to it.
- Examples use placeholder tokens (`pdg_example…`) and `example.com` hosts only.
- Any conflict between #271 and the as-built docs, other than the known `from`/`cc`/`bcc`/multiple-`to` one, is raised on the PR, not resolved silently.
- `docs/agents/clients.md` is not edited: its "Other languages" non-goal stays until #286.
