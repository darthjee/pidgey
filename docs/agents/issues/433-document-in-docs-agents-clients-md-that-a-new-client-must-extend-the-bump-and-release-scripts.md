## Problem

Nothing says that adding a client also means adding it to `scripts/bump-version.sh` and `scripts/release.sh`. The Python client was added without either.

## What to do

In `docs/agents/clients.md` (and `docs/agents/clients/` if a detail file fits better), add a section for new clients. In the same change set as its release jobs, a new client must:

- add its target to `scripts/bump-version.sh` (`scripts/bump-version/<client>.sh`), covering every file that holds its version
- add its flag and tag to `scripts/release.sh` (`scripts/release/*.sh`), matching the CircleCI tag filter
- update the docs of both scripts

## Depends on

#430 and #431, which are the worked example, and the scripts docs issue (`docs/agents/scripts.md`), to link to.

## Acceptance criteria

- [ ] The checklist is in the clients docs and links to the script docs

## Scope

In scope: documentation only, under `docs/agents/`. Out of scope: any change to the scripts, to `.circleci/config.yml` or to the clients, and an automated check that every client has both targets.

The dependencies are met: #430 and #431 are closed, and `docs/agents/scripts.md` exists, with [bump-version.md](../scripts/bump-version.md) and [release.md](../scripts/release.md).

## Solution

Add the checklist in a new detail file, `docs/agents/clients/new-client.md`, and list it in the file table of `docs/agents/clients.md`. It links to `../scripts/bump-version.md` and `../scripts/release.md`.

The checklist keeps the three items of "What to do". For the places to change, it points to the "Layout" section of each script doc instead of repeating every function. It covers these points:

- The new target is wired into both entry points: `scripts/release.sh` also sources the `bump-version` parts, for default versions and version validation.
- The release tag is the one matched by the client's CircleCI tag filter, and it matches neither the project's filter nor another client's.
- A client that depends on another client's published package also needs the release order, and a wait for that package, as `cli` does for `nodejs-client`.

The rule applies from the change set that adds the client's release jobs; a client without release jobs is not yet required to have the targets. The three existing clients already have both targets.

## Testing

Documentation only: check that the new links resolve and that the text matches the current scripts and CircleCI tag filters.

## Autonomous decisions

- **Scope boundaries:** documentation only, with no script, CI or client change (assumption: smallest scope that meets the stated goal).
- **Alternative solutions:** a detail file `docs/agents/clients/new-client.md` linked from the hub, rather than a section in `clients.md` (follows the existing hub and detail folder convention, which the issue allows). An automated check is not added (assumption: not requested).
- **Owning agent:** `product-owner` writes the checklist and the hub row, as owner of `docs/agents/clients.md` and `docs/agents/clients/`; no new top-level folder is introduced (existing ownership convention).
- **Edge cases:** cover the shared sourcing of the `bump-version` parts, distinct tag filters and dependencies between client packages (existing behaviour of the scripts and CircleCI config).
- **Backward compatibility:** not applicable (documentation only).
- **Testing strategy:** manual check of links and of consistency with the scripts and CircleCI filters (assumption: smallest verification for a documentation change).
- **Performance & security considerations:** not applicable (documentation only; no runtime, credential or dependency change).

## Follow-ups

- The checklist covers only the two scripts and their docs. A fuller new-client guide (scaffold, CI jobs, publish credentials, the release runbook in `docs/agents/deployment/operations.md`) could be a separate issue.
