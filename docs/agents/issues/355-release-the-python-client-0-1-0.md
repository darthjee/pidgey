# Issue: Release the Python client 0.1.0

## Description

Row 10 of the Python client breakdown (epic #271, decided in #285): the first release, `0.1.0`.

- Owner: `python` (release PR and changelog) and the maintainer (tokens, tag, checks).
- Depends on: #354 (release pipeline), #348 (name reservation), #352 (integration tests), #363 (Django backend client cache, so no release ships the interim per-send connection) and #388 (diagnostics tool, spawned by this issue's enhancement so it is ready before the actual release attempt). #352 and #363 moved here from #354, which only needs the release scripts.
- Spec: [packaging.md > First release (`0.1.0`)](docs/agents/specs/python-client/packaging.md#first-release-010).

## Problem

The release scripts and CircleCI jobs (#353/#354) are built and unit-tested against fakes, but
have never run against the real TestPyPI/PyPI indexes or CircleCI contexts: only the yanked
`0.0.0` placeholder exists on either index today, and no project-scoped token or context exists
yet. This issue is both the Python client's first real release and the first real run of the
whole publish chain, so an environment surprise is the main residual risk beyond the
already-handled gates (partial upload, wrong-index token, index lag).

## Expected Behavior

- Release PR with version `0.1.0` and its changelog heading, merged.
- Tag `pidgey-client-python-v0.1.0` pushed on the merge commit; CI publishes to TestPyPI, then PyPI.
- Maintainer checks: `pip install pidgey-client==0.1.0` works, `pip install "pidgey-client[django]==0.1.0"`
  works, `import pidgey_client` succeeds, and `0.0.0` stays yanked.
- Maintainer creates the project-scoped tokens and stores them in the two contexts.
- #388's diagnostics tool reports a clean state once the chain finishes.

## Solution

### Scope

In scope: merging the release PR, pushing the release tag, letting CI publish to TestPyPI then
PyPI, the maintainer's token/context setup, and the maintainer checks above.

Out of scope: changing the release scripts or CircleCI job definitions themselves (already
built by #353/#354); any automatic retry or fix for a failed release attempt — #388's tool only
reports; `scripts/release.sh` (#378), which explicitly excludes the Python client.

### Alternatives considered

None needed beyond what the spec already decided: a manual `twine upload` of the build job's
artifacts stays the emergency path if the CI chain itself turns out to be unusable
([packaging.md > First release](docs/agents/specs/python-client/packaging.md#first-release-010)).

### Edge cases

`python_release_build.sh` and `python_release_publish.sh` are unit-tested against fakes (#353)
but have never run against the real TestPyPI/PyPI indexes or CircleCI contexts — this is the
chain's first live run, so an environment surprise (a bundled `poetry-core` outside range, a
misconfigured context, a slow or stalled index) is the main residual risk. Already-known cases
(partial upload, wrong-index token, rerun after a partial upload, wait timeouts) are the publish
script's own gates
([packaging.md > Partial-upload rule](docs/agents/specs/python-client/packaging.md#partial-upload-rule))
and need nothing new here. #388 (a dependency of this issue) mitigates the residual risk with a
read-only report, deliberately without adding automatic recovery.

### Backward compatibility

None: this is the first real release. Only the yanked `0.0.0` placeholder exists today, and no
consumer depends on `pidgey-client` from PyPI yet.

### Testing strategy

No new product code in this issue itself — the release scripts and CircleCI jobs already exist
and are tested (#353/#354). Verification is the maintainer's manual checks (see Expected
Behavior above), plus #388's diagnostics report once the chain finishes.

### Security

Nothing beyond the spec's own posture: tokens are created and stored by the maintainer in their
restricted CircleCI contexts only, never by an agent. #388's diagnostics tool reads only public
PyPI/TestPyPI/CircleCI state — it holds no token and makes no authenticated call.

## Benefits

The Python client's first public PyPI release, unblocking Majora (and any other consumer) from
installing `pidgey-client`, and proving the whole chain (tokens, contexts, byte check,
partial-upload rule, install check) works end to end for every later Python client release.
