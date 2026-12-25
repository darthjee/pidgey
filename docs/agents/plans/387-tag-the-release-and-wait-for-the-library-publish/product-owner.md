# product-owner Plan: Tag the release and wait for the library publish

Main plan: [plan.md](plan.md)

## Shared contracts

The behaviour `infra` implements and `product-owner` records in the hub is the one in the issue's `Resume of a merged release PR`, `Tagging details` and `npm wait` sections. If `infra` has to change any of it while implementing, the hub update follows the script.

Spec: [Release Script (spec)](docs/agents/specs/release-script.md)
Spec revision: `sha256:aa9ecd742aae4adc75a99773b0ad5535465c02d0b761b81f5c5a9e70c1f3ab67`
The spec wins on technical detail; the issue on scope.

## Implementation Steps

### Step 1 — Record the refinements in the hub
Run after `infra`. In `docs/agents/specs/release-script.md`, add to `Release flow` (Resume detection): the pending and superseded rule, detection before the open-PR one, the request match and its stop, the higher-version escape and `--dry-run`. Add to `Tagging`: lightweight tags, fetch and conflict check before any push, one push per full ref, declined confirmation, and the npm wait details (exact-version output, `--prefer-online --registry`, `npm` preflight). Keep the headings, status, fold map and the existing exit codes.

Relies on: [Release flow](../../specs/release-script.md#release-flow), [Tagging](../../specs/release-script.md#tagging)

## Files to Change
- `docs/agents/specs/release-script.md` — the refinements above

## Notes
- This edit changes the spec revision stamped above, on purpose.
