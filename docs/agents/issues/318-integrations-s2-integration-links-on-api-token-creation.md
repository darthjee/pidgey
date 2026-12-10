# Issue: Integrations S2: integration links on API token creation

## Description

Part of epic #311: **integrations** group SMTP connections (at most one active per integration), and API tokens are linked to them at creation, so the token decides which sender a client reaches. Contract: [specs/integrations.md](https://github.com/darthjee/pidgey/blob/main/docs/agents/specs/integrations.md); order and release constraints: [rollout.md](https://github.com/darthjee/pidgey/blob/main/docs/agents/specs/integrations/rollout.md).

### Order

After S1 is **released** (the backfill re-run catches rows written during S1's deploy window). Agents: backend, frontend.

### Out of scope

- Integration create, rename, delete, enable and disable, and the nested SMTP connection routes: all S4. `GET /integrations.json` is the only integration route in S2, and the frontend gets no integration screens yet.
- Send resolution by token (S3); the `/v1` API, OpenAPI document and clients do not change.
- Any token `PATCH`: links are immutable.

See [admin-api.md](https://github.com/darthjee/pidgey/blob/main/docs/agents/specs/integrations/admin-api.md) and [frontend.md](https://github.com/darthjee/pidgey/blob/main/docs/agents/specs/integrations/frontend.md).

## Problem

After S1 every API token is silently linked to its organization's `default` integration, and the admin API and UI expose neither integrations nor token links. Before S3 makes sending token-scoped, tokens must carry explicitly chosen integrations, or tokens created later would reach the wrong sender or none.

## Expected Behavior

### Scope

- `integrationIds` on `POST /api-tokens.json`: required, non-empty, deduplicated; empty, unknown and foreign ids answer the same `400 VALIDATION_FAILED`; token and links inserted in one transaction.
- Read-only `integrations` (id, slug, name) on the token item; links are immutable.
- Read-only `GET /integrations.json`.
- Mandatory multi-select on token creation; linked integrations shown on the token list.
- New migration files re-running the idempotent backfill once (see [Backfill re-run](#backfill-re-run)).
- Removal of S1's get-or-create fallback (see [Removing the fallback](#removing-s1s-get-or-create-fallback)).

### Decisions

#### Validation messages for `integrationIds`

Checks run in two stages. The shape checks run together with the `name` and `scopes` rules in `ApiTokenRules`, and every failure is reported at once. The existence check runs only once the shape is valid, inside the creation transaction.

| Case | Message | Why |
| --- | --- | --- |
| Missing, `null`, or not a JSON array (list) | `integrationIds must be an array` | Mirrors `scopes must be an array`. It reveals nothing about ids. |
| An element that is not a JSON integer (string, float, boolean) | `each value in integrationIds must be an integer` | Mirrors the `each value in scopes …` style and the integer template. It reveals nothing about ids. |
| Empty array, or any id (after de-duplication) that is not an integration of the caller's organization: unknown, foreign, zero, negative, or deleted meanwhile | `integrationIds must be a non-empty list of the organization's integrations` | One shared message, so foreign ids cannot be probed. It reads correctly for both the empty and the unknown case. |

- Missing and wrong-type values do **not** use the shared message. They follow the templates because they reveal nothing about foreign ids.
- `integrationIds must be an array` is added to the message templates in `api/conventions/validation.md` (the existing `scopes` message already uses it but is not listed there).

#### Multi-select preselection

- When the organization has **exactly one** integration, it is **preselected**.
- With two or more, **nothing** is preselected and the user must pick.
- Rationale: with one integration the choice is forced, so making the user tick it adds friction and nothing else. In S2 every organization has only `default`. Once S4 allows several, an explicit choice is required, so no token silently reaches the wrong sender.
- The preselected option can still be unticked. The "none selected" inline error still applies.

### Edge cases

- **Duplicates** (`[3, 3, 7]`) are removed before the existence check and before storing.
- **Ids that are not usable** (`0`, negatives, values beyond the column range) count as unknown and get the shared message, never a `500`. Huge JSON numbers decode as floats and get the integer message.
- **Integration deleted meanwhile:** not possible in S2, since there is no delete route. The `FOR SHARE` lock is still built now, because S4 relies on it. The frontend shows the shared `400` on the field.
- **Disabled integrations, or ones with no active connection:** accepted. The option is labelled as unable to send now (`enabled === false` or `activeSmtpConnectionId === null`).
- **Organization with no integration:** cannot happen after S2's re-run. The form still handles it: it says one is needed first and offers no submit.
- **Revoked tokens** keep their links and are listed with them.
- **Stale frontend bundle** (a tab opened before the deploy) posts without `integrationIds` and gets `400 integrationIds must be an array`, shown as a form error. This is acceptable: the admin API is frontend-only and not bound by the additive rule.

### Backward compatibility

- `integrationIds` becomes **required** on `POST /api-tokens.json`. This is allowed: the admin API is consumed only by the bundled frontend, which ships in the same release.
- The `/v1` API, OpenAPI document and clients are unchanged.
- Existing tokens already have their `default` link from S1's backfill, and the re-run covers the S1 deploy window. Their `integrations` field is never empty, unless a revoked token's integrations are deleted in S4.

## Solution

### Removing S1's get-or-create fallback

Per [rollout.md §S2](https://github.com/darthjee/pidgey/blob/main/docs/agents/specs/integrations/rollout.md):

- `ApiTokens::create` no longer looks up the `default` integration. It links exactly the requested `integrationIds`.
- `SmtpConnectionsHandler` create (the flat route, which lives until S4 replaces it with the nested route) uses `IntegrationRepository::findDefault`. A missing default is a `LogicException` (`500`), not a silent create, because after the re-run every organization has one and S2 offers no way to delete it.
- `IntegrationRepository::findOrCreateDefault` is deleted, together with its tests.
- Creating the default at registration (`Registration` → `createDefault`) **stays**.
- This is safe during S2's migrate-to-swap window: the live S1 code already creates the default at registration, so no organization appears without one.

### Backfill re-run

- New migrations `0020`–`0022` are copies of `0017`–`0019`, in the same order: default integrations, then connections' `integration_id`, then token links. Merged migrations are never edited.
- **Tightening in `0022` (token links):** it links only tokens that have **no link at all**, instead of every token not yet linked to `default`. This makes the re-run safe even if a token with hand-picked links existed when it runs, so it can never widen a token. It is equivalent in practice, since in S2 only `default` integrations exist.
- Tests: extend `IntegrationsBackfillTest` (or add a sibling test) to run `0020`–`0022`. It checks that rows inserted after the first run are picked up, that nothing is duplicated, and that a token already linked to a non-default integration is **not** linked to `default`.

### Testing strategy

- **Backend unit tests (`ApiTokenRules`):** each message in the table above; de-duplication; errors reported together with `name`/`scopes`.
- **Backend integration tests:**
  - `ApiTokens`/handler: links stored; unknown and foreign ids both give the shared message and create no token (transaction rollback); disabled and connection-less integrations accepted; `integrations` ordered by id in both list and create; `GET /integrations.json` scoped to the organization and ordered by id.
  - SMTP connection create after the fallback is removed.
  - Backfill re-run (see above).
- **Frontend (Jasmine):** no call with none selected; preselection with exactly one integration and none with several; `integrationIds` sent; field-level `400`; "cannot send now" marker; the immutability note; links on the token list; the reworded revoke confirmation.
- **Fixtures** copy the admin-api examples byte for byte.

### Performance & security

- **No oracle:** unknown and foreign ids share one message, and the existence query filters by `organization_id`. Foreign rows are never read or locked, so a caller cannot block another organization's rows.
- **One query** (`SELECT id … WHERE organization_id = ? AND id IN (…) FOR SHARE`) checks all ids. The request is rejected if the count differs from the number of de-duplicated ids. The id list is bounded by the request body size limit, so no extra cap is needed.
- The operator log stays `api-token-create` with the token id only; links are not logged.

### Done when

- The behaviour above is built and tested.
- The affected docs under `docs/agents/` are updated in the same change set, naming the new rule instead of the retired one (see the spec's fold-in map).
