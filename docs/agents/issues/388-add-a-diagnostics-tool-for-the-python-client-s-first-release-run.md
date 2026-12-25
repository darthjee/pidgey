## Description

Part of releasing the Python client 0.1.0 (#355). The release scripts
(`python_release_build.sh`, `python_release_publish.sh`, built and unit-tested against fakes in
#353/#354) have never run against the real TestPyPI/PyPI indexes or CircleCI contexts. The first
tag push is the chain's first live run. If something goes wrong there, a report is wanted, not
another automated attempt to fix it.

State on 2026-12-25: #355 is closed (release PR merged), but no `pidgey-client-python-v*` tag
exists on `origin` and both indexes serve only `0.0.0`. The tool should be merged before the
`v0.1.0` tag is pushed. It is also meant for every later release.

- Owner: `infra` (`clients/scripts/` is its scope); the docs follow their own owners.
- Depends on: none.
- Spec: none; this issue decides the shape.

## Problem

A release attempt leaves its state spread over the git remote, the CircleCI jobs and two package
indexes, with up to two files on each. Checking it by hand is slow and easy to get wrong, most of
all the digest comparison, on the first run of a chain that has never run.

## Expected Behavior

A new, read-only script, `clients/scripts/python_release_status.sh <tag>`, run from a checkout,
that reports the state of a release attempt for that tag:

1. **Tag:** whether `<tag>` exists on `origin` and on which commit (`git ls-remote`, peeling
   annotated tags).
2. **CI:** the state and URL of `python_release_build`, `python_publish_testpypi` and
   `python_publish_pypi`, read from the commit statuses of the tag commit
   (`ci/circleci: <job>`), the latest status per job. A job with no status is shown as
   "not reported" (not started, blocked by an earlier job, or no pipeline).
3. **Indexes:** for TestPyPI and PyPI, for the wheel and the sdist, whether the file is served,
   and whether its digest matches the local build's: `matches`, `differs`, `missing` or
   `not checked`. A served file that is neither of the two is listed as `unexpected`.

## Solution

### Unauthenticated reads

- CI statuses come from the public GitHub REST API with `curl`
  (`GET /repos/darthjee/pidgey/commits/<sha>/statuses?per_page=100`), **not** `gh`, which needs a
  logged-in account. This replaces the "via `gh`" of the first draft, which contradicted "no
  authenticated call".
- The script reads no token and unsets `TESTPYPI_API_TOKEN`, `PYPI_API_TOKEN`, `GH_TOKEN` and
  `GITHUB_TOKEN` at the start. `curl` runs with `-q`. No shell tracing.
- `git ls-remote origin` uses whatever access the remote is configured with; it only reads.

### Local build for the digest comparison

- The build reuses `build_dist` from `python_release_lib.sh`, into a temporary directory.
- It runs only when `HEAD` is the tag commit and `git status --porcelain -- clients/python` is
  empty. Otherwise digests are `not checked` and the report says to check out the tag. The script
  never checks out, fetches or creates a worktree.
- `twine` is not needed. Without Poetry, or if the build fails, digests are `not checked` and the
  rest of the report is still printed.
- A `differs` result prints the local Poetry version and a note that a toolchain other than the CI
  image's (`darthjee/circleci_django:0.2.0`, Poetry 2.5.1) can change the bytes.

### Shared comparison

The partial-upload comparison (`COMPARE_SERVED` in `python_release_publish.sh`, see
`docs/agents/specs/python-client/packaging.md#partial-upload-rule`) moves to
`python_release_lib.sh` and returns a state per file. The publish script gates on those states
with unchanged behaviour and messages; the status script only prints them. The existing release
script tests must pass unchanged.

### Exit codes

- `0`: clean — tag present, the three jobs succeeded, and both indexes serve both files with
  matching digests.
- `1`: the report is complete and the state is not clean (unfinished, failed, missing,
  differing or unexpected).
- `2`: usage error (including a malformed tag), or something could not be determined (network
  error, unexpected answer, rate limit, a served file whose digest was `not checked`). Takes
  precedence over `1`.

A failed read marks only its own section `unknown`; the other sections are still reported.

## Scope

- **In:** the script, the move of the comparison into the lib, its tests, and the docs
  (`docs/agents/clients/python.md` release scripts, and
  `docs/agents/deployment/operations.md#release-the-python-client`).
- **Out:** any retry, re-upload, fix or other side-effecting action; reading CircleCI job logs;
  checking the yank state of `0.0.0` or installing the package (those stay the maintainer checks
  of #355); the npm packages.

## Alternatives considered

- `gh` for CI statuses: needs authentication.
- The CircleCI v2 API: answers unauthenticated for this public project, but needs pipeline,
  workflow and job calls with pagination, where one GitHub call gives the three states.
- A temporary worktree at the tag for the build: changes the repository's git metadata.
- A copy of the comparison in the new script: two versions of the partial-upload rule would drift.

## Edge cases

- Tag not pushed: say so, skip the CI section, still list what each index serves.
- Annotated tag: use the peeled commit.
- Re-run jobs: the newest status per job wins.
- Index `404`: both files `missing`. Any other status or unparsable JSON: that index is `unknown`.
- Index lag right after an upload shows as `missing`; running the script again is enough.

## Testing strategy

A new `clients/scripts/test/python_release_status_test.sh`, run by `python_checks.sh`, following
`python_release_scripts_test.sh`: real builds, faked `curl` (indexes and GitHub), no network, no
`twine`. Unlike the existing tests it also fakes `git` (`ls-remote`, `log`, `status`,
`rev-parse`), since the `clients_python` compose service has no git. Cases: clean release, tag
absent, `HEAD` not on the tag, dirty tree, partial upload, digest mismatch, unexpected file,
failed and unreported jobs, unexpected answers, no token in any call, and no call other than
reads.

## Compatibility and performance

No product code changes and the publish behaviour stays the same. One run makes about four HTTP
requests plus one local build, well within GitHub's unauthenticated limit of 60 per hour.

## Benefits

One command shows where a release attempt stands, without acting on it and without a token, for
`0.1.0` and every later Python client release.
