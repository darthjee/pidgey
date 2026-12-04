# Plan: Running yarn in the clients service deletes the node_modules .gitkeep files

Issue: [302-running-yarn-in-the-clients-service-deletes-the-node-modules-gitkeep-files.md](../../issues/302-running-yarn-in-the-clients-service-deletes-the-node-modules-gitkeep-files.md)

## Overview

Yarn 1 prunes the tracked `.gitkeep` placeholder from the top of a bind-mounted `node_modules` volume whenever it does a full install. The CLI package does one on every `make clients-checks`, because `checks.sh` removes `node_modules/pidgey-client` first. Every install command that targets one of these volumes re-creates the placeholder right after `yarn install`, and the `clients_integration` CI job asserts that `docker_volumes/` stays clean. The docs drop the "do not commit those deletions" warning and describe the rule instead.

## Agents involved

- [infra](infra.md)
- [product-owner](product-owner.md)

## Shared contracts

- **Placeholder rule:** every command that runs `yarn install` into a `docker_volumes/*node_modules` bind mount runs `touch node_modules/.gitkeep` right after it, in the same container. The commands are `clients/scripts/checks.sh`, `clients/scripts/integration.sh` and `make fe-install`. The `.gitkeep` files stay tracked (they keep the folders owned by the host user).
- **`make fe-install` command:** `docker compose run --rm --no-deps frontend_dev sh -c "yarn install && touch node_modules/.gitkeep"`.
- **CI guard:** `clients_integration` gets a final step named `docker_volumes unchanged`, after `Clients integration`, that runs `test -z "$(git status --porcelain -- docker_volumes)" || { git status --porcelain -- docker_volumes; exit 1; }`.
