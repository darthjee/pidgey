# Issue: Build the Python client release pipeline

## Description

Row 9 of the Python client breakdown (epic #271, decided in #285): the release pipeline.

- Owner: `infra` with `architect` (the `deployment/` docs).
- Depends on: #348 (name reservation) and #353 (release scripts). The jobs are tag-only, so merging them early cannot publish anything. #352 and #363 gate the first release, so they moved to #355.
- Specs: [packaging.md > Trigger and job chain](docs/agents/specs/python-client/packaging.md#trigger-and-job-chain), [Publish mechanism](docs/agents/specs/python-client/packaging.md#publish-mechanism), [Rollback](docs/agents/specs/python-client/packaging.md#rollback).

## Problem

The Python client has no way to reach TestPyPI or PyPI from CI. Its release scripts (#353) build and check the artifacts, but no tag-triggered chain runs them, holds the index tokens, or enforces the gate order the spec requires (build, TestPyPI, PyPI). The spec also still lists the release executor as a pending decision, though #285 decided it.

## Expected Behavior

- Jobs `python_release_build`, `python_publish_testpypi`, `python_publish_pypi`, tag-only, in that order.
- Contexts `pidgey-testpypi` and `pidgey-pypi`, project-scoped tokens only.
- One shared executor: the house image `darthjee/circleci_django:0.2.0`, pinned by its multi-arch index digest in `.circleci/config.yml`, run as the `circleci` user, with `twine` from the locked `release` group.
- Byte-identical rebuild check in the publish jobs.
- `deployment/pipeline.md`, `operations.md`, `variables.md`, `known-gaps.md` updated.
- The spec's pending executor paragraph and the hub's #282 follow-up row replaced by the #285 decision.

## Solution

### Scope

In scope:

- The three tag-only jobs, the `python_client_tags` filter anchor (`/^pidgey-client-python-v\d+\.\d+\.\d+$/`), and a `python-release` executor in `.circleci/config.yml`.
- Spec first: replace the **Pending decision** (#282 follow-up) paragraph in [packaging.md > Trigger and job chain](docs/agents/specs/python-client/packaging.md#trigger-and-job-chain) with the executor decision made in #285, and remove the #282 follow-up row from the hub's **Pending decisions** table (`docs/agents/specs/python-client.md`). #285 promised this hub update, but it never landed.
- The as-built docs: `deployment/pipeline.md` (a "PyPI publish chain" section), `deployment/operations.md` (release, first-publish checklist, manual emergency upload, yank, token rotation and revocation), `deployment/variables.md` (both contexts and their token variables), and **`deployment/known-gaps.md`** (no PEP 740 attestations; the PyPI chain is not exercised until `0.1.0`). The spec's "Docs updated later" lists all four, so `known-gaps.md` is added to Expected.

Out of scope:

- The release scripts and their tests (#353). This issue only calls them.
- Creating the tokens and contexts, restricting the contexts, and the first release `0.1.0` (#355, maintainer). Agents may not hold a PyPI credential.
- Folding the specs into the as-built docs (#286).

### Alternatives considered

- **Executor:** settled in #285. The house image `darthjee/circleci_django:0.2.0`, pinned by its multi-arch index digest and shared by all three jobs, so the byte check compares like with like. A stock `cimg/python` image was rejected as a second toolchain to track. The digest is resolved in this issue (`docker buildx imagetools inspect darthjee/circleci_django:0.2.0`) and written with the same comment style as the `client-release` executor.
- **Job shape:** two job definitions (`python_release_build`, and a parameterised `python_publish` with `index: testpypi|pypi` instantiated twice under the spec's job names). This mirrors the npm `pack_package`/`publish_package` pair, and one publish definition keeps both indexes on identical steps. Rejected: two copy-pasted publish jobs.

### Edge cases

- **Wrong token in a job:** each context holds only its own variable, `TESTPYPI_API_TOKEN` in `pidgey-testpypi` and `PYPI_API_TOKEN` in `pidgey-pypi` (names fixed in the spec by #353). The script refuses if the other index's variable is present.
- **Partial upload** (e.g. wheel uploaded, sdist failed): the script compares served files with `dist/` and uploads only the missing ones (rule added to the spec by #353). A rerun of the publish job completes the release.
- **Rerun after a successful upload:** ends at the "already served" check (script, #353).
- **Index lag:** the wait loop and its timeout live in the script. The jobs set `no_output_timeout` above the script's wait bound, so CircleCI does not kill the wait first.
- **Image digest:** a digest never goes stale. If `0.2.0` is re-pushed, the unpinned `clients_python_checks` instance can drift from the pinned release image. A bump of the house image changes both places in the same PR; `pipeline.md` says so.
- **npm and Python tags on the same commit:** independent filters and workflows; neither chain blocks the other.

### Backward compatibility

- New filter anchor only. `client_tags`, `cli_tags`, `deploy_tags` and `release_checks` are unchanged. The "Neither matches…" comment above the per-package tags is extended to the third filter.
- No change on branch pipelines: all three jobs have `branches: ignore: /.*/`.

### Testing strategy

The jobs cannot run before a real tag, and the spec forbids pre-release versions, so there is no throwaway rehearsal tag. Instead:

- `circleci config validate` on the changed config (run locally, or `circleci config process` if the CLI is not available in the image).
- Locally, in the house image: `python_release_build.sh pidgey-client-python-v<current version> dist`, then `python_release_publish.sh --dry-run --index testpypi …` and `--index pypi`. This exercises the build, the byte check and the gates without a token.
- The script logic itself is covered by #353's `python_release_scripts_test.sh`.
- The first real run is #355, where TestPyPI runs before PyPI. `known-gaps.md` records the chain as unexercised until then.

### Security

- The build job has no context, and only the publish job of an index uses that index's context.
- Context restrictions (maintainer security group, plus an expression restriction to tag pipelines) are set by the maintainer in #355. `variables.md` documents them, and `operations.md` covers rotation and revocation.
- The publish rebuild runs with the token unset (`env -u`), and the build tools come from `poetry.lock`, as the spec says. Both run as the `circleci` user.
- No shell tracing in any step that can see the token.
