# Issue: Enhance the Python client specs: release flow

## Description

Enhancement sub-issue of epic #271: decide **the release flow** for the Python client and record the decision in its specs.

- Parent epic: #271 ("Create and publish a Python client for Pidgey").
- Depends on: the *Write the Python client specs* sub-issue of #271.
- Docs only: edits the spec files under `docs/agents/specs/python-client/` and replaces only this sub-issue's **Pending decision** markers in the hub `docs/agents/specs/python-client.md`. No code, CI or agent change.
- Owner: `product-owner`, consulting `infra`.

## Problem

How the Python client is published is undecided. The Node clients publish to npm from CircleCI using trusted publishing (OIDC, #266), with release scripts that have their own tests and a `CHANGELOG.md` heading per version (`docs/agents/clients.md`, Releases; `docs/agents/deployment/pipeline.md`).

PyPI can't follow that model. Its Trusted Publishing does **not** support CircleCI (docs.pypi.org, read 2026-12-03): the only providers are GitHub Actions, GitLab CI/CD (gitlab.com only), Google Cloud and ActiveState. PEP 740 attestations can only be signed by GitHub Actions, GitLab CI/CD and Google Cloud identities. A trusted publisher can be added to an existing project. TestPyPI has its own publishers and tokens.

## Expected Behavior

- `packaging.md > Releases` states the publish mechanism (project-scoped API tokens from CircleCI), its trigger (the release tag), the job chain including the TestPyPI dry run on every release, and the release scripts and their tests, as decided below.
- It states the versioning rules (`0.x` semver, what is and is not breaking), the changelog rule, the rollback rule (yank, never delete), and the `docs/agents/deployment/` updates the implementation must make.
- It states the token and context setup, and the first-release (`0.1.0`) checklist, with the name-reservation placeholder as its first prerequisite.
- The `packaging.md` "Decided" list gains the release decisions. The **Pending decision** (#282) marker is replaced, and the hub `docs/agents/specs/python-client.md` no longer lists #282 in its pending table.
- Rejected alternatives are recorded with the reason, as `docs/agents/clients.md` does for the Node client: Trusted Publishing from CircleCI (not supported), GitHub Actions (a second CI system), manual uploads for every release, an approval job, and the alternative tag names.
- Docs only: no code, CI, script or agent change in this issue.

## Solution

### Publish mechanism

**Decision:** project-scoped **API tokens** used from **CircleCI**, one for TestPyPI and one for PyPI. Each token is kept in its own restricted CircleCI context (`pidgey-testpypi`, `pidgey-pypi`), and only the tag-only publish job of that index uses the context.

- This keeps one CI system and the same gate chain as npm: tag gate, build, expected-file check, byte check, publish.
- The tokens are **project-scoped** to `pidgey-client`, which is possible because the placeholder creates the project. The contexts are restricted to the maintainer and to tag pipelines. No token is committed or available to a pull request. Tokens are rotated by hand, and the runbook covers rotation and revocation.
- The PyPI token is never in the TestPyPI job, and the reverse.
- **Known gap:** no PEP 740 attestations, the same as the npm packages, which have no provenance. This gets recorded in `known-gaps.md` and closes when PyPI accepts CircleCI identities. A long-lived token is the price of keeping one CI system.

**Rejected:**
- PyPI Trusted Publishing from CircleCI: not supported.
- A GitHub Actions publish workflow (Trusted Publishing plus attestations): a second CI system that splits the release gate. It was rejected for the npm packages for the same reason (#223, #266).
- Manual `twine` uploads for every release: no automated gate, and artifacts built on a laptop. Kept as the emergency path.
- A human approval job: the npm chain has none, and the context restriction is the gate.

### Release tag

**Decision:** `pidgey-client-python-vX.Y.Z`, tag filter `/^pidgey-client-python-v\d+\.\d+\.\d+$/`.

- It doesn't match the npm filters (`^pidgey-client-v…`, `^pidgey-cli-v…`). The existing `RELEASE_TAG_PATTERN` in `release_lib.sh` expects `v` right after `client-`. It also doesn't match the deploy filter `^\d+\.\d+\.\d+$`.
- It follows the `<distribution name>-v<version>` convention, with the runtime added to tell it apart from the npm library of the same name.
- Versions are plain `X.Y.Z` only: no PEP 440 pre-, post- or dev-releases on `0.x`, the same as npm.

**Rejected:** `pidgey-client-py-vX.Y.Z` (abbreviated), `python-client-vX.Y.Z` (breaks the `<distribution>-v` convention), and a shared tag with the npm library (the two release independently).

### Trigger and job chain

**Decision:** tag-only jobs (`branches: ignore: /.*/`), in this order:

1. `python_release_build`, with no context. It requires the Python check jobs (#281) and `clients_integration`. It runs the tag/version gate (tag version = the `[project] version` in `pyproject.toml`) and the changelog gate, builds the sdist and wheel with `SOURCE_DATE_EPOCH` set to the commit time, then runs `twine check`, the expected-file lists and the build smoke check. It persists `dist/` to the workspace.
2. `python_publish_testpypi`, with context `pidgey-testpypi`. It rebuilds a reference from the checkout and requires byte-identical artifacts. If the version is already on TestPyPI, it ends as a no-op. Otherwise it uploads, waits until TestPyPI serves the version, then installs it from TestPyPI into a clean environment with `--no-deps` and imports `pidgey_client`.
3. `python_publish_pypi`, with context `pidgey-pypi`. It requires the TestPyPI job and runs the same byte check. If the version is already on PyPI, it ends as a no-op. Otherwise it uploads and waits until PyPI serves the version.

- TestPyPI runs **on every release**, as the spec's "dry run before PyPI" already decided. It is not a one-off rehearsal.
- Like npm, a rerun after a successful upload stops at the "already served" check.
- The byte check exists because the build job runs third-party code (the build backend) without a secret, while the publish jobs hold one. In the publish jobs, the rebuild runs with the token removed from its environment and with build tools installed from `poetry.lock`.

### Release scripts and their tests

**Decision:** new **Python-specific** scripts in `clients/scripts/`, following the npm scripts' conventions (`set -euo pipefail`, `fail()`, no shell tracing, logic in scripts so it also runs locally). The npm scripts are not extended, because `release_lib.sh` is npm-specific (`node -p`, `npm pack`, `pack_cli.sh`).

| Script | Role |
| --- | --- |
| `python_release_lib.sh` | Sourced, never run. Reads the tag, checks the `pyproject.toml` version, and builds reproducibly. |
| `python_release_build.sh <tag> <out_dir>` | The build job: tag, version and changelog gates, build, `twine check`, expected-file lists, smoke check. |
| `python_release_publish.sh [--dry-run] --index testpypi\|pypi <tag> <dist_dir>` | The publish jobs: rebuilds and compares bytes, checks "already served" through the JSON API (`/pypi/pidgey-client/<v>/json`), uploads with `twine` using `TWINE_USERNAME=__token__` and the token from the environment, then waits until the index serves the version. It fails if the wrong index's token is present. `--dry-run` needs no token and skips the upload and the wait. |
| `test/python_release_scripts_test.sh` | Tests of the gates, the "already served" no-op, the wrong-token refusal and the dry run, using stub `twine` and `curl`. Run by the Python checks entry script (#278). |

`twine` lives in a Poetry dependency group of its own (`release`), locked in `poetry.lock`. The publish jobs install that group only.

### Changelog

**Decision:** `clients/python/CHANGELOG.md`, in the same format as the Node packages: an empty `## Unreleased` heading, then `## X.Y.Z` or `## X.Y.Z - YYYY-MM-DD` entries. The build job fails without a heading for the tag version. The Python checks also require a heading for the current `pyproject.toml` version, so a version bump adds its heading in the same change. It is not shipped in the wheel. Whether it ships in the sdist follows the sdist expected-file list (#279).

### Versioning and breaking changes

**Decision:** the same rules as the Node packages. The first real release is `0.1.0`. On `0.x`, a breaking change bumps the minor and anything else bumps the patch. Moving to `1.0.0` is a later, explicit decision. The version is static in `[project] version`, independent of the npm library and of the backend.

**Breaking:** removing or renaming a public name, a keyword argument or a `PidgeyError` field; changing a default (timeouts, retries, ambiguous-retry); retrying more cases; changing an error code; changing a Django backend setting name or its documented behaviour (`fail_silently`, the message mapping); raising the Python floor; adding a core runtime dependency; raising an extra's floor; renaming or removing an extra.

**Not breaking:** adding an extra, moving the house or newest tested Python version, or adding an optional keyword argument with a default that keeps today's behaviour.

### Rollback

**Decision:** no deletion. A bad release is **yanked** on PyPI and fixed forward with a patch release. PyPI never allows a deleted filename to be reused, so deleting buys nothing. If a secret leaks inside an artifact, the release is deleted and the secret rotated.

### First release (`0.1.0`)

**Decision:** `0.1.0` is published **by CI**, not by hand. Unlike npm, nothing forces a manual first publish: the placeholder creates the project, so project-scoped tokens can be created before the first real release. The steps:

1. Prerequisite: the name-reservation placeholder (below) is done.
2. The maintainer creates a TestPyPI token and a PyPI token, each scoped to `pidgey-client`, stores them in the restricted `pidgey-testpypi` and `pidgey-pypi` contexts, and deletes any account-wide token.
3. The release PR (version `0.1.0`, changelog heading) is merged, and the tag `pidgey-client-python-v0.1.0` is pushed on the merge commit.
4. The chain runs build, then TestPyPI, then PyPI. The maintainer checks `pip install pidgey-client==0.1.0` and checks that `0.0.0` stays yanked.

The manual `twine upload` of artifacts from `python_release_build.sh` stays as the emergency runbook path.

### Name reservation status

**Pending maintainer step: not done as of 2026-12-03.** The maintainer will perform the placeholder upload described in `packaging.md > Name reservation`. Releases lists it as the first prerequisite of the first-release checklist. Its date is recorded once it is done, either in this issue's PR or later in the as-built docs (#286).

### Docs updated later (as-built, not by this spec)

The spec lists what the implementation, or #286, writes:
- `deployment/pipeline.md`: a "PyPI publish chain" section (jobs, tag filter, contexts, byte check).
- `deployment/operations.md`: release a Python client, the first-PyPI-publish checklist, manual emergency upload, yank a release, rotate or revoke a token.
- `deployment/variables.md`: the `pidgey-testpypi` and `pidgey-pypi` contexts and their token variables.
- `deployment/known-gaps.md`: no PEP 740 attestations, and the PyPI chain not exercised yet until `0.1.0`.
