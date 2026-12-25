# Classify checks, open and poll the PR

**Classification** (`checks.sh`, shared with step 03). Input: one `<name><TAB><kind><TAB><status><TAB><conclusion>` line per check. Drop names starting with `Codacy`. A check is `pending` (not completed; status state `PENDING`/`EXPECTED`), `pass` (`SUCCESS`, `NEUTRAL`, `SKIPPED`) or `fail` (anything else). The result is red if any fails, green if a check **run** named `main` passed and none is pending, otherwise pending. Keep it free of `gh` calls so it can be fed sample lines.

**Stop helper.** Prints the reason and the PR URL to stderr and exits with the given code.

**Open** (new runs only): `gh pr create --base main --head <branch> --title "Release <summary>" --body <targets and versions>`, keeping the printed URL. A failure exits `1`.

**Poll** by URL, every 30 s for up to 30 min:
`gh pr view <url> --json state,mergeable,mergeStateStatus,statusCheckRollup,headRefOid`. In this order:
1. `MERGED`: go to the `main` wait. `CLOSED`: exit `5`.
2. `CONFLICTING` or `DIRTY`: exit `4`, saying the branch needs rebasing.
3. A red check: exit `3`, naming the failing checks.
4. Checks green, `mergeable` `MERGEABLE`, state `CLEAN` or `UNSTABLE`: green. Record `headRefOid`.
5. Checks green (so `main` is present) and a state other than `UNKNOWN`, `CLEAN`, `UNSTABLE`: exit `5` with the state. `mergeable` `UNKNOWN` keeps polling instead.
6. Otherwise sleep. A failed query also sleeps and retries, and is never read as green.

On timeout exit `5`, printing the last state and what was pending.

Relies on: [Release flow](docs/agents/specs/release-script.md#release-flow), [Failure handling](docs/agents/specs/release-script.md#failure-handling)

## Files to Change
- `scripts/release/checks.sh` — new: classification and stop helper
- `scripts/release/pr.sh` — new: open and poll
