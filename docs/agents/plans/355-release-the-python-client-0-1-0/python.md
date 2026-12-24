# Python Plan: Release the Python client 0.1.0

Main plan: [plan.md](plan.md)

## Implementation Steps

### Step 1 — Bump the version and add the changelog heading

Bump `clients/python/pyproject.toml`'s `[project] version` and
`clients/python/src/pidgey_client/_version.py`'s `__version__` from `0.0.0` to `0.1.0`
(`scripts/bump-version.sh` does not cover the Python client, per
[operations.md > Release the Python client](../../deployment/operations.md#release-the-python-client)),
and add a `## 0.1.0 - YYYY-MM-DD` heading to `clients/python/CHANGELOG.md`, above the existing
`## 0.0.0 - 2026-12-12` entry, listing what actually shipped since the placeholder (the library
and its Django backend). Open the release PR from this change.

### Step 2 — Dry-run the release locally

Before the PR is merged, run the local dry-run
([operations.md > Dry-run a Python client release locally](../../deployment/operations.md#dry-run-a-python-client-release-locally))
against tag `pidgey-client-python-v0.1.0`, for both `testpypi` and `pypi`. This exercises the
build, `twine check`, the expected-file lists and the byte comparison against the real indexes
with no token and nothing published, giving confidence before the real tag is pushed — the
chain's unit tests (#353) use fakes, this is the closest thing to a live rehearsal possible
without a token.

## Files to Change

- `clients/python/pyproject.toml` — version `0.0.0` → `0.1.0`.
- `clients/python/src/pidgey_client/_version.py` — `__version__` `0.0.0` → `0.1.0`.
- `clients/python/CHANGELOG.md` — add the `## 0.1.0` heading.

## CI Checks

- `clients/python`: `clients/scripts/python_checks.sh` (CI job: `clients_python_checks`)
- `clients/python`: integration tests via `clients_integration` (CI job: `clients_integration`)

## Notes

- Everything past the PR merge — PyPI publishing setup (tokens, contexts), the merge itself, the
  tag push, watching CI, and the post-release `pip install` / yank checks — is the maintainer's
  manual job, already documented step by step in
  [operations.md > First PyPI publish](../../deployment/operations.md#first-pypi-publish). No
  agent holds a PyPI or CircleCI-context credential, so none of it is an agent step here.
- This is the chain's first run against the real TestPyPI/PyPI indexes and CircleCI contexts
  (#353/#354 are unit-tested against fakes only). #388, a dependency of #355, adds a read-only
  diagnostics tool to report chain state if something goes wrong on this first live run — build
  and merge it before the maintainer pushes the real tag.
- `0.0.0` must stay yanked on PyPI throughout; this plan touches no release script or CircleCI
  job definition (out of scope for #355).
