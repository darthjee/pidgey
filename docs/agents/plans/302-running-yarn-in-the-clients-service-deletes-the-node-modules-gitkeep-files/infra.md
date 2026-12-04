# Infra Plan: Running yarn in the clients service deletes the node_modules .gitkeep files

Main plan: [plan.md](plan.md)

## Shared contracts

- Produce the placeholder rule: `touch node_modules/.gitkeep` right after each `yarn install` in `clients/scripts/checks.sh`, `clients/scripts/integration.sh` and `make fe-install`. Keep the `.gitkeep` files tracked.
- `make fe-install` becomes `docker compose run --rm --no-deps frontend_dev sh -c "yarn install && touch node_modules/.gitkeep"`.
- Produce the `docker_volumes unchanged` step in `clients_integration`: `test -z "$(git status --porcelain -- docker_volumes)" || { git status --porcelain -- docker_volumes; exit 1; }`.

## Implementation Steps

### Step 1 — Re-create the placeholder after each install

- `clients/scripts/checks.sh` (`check_package`) and `clients/scripts/integration.sh` (`run_package`): right after `yarn install --frozen-lockfile --check-files`, add `touch node_modules/.gitkeep`. Add a short comment: Yarn removes files it does not own from `node_modules` on a full install, and the `cli` package does one on every run because of the `rm -rf node_modules/pidgey-client` above. In the `clients_checks` CI job, `node_modules` is the git-ignored `clients/*/node_modules/`, so the touch is harmless there.
- `Makefile` `fe-install`: change the command to `docker compose run --rm --no-deps frontend_dev sh -c "yarn install && touch node_modules/.gitkeep"`.

### Step 2 — CI guard in clients_integration

In `.circleci/config.yml`, add a final step `docker_volumes unchanged` to the `clients_integration` job, after `Clients integration`, using the command from the shared contract. Scope it to `docker_volumes` rather than the whole tree, so that unrelated files the integration app writes do not fail it. The existing `clients_checks` step `Working tree unchanged` stays as it is: it does not use the bind-mounted volumes, so it cannot catch this bug.

## Files to Change

- `clients/scripts/checks.sh` — `touch node_modules/.gitkeep` after `yarn install`, with a comment.
- `clients/scripts/integration.sh` — same.
- `Makefile` — `fe-install` re-creates the placeholder.
- `.circleci/config.yml` — `docker_volumes unchanged` step in `clients_integration`.

## CI Checks

- `clients/`: `make clients-checks` (CI job: `clients_checks`), `make clients-integration` (CI job: `clients_integration`).

## Notes

- Manual verification: delete everything under `docker_volumes/clients_nodejs_node_modules`, `docker_volumes/clients_cli_node_modules` and `docker_volumes/node_modules` except `.gitkeep`. Run `make clients-checks` twice, `make clients-integration` and `make fe-install`, and check that `git status --porcelain docker_volumes` is empty after each run.
- The containers run as root, so the re-created file is root-owned on a Linux host. It is empty with mode 644, so git sees no change (verified while enhancing the issue).
- Yarn commands typed by hand (e.g. `yarn add`) are out of scope and can still delete the placeholder.
