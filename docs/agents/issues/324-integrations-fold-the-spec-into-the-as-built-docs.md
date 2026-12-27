# Issue: Integrations: fold the spec into the as-built docs

## Description

Part of epic #311: **integrations** group SMTP connections (at most one active per integration), and API tokens are linked to them at creation, so the token decides which sender a client reaches. Contract: [specs/integrations.md](https://github.com/darthjee/pidgey/blob/main/docs/agents/specs/integrations.md); order and release constraints: [rollout.md](https://github.com/darthjee/pidgey/blob/main/docs/agents/specs/integrations/rollout.md).

All slices (S1–S6) are merged. What is left is to move the last spec-only content into the as-built docs and remove the spec.

### Scope

In scope (documentation only):

- close the gaps listed below in the as-built docs;
- check every row of the spec's fold-in map is covered by the as-built docs;
- delete `docs/agents/specs/integrations.md`, `docs/agents/specs/integrations/` and its row in `docs/agents/specs.md`.

Out of scope:

- any code, test, schema, OpenAPI or client change;
- deciding which connection sends system emails;
- recording the spec's follow-up ideas (default selector per token or client, list of fallback integrations, selector on the test email) as pending decisions;
- spec links in closed or historical issues, which are not edited.

## Problem

An audit of the as-built docs found the behaviour of the spec already covered. These remain:

| Gap | Change |
| --- | --- |
| [organizations/data-model/integrations.md](https://github.com/darthjee/pidgey/blob/main/docs/agents/organizations/data-model/integrations.md) says "the rest of the feature is specified in" the spec | Remove that sentence |
| [api/endpoints/auth/recovery.md](https://github.com/darthjee/pidgey/blob/main/docs/agents/api/endpoints/auth/recovery.md#pending-decisions) links to the spec for the system-email question | Keep the pending decision there, drop the link and make the text stand on its own, including its relation to the setup flow |
| [organizations/bootstrap.md](https://github.com/darthjee/pidgey/blob/main/docs/agents/organizations/bootstrap.md#pending-decisions) still says the system organization's "active SMTP connection" sends system emails | Say which connection is pending, and point to the decision in `recovery.md` |
| Only the spec says what happens when an integration is disabled, or its connection deactivated or deleted, **during** a send | Add to the edge cases of [api/endpoints/sending.md](https://github.com/darthjee/pidgey/blob/main/docs/agents/api/endpoints/sending.md#edge-cases): the send uses the connection read at resolution and completes; the next request sees the new state |
| Only the spec says why token links are immutable and why there is no default integration or fallback | Add one short "why" line next to each rule (see below) |

## Expected Behavior

- The gaps above are closed and every fold-in map row is covered.
- The spec hub, its parts and its row in `docs/agents/specs.md` are deleted.
- The system-email question is still recorded as a pending decision in the as-built docs.
- No file outside `docs/agents/` changes.
- No link to the spec is left outside `docs/agents/issues/` and `docs/agents/plans/`.

## Solution

### Decisions

- **Rationale kept:** only what protects a rule from being undone by mistake:
  - links are immutable and there is no default integration, so granting access can never redirect a client's selector-less traffic ([api-tokens.md](https://github.com/darthjee/pidgey/blob/main/docs/agents/api/endpoints/pidgey-admin/api-tokens.md#immutable-links), [sending.md](https://github.com/darthjee/pidgey/blob/main/docs/agents/api/endpoints/sending.md#connection-resolution));
  - there is no fallback, because it would send from a sender the token was not granted.
- **Not carried over:** the decisions summary, the other rejected alternatives and the performance and security prose. The rules themselves are already as built, and the full text stays in git history.
- **`rollout.md`:** nothing is folded, as the fold-in map says. S6 is released history, and [deployment/operations.md](https://github.com/darthjee/pidgey/blob/main/docs/agents/deployment/operations.md) already records that older releases, 0.6.0 included, do not work on the contracted schema. The S4 to S3 rollback repair no longer applies.
- **Resolved pending decisions** (no finer-grained scopes, no selection of a non-active connection): already recorded, nothing to do.
- **Epic:** #311 is not closed by this change; close it by hand once this is merged.

### Verification

- A search for `specs/integrations` finds nothing outside `docs/agents/issues/` and `docs/agents/plans/`.
- Every relative link and anchor in the edited docs resolves.
- No file outside `docs/agents/` changes.

### Order

Last, after S1–S6 are merged. Agents: product-owner, architect.

## Benefits

The as-built docs become the only description of integrations, so no stale spec can disagree with them.
