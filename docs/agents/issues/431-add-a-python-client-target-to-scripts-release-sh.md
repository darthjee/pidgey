## Problem

`scripts/release.sh` accepts `--project`, `--cli` and `--nodejs-client` only. CI already publishes the Python client from the tag `pidgey-client-python-vX.Y.Z`, but the release PR, merge and tag are done by hand.

This is also the first optional follow-up of #424.

## Depends on

The `python-client` target of `scripts/bump-version.sh` (the previous issue).

## What to do

Add `--python-client [X.Y.Z]`, which can be combined with the other targets. It covers:

- arguments and usage (`scripts/release/args.sh`)
- the release branch name and its parsing, so a run can be resumed (`scripts/release/summary.sh`, resume scripts)
- the tag `pidgey-client-python-vX.Y.Z` (`scripts/release/tags.sh`) and its GitHub release
- any other per-target logic in `scripts/release/*.sh` (bump, preflight, required checks)

The default version is the next patch. `0.1.0` may still be unpublished (#425), so releasing the current version explicitly (`--python-client 0.1.0`) must be checked too.

## Acceptance criteria

- [ ] `--python-client` works alone and combined with the other targets, including `--dry-run` and resume
- [ ] The existing targets behave as before, and release branches without the new target still parse
- [ ] `docs/agents/deployment/operations.md` describes the script as the primary path for the Python client, keeping the manual steps as fallback


## Scope

In scope: `scripts/release.sh`, `scripts/release/*.sh` and the docs that describe them. The bump itself reuses `scripts/bump-version.sh python-client` (#430).

Out of scope: the CircleCI publish jobs and `clients/scripts/python_*`, waiting for the version on TestPyPI or PyPI, publishing `0.1.0` (#425), and changes to how the existing targets behave.

## Implementation notes

- Target name `python-client`, flag `--python-client [X.Y.Z]`, tag `pidgey-client-python-vX.Y.Z`, default version the next patch.
- Release order: `project`, `nodejs-client`, `python-client`, `cli`. The branch summary follows it, e.g. `release/python-client-0.1.1` or `release/nodejs-client-0.5.0-python-client-0.1.1-cli-0.5.0`.
- Every per-target list or `case` must include it: usage, argument parsing and errors, target ordering, summary building and parsing, open and merged PR resume (matching, pending targets, superseding, finish command), version resolution, bump, commit message, PR body and tags.
- No new required command and no publish wait: the Python client depends on no other package of a run. The check rules for the PR and for `main` are unchanged.
- The GitHub release is created as for the other tags.

## Edge cases

- `--python-client X.Y.Z` for the current version, not yet tagged: alone, the bump changes nothing and the run stops with "nothing to release", as for any target; the manual tag steps cover it. Combined with a target that does produce a change, it is tagged on the merge commit.
- `--python-client X.Y.Z` for a version whose tag is already on `origin` (today `0.1.0`), in a run that is not a resume: the run must stop before anything is pushed, including when combined with other targets. Otherwise the release PR would be merged and the tag conflict would then block every tag of the run. A failed publish of a tagged version is handled by rerunning the CircleCI workflow, not by this script.
- A branch name without the new target parses as before; `pidgey-client-v*` and `pidgey-client-python-v*` tags must never be taken for each other.

## Testing

The release script has no automated tests. Verify with `shellcheck` on the changed scripts, `--help` and the argument errors, building and parsing of summaries with and without the new target, and `--dry-run` of the new target alone and combined (it creates a local branch, which is removed afterwards). No real release is part of this issue.

## Documentation

- `docs/agents/deployment/operations.md`: the flag table, usage, release order, tag table and argument error message; "Release the Python client" names the script as the primary path, with the manual steps as fallback; remove the statements that the script does not handle the Python client.
- `docs/agents/clients/python.md`: the same statement under versioning.

## Autonomous decisions

- **Scope boundaries:** only the release script and its docs (stated by the issue).
- **Alternative solutions:** extend the existing per-target scripts, not a separate Python release script (stated by the issue; targets share one branch and PR).
- **Release order:** `project`, `nodejs-client`, `python-client`, `cli`, so the npm wait before the CLI tag never delays or withholds the Python tag (existing convention: independent targets are tagged before the wait).
- **Publish wait:** none for the Python client (assumption: nothing in a run depends on it being on PyPI).
- **Current version, untagged:** keep the existing "nothing to release" behaviour when alone, with no tag-only path (assumption: smallest scope, and the manual steps cover it).
- **Current version, already tagged:** refuse a new release before pushing anything, for `python-client` only (assumption: avoids a merged PR with no tags while leaving the existing targets as they are).
- **Backward compatibility:** the new summary segment is optional, so existing branch names and commands behave as before (stated by the issue).
- **Testing strategy:** `shellcheck`, argument checks, summary parsing and `--dry-run` (existing convention: the script has no automated tests).
- **Performance & security considerations:** no new credential or command; the confirmation before each tag, which publishes to PyPI, applies to the new tag too, and fork PRs stay ignored (existing convention).
- **Already-tagged check and default version:** the refusal applies to the resolved `python-client` version, whether it was given explicitly or defaulted to the next patch (assumption: the same late tag conflict would occur either way).
- **Already-tagged check on `--dry-run`:** a dry run of a new release refuses the same way (assumption: a preview should not succeed where the real run would stop).
- **Ownership:** `infra` changes the release scripts, `architect` updates `docs/agents/deployment/operations.md` and `product-owner` updates `docs/agents/clients/python.md`, all in the same PR (existing convention in `AGENTS.md`; no new top-level folder).

## Follow-ups

- The other targets can also merge a release PR and only then stop on an already tagged version; consider the same early refusal for them.
