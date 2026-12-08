# Product Owner Plan: Write the integrations spec for epic #311

Main plan: [plan.md](plan.md)

## Overview

Write `docs/agents/specs/integrations.md` and its five parts so that every implementation slice of epic #311 (S1–S6) works from one written contract. Documentation only: no code, migration, test or fixture change.

## Context

- **Source of truth:** the **final** body of GitHub issue #311 (`gh issue view 311`), titled *Group SMTP connections into integrations linked to API tokens*. Its sections *Semantics*, *Backfilled tokens and new tokens*, *No-candidate failure contract*, *Integration entity and association*, *Admin API*, *Open decisions*, *Explicitly out of scope*, *In scope*, *Alternatives considered*, *Design decisions*, *Edge cases*, *Implementation notes*, *Backward compatibility and rollout*, *Performance and security*, *Epic decomposition* and *Testing* hold every decision. Where #311 and this plan disagree, #311 wins.
- **Spec conventions** (`AGENTS.md` → *Specs*): a large spec is an index file plus parts in a folder named after the topic; every spec is listed in `docs/agents/specs.md`. Model the shape and tone on `docs/agents/specs/python-client.md` and its parts (status line, parent epic, "where this spec and the as-built docs disagree on current behaviour, the as-built docs win").
- **Style** (decided in #312): write each part in the **as-built docs' style** — endpoint sections with request/response examples, item tables, error tables, edge cases and testable rules — modelled on `docs/agents/api/endpoints/pidgey-admin/smtp-connections.md`, `docs/agents/api/endpoints/pidgey-admin/api-tokens.md`, `docs/agents/api/endpoints/sending.md` and `docs/agents/organizations/data-model/smtp-connections.md`, so each slice mostly moves text into the as-built docs. Admin API examples will later become frontend fixtures, so make them realistic and self-consistent (ids, slugs, timestamps).
- **Placement** (decided in #312): the alternatives considered and the security/performance summary go in the **index**; each pinned edge case goes in the part it concerns; rollout gets its own part.
- **Pending decision:** the request selector is owned by #313. Mark it **Pending decision** (the project's convention for undecided items) in the index and in `sending.md`, and write down the constraints already pinned: it names an integration by `slug`; it narrows but never bypasses the enabled/active filters; a foreign slug answers exactly like a non-existent one; it is optional and additive on `/v1`.
- **Project conventions to respect:** foreign keys `ON DELETE RESTRICT` and every FK column indexed (`organizations/data-model/conventions.md`); one statement per migration file, forward-only migrations (`persistence/schema-migrations.md`); admin validation errors are `400 VALIDATION_FAILED`; `:id` routes answer a uniform `404 NOT_FOUND` for unknown/foreign ids (`api/endpoints/pidgey-admin.md`); `/v1` is additive-only (`api/endpoints/openapi.md`).

## Steps

- [01 — Spec index and specs table row](product-owner/01-spec-index.md)
- [02 — Data model part](product-owner/02-data-model.md)
- [03 — Admin API part](product-owner/03-admin-api.md)
- [04 — Sending part](product-owner/04-sending.md)
- [05 — Frontend part](product-owner/05-frontend.md)
- [06 — Rollout part](product-owner/06-rollout.md)
- [07 — Consistency pass against #311](product-owner/07-consistency-pass.md)

## CI Checks

No CI job validates `docs/agents/` Markdown; there is nothing to run locally beyond checking relative links resolve.

## Notes

- Do not edit any as-built doc in this issue (`email/`, `api/`, `organizations/`, `frontend/`, `clients/`): each slice S1–S6 folds its part into them when it ships. The only existing file that changes is `docs/agents/specs.md`.
- Do not copy the #311 issue body verbatim: restructure it into the parts, drop issue-only wording ("this epic", "the issue body"), and keep the spec self-contained for a reader who never saw #311.
- Use relative links between spec parts and to as-built docs; link GitHub issues by number (#311, #313).
