# Infra Plan: Add a python-client target to scripts/bump-version.sh

Main plan: [plan.md](plan.md)

## Shared contracts

- Provide `scripts/bump-version.sh python-client [X.Y.Z]` in `scripts/bump-version/python-client.sh`.
- Updates `pyproject.toml` `version`, `_version.py` `__version__` and the `CHANGELOG.md` heading under
  `clients/python/`. Default is the next patch of the `pyproject.toml` version. `release.sh` is unchanged.

## Implementation Steps

### Step 1 — Add the sourced target script
`scripts/bump-version/python-client.sh` (meant to be sourced, header comment like `cli.sh`) with
`python_client_default_version` and `bump_python_client <version>`. The version and `__version__`
lines are matched anchored at the start of the line (`^version = "`, `^__version__ = "`), for the
check, the read of the current version and the `sed` replacement: the shared `require_in_file` is a
fixed-string match anywhere and would accept `target-version` or `python_version`. Add an anchored
check helper (in this file or `lib.sh`) with the same error style. Reuse `replace_in_file` and
`bump_changelog`. Print `Bumped python-client to X.Y.Z` only when not in `CHECK_ONLY`.

### Step 2 — Wire it into bump-version.sh
Source the file, add `python-client` to the header comment, the usage message, both argument
regexes, the default-version `case` and `run_bump`. The header's "next patch of its current
package.json version" must also cover `pyproject.toml`.

## Files to Change
- `scripts/bump-version/python-client.sh` — new target
- `scripts/bump-version.sh` — wiring, usage, header
- `scripts/bump-version/lib.sh` — only if the anchored helper lives there

## Notes
- Verify by hand on a throwaway copy of the repo (in the scratchpad), never on the working tree:
  with and without a version, the same explicit version twice, each of the two lines and the
  changelog headings removed (must fail with no file written), and the existing targets still work.
  Run `shellcheck` if available.
- `bump_changelog` only fails on a missing `## Unreleased` when `## X.Y.Z` is absent.
- Keep it bash 3.2 compatible and working with both BSD and GNU `sed`.
