## Problem

The scripts under `scripts/` have no dedicated documentation. They are described in passing in `folder-structure.md`, `architecture/repository-layout.md` and `deployment/operations.md`.

## What to do

Add `docs/agents/scripts.md` as the hub, with the detail split into `docs/agents/scripts/*.md`, for example:

- `bump-version.md`
- `release.md`
- `check-openapi-breaking.md`

Each file says what the script does, how it is laid out (entry point and sourced parts), and how to use it: targets, options, examples, and for the release script the exit codes and how to resume.

Link the hub from `AGENTS.md` and `docs/agents/specs.md`. Replace duplicated text elsewhere with links where it makes sense; the operational runbook stays in `deployment/operations.md`.

The scripts under `clients/scripts/` are already described in the client docs: link to them, do not copy them.

## Depends on

#430 and #431, so the Python target is documented as built.

## Acceptance criteria

- [ ] Hub and detail files exist, with usage instructions for every script in `scripts/`
- [ ] Indexed in `AGENTS.md` and `docs/agents/specs.md`


## Scope

In scope:

- `docs/agents/scripts.md` (hub) and `docs/agents/scripts/bump-version.md`, `release.md` and `check-openapi-breaking.md`, one detail file per entry point in `scripts/`. The sourced parts under `scripts/bump-version/` and `scripts/release/` are described in their entry point's file.
- The hub also points to the client docs for `clients/scripts/`.
- Rows for the hub in `AGENTS.md` and in the index of `docs/agents/specs.md`.
- `scripts` added to the area-doc lists in `.claude/agents/architect.md` (including its documentation table) and `.claude/agents/product-owner.md`.
- Links to the new docs from `folder-structure.md`, `architecture/repository-layout.md` and `deployment/operations.md`.
- `scripts` added to the area hub list in `folder-structure.md`.

Out of scope:

- Any change to the scripts (behaviour, options, `--help` text) or to their tests.
- Documenting `clients/scripts/` or `source/bin/`.
- Consumer guides under `docs/guides/`.

## Replacing duplicated text

- `scripts/release.md` holds the reference for `release.sh`: usage, targets, options, what a run does, how a run resumes, and the exit codes.
- `deployment/operations.md` keeps the runbook (when and how to release, release by hand, verification, recovery) and links to that reference. Its existing headings, such as "Resume a release" and "Failures and exit codes", stay so that current anchors keep working.
- `folder-structure.md` and `architecture/repository-layout.md` keep a short description of `scripts/` and link to the hub.

## Details to document as built

- `release.sh` prints its usage with `--help` or with no arguments.
- `bump-version.sh` has no `--help` and exits `1` on invalid arguments. More than two arguments, or two whose first is not a client target, print the usage. A single argument that is not a client target is read as a version, so anything not in `X.Y.Z` form (including `--help`) prints `Error: version must be in X.Y.Z format`. It only edits files, runs every check before writing, and is safe to re-run.
- `check_openapi_breaking.sh` takes `<head document> [base ref]` and reads `OASDIFF_VERSION` for the Docker fallback. It exits `2` on a wrong argument count and non-zero on a breaking change or when the check cannot run. Its callers are the `backend_checks` CI job and `make openapi-diff`.

## Verification

- Check every documented target, option, example and exit code against the script sources.
- Check that every added or changed relative link and anchor resolves, including existing links into `deployment/operations.md`.
- This is a documentation-only change, so no automated tests are added.

## Autonomous decisions

- **Scope boundaries:** documentation, index rows and agent area lists only; no script changes (assumption: smallest scope that documents the scripts).
- **Ownership:** `scripts` is a new area doc owned by `product-owner`, like the other hubs indexed in `specs.md`; `infra` still owns the scripts (existing convention).
- **Alternative solutions:** one hub with a detail file per script, rather than extending `deployment/operations.md` (the issue asks for it).
- **Edge cases:** document argument errors, missing `--help` on `bump-version.sh`, resume and dry-run behaviour as built (existing convention: docs describe the system as built).
- **Backward compatibility:** existing headings in `deployment/operations.md` are kept so links do not break (assumption: easiest to revert and backward compatible).
- **Testing strategy:** manual check of content against the sources and of links (assumption: smallest scope for a documentation-only change).
- **Performance and security considerations:** not applicable (documentation only; no secret values are to be written in it).
- **Dependencies:** #430 and #431 are merged, so the Python target is documented as built (repository history).
- **Argument errors of `bump-version.sh`:** document the two messages as the script behaves, replacing the earlier statement that invalid arguments print the usage (existing convention: docs describe the system as built).
- **Area hub list in `folder-structure.md`:** add `scripts` to the row that lists the area hubs (existing convention: every area hub is listed there).
- **Stale mentions of database scripts in `scripts/`:** left out of this issue and noted under Follow-ups (assumption: smallest scope that documents the scripts).

## Follow-ups

- `.claude/agents/infra.md` describes `scripts/` as holding a migration runner wrapper and a wait-for-MySQL script, and `docs/agents/architecture.md` and `docs/agents/contributing.md` place the migration script in `scripts/`. The database scripts live in `source/bin/`.
