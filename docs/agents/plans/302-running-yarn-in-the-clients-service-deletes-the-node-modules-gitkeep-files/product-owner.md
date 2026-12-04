# Product-owner Plan: Running yarn in the clients service deletes the node_modules .gitkeep files

Main plan: [plan.md](plan.md)

## Shared contracts

- Rely on infra's placeholder rule: `clients/scripts/checks.sh`, `clients/scripts/integration.sh` and `make fe-install` run `touch node_modules/.gitkeep` right after `yarn install`. The `.gitkeep` files stay tracked.
- `make fe-install` runs `docker compose run --rm --no-deps frontend_dev sh -c "yarn install && touch node_modules/.gitkeep"`.
- `clients_integration` ends with a `docker_volumes unchanged` step (`git status --porcelain -- docker_volumes` must be empty).

## Implementation Steps

### Step 1 — Describe the placeholder rule

- `docs/agents/clients/cli.md` (around line 316): remove the sentence saying that `make clients-checks` removes the `.gitkeep` files and must not be committed.
- `docs/agents/docker/volumes.md`: next to "git-ignored except for placeholder files keeping the folders", add the rule. Yarn removes the `.gitkeep` of a `node_modules` volume on a full install, so every install command re-creates it, and a yarn command typed by hand may still delete it.
- `docs/agents/frontend/development.md` (around line 66): say that `make fe-install` re-creates `docker_volumes/node_modules/.gitkeep` after installing.
- `docs/agents/docker/makefile.md`: update the `fe-install` row to the new command.

### Step 2 — Describe the CI guard

`docs/agents/deployment/pipeline.md` (owned by `architect`): in the `clients_integration` row, add that a final step asserts `docker_volumes/` is unchanged (`git status --porcelain -- docker_volumes` is empty). Do the same in the integration CI description in `docs/agents/clients.md`, if it lists the job's steps.

## Files to Change

- `docs/agents/clients/cli.md` — drop the "do not commit those deletions" warning.
- `docs/agents/docker/volumes.md` — the placeholder rule.
- `docs/agents/frontend/development.md` — `make fe-install` re-creates the placeholder.
- `docs/agents/docker/makefile.md` — new `fe-install` command.
- `docs/agents/deployment/pipeline.md` — the `docker_volumes unchanged` step of `clients_integration`.
- `docs/agents/clients.md` — same, only if it lists the job's steps.

## Notes

- `docs/agents/specs/python-client/testing.md` plans new `clients_python_*` volumes. These are a venv and a Poetry cache, not Yarn `node_modules`, so the rule does not apply to them. Leave that spec untouched.
