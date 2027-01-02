# `bump-version.sh`

Bumps the version of the project, or of one of its clients, in every place that must stay in
sync. It **only edits files**: it does not `git add`, commit, tag or push.
[`release.sh`](release.md) runs it once per target.

## Usage

```bash
scripts/bump-version.sh [X.Y.Z]                  # the project
scripts/bump-version.sh cli [X.Y.Z]              # pidgey-cli
scripts/bump-version.sh nodejs-client [X.Y.Z]    # pidgey-client (npm)
scripts/bump-version.sh python-client [X.Y.Z]    # pidgey-client (PyPI)
```

Versions are plain semver, `X.Y.Z`, with no `v` prefix.

| Target | Version when omitted | Files changed |
| --- | --- | --- |
| project (no target name) | README's "Next Release". | `README.md` ("Current Version" and "Next Release", the latter set to the next patch of the new version, with their links) and the `version` of `frontend/package.json`. |
| `cli` | Next patch of `clients/cli/package.json`. | `clients/cli/package.json`, `clients/cli/cli/version.js`, `clients/cli/CHANGELOG.md`. |
| `nodejs-client` | Next patch of `clients/nodejs/package.json`. | `clients/nodejs/package.json`, `clients/nodejs/lib/version.js`, `clients/nodejs/CHANGELOG.md` and the `pidgey-client` entry of `clients/cli/yarn.lock`. |
| `python-client` | Next patch of `clients/python/pyproject.toml`. | `clients/python/pyproject.toml`, `clients/python/src/pidgey_client/_version.py`, `clients/python/CHANGELOG.md`. |

For a client, the changelog's `## Unreleased` heading is renamed to `## X.Y.Z` and a new, empty
`## Unreleased` is added above it. When a `## X.Y.Z` heading already exists, the changelog is
left as it is.

Examples:

```bash
scripts/bump-version.sh                          # the project, to README's "Next Release"
scripts/bump-version.sh 1.4.0                    # the project, to 1.4.0
scripts/bump-version.sh cli                      # pidgey-cli, to its next patch
scripts/bump-version.sh python-client 0.2.0      # the Python client, to 0.2.0
```

## Behaviour

- Every check (the lines and headings to rewrite) runs before any file is written, so a failed
  check changes nothing.
- Running the same bump again **with the same explicit version** is harmless. Without a version,
  a second run takes the new default and bumps again.
- On success it prints `Bumped <target> to X.Y.Z` (for the project, also the next release) and
  exits `0`.

## Errors

There is no `--help`. Invalid arguments and failed checks exit `1`.

| Condition | Message (on stderr) |
| --- | --- |
| More than two arguments, or two whose first is not `cli`, `nodejs-client` or `python-client` | The usage line: `Usage: <script> [X.Y.Z] \| <script> cli\|nodejs-client\|python-client [X.Y.Z]` |
| A version not in `X.Y.Z` form. A single argument that is not a client target is read as a version, so this includes `--help` | `Error: version must be in X.Y.Z format` |
| A file lacks a line or heading to rewrite | `Error: <file> has no "<text>"`, or, for the Python client's version lines, `Error: <file> has no line starting with "<text>"` |

## Layout

The entry point parses the arguments, resolves the default version, and runs the target twice:
first only checking, then writing. The sourced parts are under `scripts/bump-version/`:

| Part | Content |
| --- | --- |
| `lib.sh` | Shared helpers: version validation and next patch, `package.json`, `version.js` and changelog edits, the check-only mode. |
| `project.sh` | The project target. |
| `cli.sh` | The `cli` target. |
| `nodejs-client.sh` | The `nodejs-client` target. |
| `python-client.sh` | The `python-client` target. |
