# Scripts

The maintenance scripts under `scripts/`, run from a clone of the repository (or by CI). Each
entry point has its own file with its usage, layout and behaviour.

| Script | Purpose | Details |
| --- | --- | --- |
| `scripts/bump-version.sh` | Bumps the version of the project or of one client, editing files only. | [bump-version.md](scripts/bump-version.md) |
| `scripts/release.sh` | Releases the project and/or the client packages: bump, release PR, merge, CI wait, tags and GitHub releases. | [release.md](scripts/release.md) |
| `scripts/check_openapi_breaking.sh` | Fails on a breaking change of the `/v1` OpenAPI document. | [check-openapi-breaking.md](scripts/check-openapi-breaking.md) |

`bump-version.sh` and `release.sh` are entry points with sourced parts, under
`scripts/bump-version/` and `scripts/release/`. The parts are not run on their own.

The release runbook (when and how to release, release by hand, verification, recovery) is in
[deployment/operations.md](deployment/operations.md#release).

## Client scripts

The checks, packing, integration and publish scripts of the client libraries live under
`clients/scripts/` and are described with the clients: see [clients.md](clients.md), with the
[Python release scripts](clients/python.md#release-scripts).
