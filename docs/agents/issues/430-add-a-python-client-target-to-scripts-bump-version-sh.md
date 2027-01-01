## Problem

`scripts/bump-version.sh` covers the project, `pidgey-cli` and the Node.js `pidgey-client`, but not the Python `pidgey-client` (`clients/python/`). A Python release bumps its files by hand.

## What to do

Add a `python-client` target: `scripts/bump-version.sh python-client [X.Y.Z]`, in `scripts/bump-version/python-client.sh`. It updates:

- `clients/python/pyproject.toml` (`version`)
- `clients/python/src/pidgey_client/_version.py` (`__version__`)
- `clients/python/CHANGELOG.md` (the `## X.Y.Z` heading)

Without a version, it uses the next patch of the current `pyproject.toml` version. As for the other targets, every check runs before any file is written, and running it twice is harmless.

## Acceptance criteria

- [ ] The target works with and without an explicit version
- [ ] The usage message and header comment list it
- [ ] A missing line or heading fails before anything is written
- [ ] The docs saying `bump-version.sh` does not cover the Python client are updated (`docs/agents/deployment/operations.md`, "Release the Python client")


## Implementation notes

- The check for the `pyproject.toml` version line must be anchored at the start of the line (`^version = "`). The shared `require_in_file` matches a fixed string anywhere, so it would also accept `target-version = "py311"` or `python_version = "3.11"` and miss a missing version line. The same anchor applies to reading the current version and to the replacement. `__version__` in `_version.py` is matched the same way.
- The changelog reuses `bump_changelog`: `## Unreleased` gets a new `## X.Y.Z` heading under it, and an existing `## X.Y.Z` (with or without a date) is left as it is.
- Documentation to update: `docs/agents/deployment/operations.md` ("Release the Python client"), `docs/agents/clients/python.md` ("Versioning and breaking changes", which says the script does not cover the Python client), and the `bump-version.sh` descriptions in `docs/agents/folder-structure.md` and `docs/agents/architecture/repository-layout.md` (they name only the Node.js clients). `docs/agents/clients.md` ("Versioning") lists the `bump-version.sh` targets too, and gains `python-client`.

## Autonomous decisions

- **Scope boundaries:** only the `python-client` target of `bump-version.sh` and the docs that describe it; `scripts/release.sh` is not changed (assumption: smallest scope that meets the stated goal).
- **Alternative solutions:** a sourced `scripts/bump-version/python-client.sh` using `sed`, like the other targets, rather than `poetry version`, so the script needs no Python tooling on the host (the issue names the file; existing convention).
- **Edge cases:** anchored version-line checks, an already present changelog heading is a no-op, and a changelog with neither that heading nor `## Unreleased` fails before any write (existing convention of the other targets).
- **Backward compatibility:** additive; the existing targets and argument forms behave as before.
- **Testing strategy:** manual runs on a throwaway copy of the repo (with and without a version, twice in a row, each line or heading removed), plus the existing `test_version.py` check that `__version__` equals the `pyproject.toml` version; no new shell test harness (assumption: `bump-version.sh` has none today).
- **Performance & security considerations:** performance not applicable (a local file-editing script); the version is validated as plain `X.Y.Z` before it reaches `sed` (existing convention).
- **Lock and file lists:** `poetry.lock`, `sdist-files.txt` and `wheel-files.txt` are not edited (they do not carry the package's own version).
- **Running twice:** "harmless" means re-running with the same explicit version changes nothing; without a version each run moves to the next patch (existing convention of the client targets).
- **Documentation ownership:** `product-owner` updates `docs/agents/clients.md` and `docs/agents/clients/python.md`, `architect` updates the deployment, folder-structure and repository-layout docs, `infra` changes the scripts; no consumer guide changes (existing ownership convention).

## Follow-ups

- `scripts/release.sh` handles the project, `nodejs-client` and `cli` only; adding the Python client to the release flow would be a separate change.
