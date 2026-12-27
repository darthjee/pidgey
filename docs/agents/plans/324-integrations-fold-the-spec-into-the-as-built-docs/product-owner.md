# Plan: Integrations: fold the spec into the as-built docs

Issue: [324-integrations-fold-the-spec-into-the-as-built-docs.md](../../issues/324-integrations-fold-the-spec-into-the-as-built-docs.md)

## Overview
Documentation only: move the last spec-only content into the as-built docs, then delete the integrations spec and its index row.

## Context
Slices S1 to S6 of epic #311 are merged and documented as built. The spec is a standalone spec
(no `Origin` field), so it needs no provenance footers. The issue's "Gaps to close" table and
"Decisions" section are the authority on what is carried over.

## Implementation Steps

### Step 1 — Close the gaps in the as-built docs
All paths are under `docs/agents/`.

- `organizations/data-model/integrations.md`: remove the sentence "The rest of the feature is
  specified in specs/integrations.md".
- `api/endpoints/auth/recovery.md`, `## Pending decisions`: keep the system-email **Pending
  decision**, drop the spec link and make it self-contained: each integration can have its own
  active connection, so "the system organization's active connection" names none; recovery email
  is not sent on behalf of an API token, so token resolution does not apply; it is related to
  the setup flow. Check the rest of the file (`## Recovery email`) for wording that reads as if
  one active connection per organization exists, and point it to the pending decision.
- `organizations/bootstrap.md`, `## Pending decisions`: replace "whose active SMTP connection
  sends system emails" with wording that says which connection sends them is pending, linking to
  `../api/endpoints/auth/recovery.md#pending-decisions`.
- `api/endpoints/sending.md`, `## Edge cases`: an integration disabled, or its connection
  deactivated or deleted, during a send: the send uses the connection read at resolution and
  completes; the next request sees the new state.
- `api/endpoints/sending.md`, `### Connection resolution`: next to "No fallback and no default
  integration", one short reason: a fallback would send from a sender the token was not granted,
  and with immutable links and no default, granting access can never redirect a client's
  selector-less traffic.
- `api/endpoints/pidgey-admin/api-tokens.md`, `## Immutable links`: one short reason: adding a
  link could silently redirect the token's selector-less traffic.

### Step 2 — Check the fold-in map, then delete the spec
Do this after step 1, while the spec still exists.

- Walk every row of the fold-in map in `specs/integrations.md` and each part's content, and
  confirm the behaviour is in the listed destination. `rollout.md` folds nowhere. If something
  else is missing, add it to the destination, unless the issue lists it as not carried over.
- Delete `specs/integrations.md` and `specs/integrations/`.
- Remove the `integrations` row from the Specs table in `specs.md`.

## Files to Change
- `docs/agents/organizations/data-model/integrations.md` — drop the spec pointer.
- `docs/agents/api/endpoints/auth/recovery.md` — self-contained pending decision.
- `docs/agents/organizations/bootstrap.md` — system-email wording.
- `docs/agents/api/endpoints/sending.md` — mid-send edge case and reason for no fallback.
- `docs/agents/api/endpoints/pidgey-admin/api-tokens.md` — reason for immutable links.
- `docs/agents/specs.md` — remove the row.
- `docs/agents/specs/integrations.md`, `docs/agents/specs/integrations/` — delete.

## Notes
- Verify before committing: `grep -rn "specs/integrations" .` finds nothing outside
  `docs/agents/issues/` and `docs/agents/plans/`; every relative link and anchor in the edited
  docs resolves; `git diff --name-only origin/main` lists only files under `docs/agents/`.
- #311 is not closed by this change; it is closed by hand after the merge.
