# Infra Plan: Add a --python-client target to scripts/release.sh

Main plan: [plan.md](plan.md)

## Shared contracts

The user-visible behaviour the docs describe. Strings are exact.

### Flag and usage

`--python-client [X.Y.Z]`, combinable with the other targets. The default version is the next
patch of `clients/python/pyproject.toml` on `origin/main`, or the one in the branch name of a
resumed release.

Synopsis line of `--help`:

```
  scripts/release.sh [--project [X.Y.Z]] [--cli [X.Y.Z]] [--nodejs-client [X.Y.Z]] [--python-client [X.Y.Z]] [--yes] [--dry-run]
```

New target entry, after `--nodejs-client`:

```
  --python-client [X.Y.Z]  release the pidgey-client PyPI package
                           (default: its next patch version)
```

### Order, branch, PR, commit and tag

| Item | Value |
| --- | --- |
| Release order | `project`, `nodejs-client`, `python-client`, `cli` |
| Branch, alone | `release/python-client-0.1.1` |
| Branch, combined | `release/nodejs-client-0.5.0-python-client-0.1.1-cli-0.5.0` |
| PR title | `Release <summary>`, e.g. `Release python-client-0.1.1` |
| PR body line, confirmation list | `- python-client 0.1.1` |
| Commit message | `Release python-client 0.1.1`, e.g. `Release nodejs-client 0.5.0, python-client 0.1.1, cli 0.5.0` |
| Tag and GitHub release title | `pidgey-client-python-vX.Y.Z` |
| Finish command (resume listing) | `scripts/release.sh ... --python-client X.Y.Z ...`, flags in release order |

- The tag is confirmed like every other tag (it publishes to PyPI); `--yes` skips it.
- No new required command and no publish wait. In a combined run the Python tag is pushed before
  the npm wait that precedes the CLI tag, so a timeout of that wait does not withhold it.
- PR and `main` check rules are unchanged.

### Error messages

| Condition | Message | Exit |
| --- | --- | --- |
| Arguments given, but no target flag | `At least one of --project, --cli, --nodejs-client, --python-client is required. See --help.` | 2 |
| Flag given twice | `--python-client given more than once. See --help.` | 2 |
| Bad version | `Invalid version for --python-client: <value>` | 2 |
| Resolved version already tagged on `origin`, not a resume (also `--dry-run`) | `The tag pidgey-client-python-vX.Y.Z is already on origin: nothing was pushed. Choose a higher --python-client version, or rerun the CircleCI workflow of the tag if its publish failed.` | 1 |

The refusal happens before any branch is created; `HEAD` is left detached at `origin/main`.

### Current version, not yet tagged

The bump changes nothing. Alone, the run stops with
`There is nothing to release: origin/main already has these versions.` (tag by hand). Combined
with a target that does change something, it is tagged on the merge commit.

## Steps

Apply in order. The flag is only exposed by the last step, so no intermediate commit offers a
half-supported target.

1. [Versions, summary, bump and tag plumbing](infra/01-plumbing.md)
2. [Resume of open and merged release PRs](infra/02-resume.md)
3. [Refuse an already tagged version](infra/03-refuse-tagged-version.md)
4. [Expose the flag and usage](infra/04-flag-and-usage.md)

## CI Checks

No CI job or make target covers `scripts/release*`. Verify locally:

- `shellcheck -x scripts/release.sh` (clean before this change), and
  `shellcheck scripts/release/*.sh` for any new finding.
- `scripts/release.sh --help`, `scripts/release.sh --yes`,
  `scripts/release.sh --python-client --python-client`,
  `scripts/release.sh --python-client 1.2` and `--python-client ""`.
- Summaries, in a throwaway shell sourcing `scripts/release/summary.sh`: `build_summary` and
  `parse_release_head` for each of the four targets alone, all four together, and old heads
  (`release/project-1.4.0-cli-2.1.0`, `release/nodejs-client-0.5.0-cli-0.5.0`). Wrong order
  (`release/cli-0.5.0-python-client-0.1.1`) must not parse.
- `remote_has_higher_version` with a sample `REMOTE_TAGS`: a `pidgey-client-python-v9.0.0` ref
  must not affect `nodejs-client`, nor the reverse.
- `--dry-run` (needs the change committed, a clean tree, `gh` and network):
  `--python-client --dry-run`, then combined with `--nodejs-client --cli`, and
  `--python-client 0.1.0 --dry-run`, also combined with `--cli` (both must refuse). After each,
  `git checkout issue-431` and `git branch -D <release branch>`.

## Notes

- `pidgey-client-python-v0.1.0` is already on `origin`, so `--python-client 0.1.0` is refused
  today. The "current version, untagged" path cannot be exercised by a dry run now. Whether
  0.1.0 reached PyPI (#425) is a matter of rerunning its CircleCI workflow.
- A real merged-PR or open-PR resume with `python-client` cannot be tested without a release.
  Check it by calling `resume_merged_pr` and `resume_open_pr` with `merged_prs`, `open_prs`,
  `release_missing` and `REMOTE_TAGS`/`read_remote_tags` stubbed and `DRY_RUN=true`.
- Docs are not infra's: `docs/agents/deployment/operations.md` (`architect`) and
  `docs/agents/clients/python.md` (`product-owner`), same PR. Besides what the issue lists,
  `operations.md` says "The script does not cover the Python client" at the end of the npm
  release section. The intro of the "Release" section mentions "client packages" linking only to
  the npm section, and should be checked too. "Release script not exercised yet" in
  `known-gaps.md` stays as is.
- Not changed, to leave existing targets alone: the preflight message
  `npm is required to release both clients and was not found.` ("both" still means the two npm
  packages).
- Not covered, as for the other targets: a stale local tag on another commit, or a version lower
  than the highest tag on `origin`, is not refused before the merge.
