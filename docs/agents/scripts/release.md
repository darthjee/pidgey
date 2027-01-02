# `release.sh`

Releases the project and/or its client packages in one run: version bump, release PR, merge,
wait for CI in `main`, tags and GitHub releases. This file is the reference of the script; the
runbook (release by hand, verification, publishing and recovery) is in
[deployment/operations.md](../deployment/operations.md#release).

Run it from a clone of the repository, on a maintainer's machine or anywhere with the same
credentials; it needs no AI session.

## Usage

```bash
scripts/release.sh [--project [X.Y.Z]] [--cli [X.Y.Z]] [--nodejs-client [X.Y.Z]] [--python-client [X.Y.Z]] [--yes] [--dry-run]
scripts/release.sh --help
```

Running it with no argument, or with `--help` among any arguments, prints the usage and exits
`0`. It never defaults to a project release.

### Targets

At least one is required, and they can be combined.

| Flag | Releases | Version when omitted |
| --- | --- | --- |
| `--project [X.Y.Z]` | The project. | README's "Next Release". |
| `--nodejs-client [X.Y.Z]` | The `pidgey-client` npm package. | Its next patch. |
| `--python-client [X.Y.Z]` | The `pidgey-client` PyPI package. | Its next patch. |
| `--cli [X.Y.Z]` | The `pidgey-cli` npm package. | Its next patch. |

Combined targets share one branch and PR, and are always processed in the order `project`,
`nodejs-client`, `python-client`, `cli`. Omitted versions are read from `origin/main`, or from
the branch name of a [resumed](#resume-a-release) release.

### Options

| Flag | Does |
| --- | --- |
| `--yes` | Skips every confirmation, **including those of the tags**, which deploy to production (`--project`) or publish a package to npm or PyPI (the client flags). |
| `--dry-run` | Stops after the local commit: no push, PR, merge, tag or GitHub release. |
| `--help` | Prints the usage and exits `0`, whatever else is given. |

Without `--yes`, only `y` or `yes` confirms, once before the merge and once before each tag.
`--yes` with `--dry-run` is accepted and changes nothing.

### Examples

```bash
scripts/release.sh --project                       # the project, at README's "Next Release"
scripts/release.sh --project 1.4.0 --cli 2.1.0     # two targets, one PR
scripts/release.sh --nodejs-client --cli --dry-run # stop after the local commit
scripts/release.sh --python-client 0.2.0 --yes     # no confirmation prompts
```

### Requirements

- `git` with push access to `origin`, and `gh` installed and authenticated;
- `npm`, when `--nodejs-client` and `--cli` are released together;
- a clean working tree. Untracked files count as dirty.

The script **changes the checkout**: preparing a release, it detaches at `origin/main` and then
checks out the release branch, and it does not return to the previous one. A run can therefore
end on the release branch (also after `--dry-run`) or detached at `origin/main`.

`--dry-run` runs the preflight, the resume detection, the bump, the branch creation and the
commit, so the result can be inspected. It still fetches `origin` and queries GitHub. When there
is a release to resume, it reports it and exits `0` without doing anything else.

### Argument errors

Argument errors exit `2`:

| Condition | Message |
| --- | --- |
| Unknown argument | `Unknown flag: <flag>. See --help.` |
| Target flag given twice | `<flag> given more than once. See --help.` |
| Version not in `X.Y.Z` form | `Invalid version for <flag>: <value>` |
| Arguments given, but no target flag | `At least one of --project, --cli, --nodejs-client, --python-client is required. See --help.` |

A run that is not a [resume](#resume-a-release) also refuses, with exit `1`, a `python-client`
version (given or defaulted) whose tag is already on `origin`, also with `--dry-run` and when
other targets are combined with it:

```
The tag pidgey-client-python-vX.Y.Z is already on origin: nothing was pushed. Choose a higher --python-client version, or rerun the CircleCI workflow of the tag if its publish failed.
```

No branch is created and the checkout is left detached at `origin/main`. If the publish of that
tag failed, [rerun its workflow](../deployment/operations.md#rerun-a-failed-pypi-publish)
instead of releasing again.

## What a run does

1. **Preflight:** checks the clean tree and the required commands, then runs
   `git fetch --prune origin`.
2. **Resume detection:** looks for a [release to resume](#resume-a-release).
3. **Branch and bump:** creates `release/<summary>` from `origin/main`, for example
   `release/project-1.4.0` or `release/project-1.4.0-cli-2.1.0`, runs
   [`bump-version.sh`](bump-version.md) once per target, commits the changes and pushes the
   branch. A branch of that name that already exists (left by `--dry-run` or by a failed PR
   creation) is reused without rebasing: it is fast-forwarded to `origin`'s copy when behind,
   and the bumps run again. The run stops when the branch diverged from its `origin` copy, or
   has no commit ahead of `origin/main` (nothing to release).
4. **PR:** opens `Release <summary>` into `main`, listing each target and version.
5. **Wait for the PR:** polls it every 30 seconds, for up to 30 minutes. `main` has **no branch
   protection**, so a PR can look mergeable before CI starts; the script itself requires a
   successful CircleCI `main` check, every other check and commit status finished and passed
   (`SUCCESS`, `NEUTRAL` or `SKIPPED`), a `mergeable` PR and a `mergeStateStatus` of `CLEAN` or
   `UNSTABLE`. **Checks whose name starts with `Codacy` are ignored**, both waiting and failing.
6. **Merge:** asks for confirmation, then squash merges with `--match-head-commit` set to the
   head that was seen green, so a later push is never merged unchecked. The release branch is
   not deleted. A PR that someone else merged during the wait is taken as merged.
7. **Wait for `main`:** waits, for up to 30 minutes, for the same checks to be green on the
   PR's merge commit.
8. **Tag:** tags that merge commit once per target and pushes the tags one at a time:

   | Target | Tag |
   | --- | --- |
   | `project` | `X.Y.Z` |
   | `nodejs-client` | `pidgey-client-vX.Y.Z` |
   | `python-client` | `pidgey-client-python-vX.Y.Z` |
   | `cli` | `pidgey-cli-vX.Y.Z` |

   The tags are lightweight and unsigned. Before the first push, every tag of the run is checked:
   one that exists, on `origin` or locally, on another commit stops the run with nothing pushed.
   A tag already on `origin` at the merge commit is skipped, and a local one at that commit is
   just pushed. When `nodejs-client` and `cli` are released together, the CLI tag is pushed only
   once the library version is on npm, waiting for up to 30 minutes (see
   [Release a client package](../deployment/operations.md#release-a-client-package)).

   Once a tag is on `origin`, also one that was already there, the script creates its GitHub
   release, titled with the tag and with GitHub's generated notes
   (`gh release create <tag> --verify-tag --generate-notes --title <tag>`). A release that
   already exists is left as it is. Creating a release asks for no confirmation of its own.

The run ends by listing the tags. It does not follow the deploy or publish pipelines: watch them
in CircleCI and [verify the release](../deployment/operations.md#verify-the-release).

## Resume a release

After fixing what stopped a run, run the script again. It resumes instead of starting over. Only
a PR from this repository into `main`, with a `release/<summary>` head and `X.Y.Z` versions, is
resumed: **PRs from forks are never considered**, since the repository is public.

A PR matches the request when both name the same targets and every version given equals the
PR's (an omitted version matches any).

- **Merged release PR lacking a tag or a GitHub release** (checked first): the run goes to the
  wait for `main`, tags the PR's merge commit where needed and creates the missing releases.
  For each target only the merged PR with its highest version counts (the last merged one, on
  equal versions), and it is pending when `origin` has no higher version tag of that target and
  either lacks that version's tag or GitHub lacks its release. So an abandoned or older version
  is never tagged or released after a newer one. The request must name every target of the
  branch, even a complete one; a superseded target is neither tagged nor released.
  - When pending PRs exist and none matches, or more than one does, the run stops and lists
    each one with what it lacks and the command that finishes it. This also holds when only a
    release is missing, for example after one was deleted.
  - To give up a merge commit that will never be green, request an explicit **higher** version
    for every pending target of its PR. That PR is then ignored and a new release starts.
  - A release query that fails for another reason than "release not found" stops the run.
- **Open release PR:** when it matches, the run continues from the wait for the PR, without
  bumping or pushing again. Otherwise it stops and names the PR. More than one open release PR
  also stops the run: close all but one.

## Failures and exit codes

The script prints the reason (and the PR URL, when it has one) and exits without attempting a
recovery.

| Exit code | Cause |
| --- | --- |
| `0` | The release completed, the usage was printed, or a `--dry-run` stopped as planned. |
| `1` | Dirty working tree, missing command, failed `git` or `gh` step, failed bump, diverged branch, nothing to release, `python-client` tag already on `origin`, PR in the way (see [Resume a release](#resume-a-release)), declined or unreadable confirmation, tag on another commit, failed tag push, or failed GitHub release query or creation. |
| `2` | [Argument error](#argument-errors). |
| `3` | A check failed on the PR, or on the merge commit in `main`. The failing names are printed. |
| `4` | The PR has merge conflicts: the release branch needs rebasing. |
| `5` | The PR cannot be merged (for example `BLOCKED`, `BEHIND` or `DRAFT`), was closed unmerged, or the merge was refused; or waiting for the PR, its merge commit or `main` timed out. |
| `6` | A combined client release timed out waiting for the library on npm. |

A failed query of the PR or of the checks is retried until the timeout and is never read as
green.

## Layout

The entry point sources every part before running, including the
[`bump-version.sh` parts](bump-version.md#layout) (for the default versions and version
validation), since it checks out other commits while running. The bumps themselves run the
`bump-version.sh` of the checked-out release branch. The parts under `scripts/release/`:

| Part | Content |
| --- | --- |
| `args.sh` | Usage, argument parsing and validation. |
| `preflight.sh` | Clean tree, required commands, fetch. |
| `summary.sh` | Builds and parses the release branch name. |
| `resume_merged.sh` | Resume of a merged PR lacking a tag or GitHub release. |
| `resume.sh` | Resume of an open release PR. |
| `branch.sh` | Version resolution, release branch, bump, commit and push. |
| `pr.sh` | Opening and polling the release PR. |
| `checks.sh` | Classification of CI checks, and the stop helper. |
| `merge.sh` | Merge confirmation and squash merge. |
| `main_ci.sh` | Wait for CI on the merge commit in `main`. |
| `tags.sh` | Tag checks, confirmation and push. |
| `publish_wait.sh` | Wait for the library on npm before the CLI tag. |
| `github_release.sh` | GitHub release of each tag. |
