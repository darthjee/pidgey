**Spec hub:** [docs/agents/specs/release-script.md](docs/agents/specs/release-script.md)

## Context

The release commit is merged and green; tagging it triggers the deploy and publish pipelines. This slice also closes the resume gap for failures after the merge.

This issue implements part of the spec for #378. The spec hub is the path in this issue's `**Spec hub:**` pointer. The hub is the technical source of truth: where it and this issue disagree on technical detail, the hub wins.

**Implements:** [Tagging](docs/agents/specs/release-script.md#tagging), [Failure handling](docs/agents/specs/release-script.md#failure-handling), [Release flow](docs/agents/specs/release-script.md#release-flow)

## What to do

- Tag the merge commit per target (`X.Y.Z`, `pidgey-client-vX.Y.Z`, `pidgey-cli-vX.Y.Z`), confirming each tag unless `--yes`.
- For a combined client release, push the library tag, wait for `npm view pidgey-client@X.Y.Z version`, then push the CLI tag (exit `6` on timeout).
- Skip a tag already on the expected commit; stop on one on another commit.
- Resume a merged release PR whose tags are not all on `origin`, taking targets and versions from the branch name.
- Record the resume and tagging refinements below in the hub (`Resume detection`, `Tagging`), so the fold (#381) carries them.

- Carry the `**Implements:**` links above to the hub sections this issue implements.

## Scope

- In: tagging the merge commit, the npm publish wait, resume of a merged release PR with missing tags, and removing the "tagging is not implemented yet" stop (and the matching header comment in `scripts/release.sh`). A run that pushes (or skips) every tag exits `0`, lists the tags and says to watch CircleCI.
- Out: the runbook (#381), the Python client, `scripts/bump-version.sh`, CI changes, and waiting for the deploy pipeline or `publish_cli` after their tags.

## Resume of a merged release PR

- Candidates: merged PRs from this repository (never a fork) into `main` whose head parses with `parse_release_head`.
- A target of such a PR is **pending** when its tag is not on `origin` and `origin` has no tag of that target with an equal or higher version. An older, abandoned release therefore never blocks, and an old commit is never tagged (and deployed) after a newer release. When two merged PRs have the same target pending, only the higher version counts.
- Detection of pending merged PRs runs before the open-PR detection.
- The request must match the pending PR, by the same rule as for an open one (same targets; an omitted version matches any). This prevents, for example, a `--cli` run from pushing a pending project tag and deploying to production. With several pending PRs, the matching one is resumed. With no match, stop (exit `1`) and name each pending PR, its missing tags and the flags that finish it.
- Escape from a merge commit that will never be green: when the request names, for every pending target of a PR, an explicit higher version, that PR is ignored and a new release starts.
- `--dry-run` reports the pending PR and exits `0` without tagging, as it does for an open one.
- A resumed run goes through the wait for `main` (step 7) like any other. Already present tags are skipped.

## Tagging details

- Tags are lightweight, like every existing tag.
- Fetch from `origin` after the merge, so the merge commit exists locally (the preflight fetch predates it).
- Read remote tags with `git ls-remote --tags origin`, comparing the peeled commit for annotated tags.
- Check all the run's tags for a conflict (on `origin` or locally, on another commit: exit `1`) before pushing any.
- A local tag on the expected commit that is not on `origin` is just pushed.
- Push one tag at a time by its full ref (`git push origin refs/tags/<tag>`), never `--tags`.
- Order: `project`, then `nodejs-client`, then (after the wait) `cli`, so the publish wait never delays the deploy.
- A declined or unreadable confirmation exits `1` and pushes no further tag. The `cli` confirmation is asked after the wait.
- A failed tag push exits `1` with the tag name; re-running resumes.

## npm wait

- Only for a combined client release, and only while the `cli` tag is still to be pushed; it also applies when the library tag was skipped because it already existed.
- The version counts as published only when the output of `npm view pidgey-client@X.Y.Z version` equals `X.Y.Z`: a missing version fails with `E404` on current npm and prints nothing with exit `0` on some older ones.
- Pass `--prefer-online --registry https://registry.npmjs.org/`, so a cache or a user-configured registry cannot mislead the wait.
- When both client targets are requested, require `npm` in the preflight, before anything is changed.

## Testing

- `shellcheck` on the new and changed scripts.
- Manual, uncommitted exercise of tagging and resume in a throwaway clone with a local bare `origin` and stubbed `gh` and `npm`. No test suite is added, as the hub says.

## Acceptance criteria

- Tags match the documented formats and point at the merge commit.
- The CLI tag is never pushed before the library version resolves on npm.
- Re-running after a failure past the merge finishes the tags and bumps no new version.
- A run whose request does not match a pending merged PR pushes nothing.
- A release superseded by a higher tag of the same target is never tagged.
- `shellcheck` passes on the new and changed scripts.
- Responsible agent: `infra`. The runbook update is not part of this issue (#381).

## Dependencies

Blocked by the issue that opens, polls and merges the release PR.
