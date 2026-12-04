# Issue: Running yarn in the clients service deletes the node_modules .gitkeep files

## Description

Observed while resolving #295 (PR #297). The files were restored by hand.

## Problem

Running yarn in the `clients` compose service deleted the tracked files `docker_volumes/clients_nodejs_node_modules/.gitkeep` and `docker_volumes/clients_cli_node_modules/.gitkeep`. Those directories are mounted as the packages' `node_modules`, so the worktree is left with unexpected deletions that can be committed by mistake. `docs/agents/clients/cli.md` currently works around it with a warning ("do not commit those deletions").

### Cause (reproduced)

Yarn classic (1.22.22 in `darthjee/node:0.2.1`) prunes every file it does not own from the top level of `node_modules` whenever it does a full link. The `.gitkeep` placeholder is such a file. A full link happens when:

- `node_modules` is empty (fresh clone, fresh volume);
- the dependencies or lockfile changed since the last install (the #295 case);
- an installed package is missing. `clients/scripts/checks.sh` runs `rm -rf node_modules/pidgey-client` before installing the `cli` package, so **every** `make clients-checks` run deletes `docker_volumes/clients_cli_node_modules/.gitkeep`.

An install over an up-to-date `node_modules` does not delete it, with or without `--check-files`, so `--check-files` is not the trigger.

The frontend volume `docker_volumes/node_modules/.gitkeep` (installed by `make fe-install`, plain `yarn install`) follows the same pattern and is exposed to the same pruning on a fresh install or dependency change.

## Expected Behavior

Running the client checks (`make clients-checks`), the client integration (`make clients-integration`) or the frontend install (`make fe-install`) leaves the worktree clean.

## Solution

Keep the tracked `.gitkeep` placeholders (they keep the folders owned by the host user, see `docs/agents/frontend/development.md`) and re-create them after every install:

- `clients/scripts/checks.sh` and `clients/scripts/integration.sh`: run `touch node_modules/.gitkeep` right after each `yarn install`;
- `make fe-install`: run `yarn install && touch node_modules/.gitkeep` in `frontend_dev`.

### Alternatives considered

- **Stop tracking the placeholders** and `mkdir -p` the folders from the Makefile (as CI already does). It would cover ad-hoc yarn commands too, but it drops the documented host-ownership rule: running `docker compose` directly on a fresh Linux clone would create the folders as root. Rejected.
- **Drop `--check-files`**: not the trigger, so it would not help.
- **`git update-index --skip-worktree`**: per clone, not shared, and it hides real changes. Rejected.

### Scope

In scope:

- the two clients volumes (`clients_nodejs_node_modules`, `clients_cli_node_modules`), installed by `clients/scripts/checks.sh` and `clients/scripts/integration.sh`;
- the frontend volume `docker_volumes/node_modules`, installed by `make fe-install`;
- removing the "do not commit those deletions" warning from `docs/agents/clients/cli.md`, and documenting the re-create-after-install rule in `docs/agents/docker/volumes.md` (and `docs/agents/frontend/development.md` for `make fe-install`).

Out of scope:

- `docker_volumes/vendor` (Composer does not prune its `.gitkeep`) and `docker_volumes/mysql_data`;
- ad-hoc yarn commands typed by hand in the containers (e.g. `yarn add`): the chosen solution does not cover them;
- the planned Python client volumes (`clients_python_*`), which should follow whatever rule this issue settles.

### Edge cases

- Fresh clone: empty volumes, so the first install always does a full link. The fix must hold there.
- `cli` package: the `rm -rf node_modules/pidgey-client` step forces a relink on every run. The fix must hold on repeat runs, not only the first.
- CI: `.circleci/config.yml` already runs `mkdir -p` and `chmod -R a+rwX` on the clients volumes before the jobs, so CI is not affected by folder ownership.
- The containers run as root. A placeholder re-created from inside the container is root-owned on a Linux host, but empty with the same mode, so `git status` stays clean (verified).

### Backward compatibility

No change to the packages, their dependencies or the commands developers run. Existing worktrees that already have the deletion are fixed by the next run or pull.

### Testing strategy

- Manual: empty the three volumes (keeping nothing but what git tracks), run `make clients-checks`, `make clients-integration` and `make fe-install`, then run them again. `git status --porcelain docker_volumes` must be empty after each run.
- CI regression guard: in the `clients_checks` and `clients_integration` jobs, add a final step that fails if `git status --porcelain docker_volumes` is not empty.

### Performance & security

Nothing relevant. `--check-files` stays as it is.

## Benefits

- `make clients-checks`, `make clients-integration` and `make fe-install` leave the worktree clean, so placeholder deletions can no longer be committed by mistake.
- The "do not commit those deletions" warning in `docs/agents/clients/cli.md` goes away.
- A CI guard catches any future command that leaves `docker_volumes/` dirty.
