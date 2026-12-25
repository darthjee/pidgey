# Amend the hub

Add the Codacy exception and the decisions that refine the hub, in English, keeping its `##` structure (no `## Parts` heading).

- Release flow, step 5: check runs whose name starts with `Codacy` are neither waited for nor counted; `mergeStateStatus` `UNSTABLE` is accepted when every other check passed; passing conclusions are `SUCCESS`, `NEUTRAL`, `SKIPPED`.
- Release flow, step 6: merge with `--match-head-commit`.
- Release flow, step 7: same rule on the merge commit, over its check runs and commit statuses.
- Failure handling: a PR closed unmerged, a refused or failed merge, and a final non-green `mergeStateStatus` exit `5`.

Relies on: [Release flow](docs/agents/specs/release-script.md#release-flow), [Failure handling](docs/agents/specs/release-script.md#failure-handling)

## Files to Change
- `docs/agents/specs/release-script.md` — the amendments above
