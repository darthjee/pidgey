# Volumes

| Host path | Container path | Purpose |
| --- | --- | --- |
| `./source` | `/home/app/app` (app root) | Backend source, live-edited. |
| `./docker_volumes/mysql_data` | `/var/lib/mysql` | MySQL persistence. |
| `./docker_volumes/vendor` | `<app>/vendor` | Composer vendor, kept out of the source tree. |
| `./frontend` | `/home/node/app` (frontend working dir) | Frontend source, live-edited (`frontend_dev`). |
| `./docker_volumes/node_modules` | `/home/node/app/node_modules` | Yarn dependencies (`frontend_dev`), installed by `make fe-install`; hides the image's install. |
| `./clients` | `/home/node/app/clients` | Client packages and `clients/scripts/`, live-edited (`clients`). |
| `./source/openapi` | `/home/node/app/source/openapi` (read-only) | The `/v1` OpenAPI document, for the contract spec and `yarn generate:types` of `clients/nodejs/` (`clients`); the library reads it as `../../source/openapi/v1.json`. |
| `./docker_volumes/clients_nodejs_node_modules` | `/home/node/app/clients/nodejs/node_modules` | Yarn dependencies of `clients/nodejs/` (`clients`), installed by `checks.sh`; keeps them out of the source tree. |
| `./docker_volumes/clients_cli_node_modules` | `/home/node/app/clients/cli/node_modules` | Yarn dependencies of `clients/cli/` (`clients`), installed by `checks.sh`; keeps them out of the source tree. |
| `./clients` | `/home/app/app/clients` | Client packages and `clients/scripts/`, live-edited (`clients_python`). |
| `./source/openapi` | `/home/app/app/source/openapi` (read-only) | The `/v1` OpenAPI document (`clients_python`), at the same relative path from `clients/` as in the repository. |
| `./docker_volumes/clients_python_venv` | `/home/app/.venvs` | Virtualenv of `clients/python/` (`clients_python`), created by `poetry sync` in `python_checks.sh` and `python_integration.sh`; keeps it out of the source tree. |
| `./docker_volumes/clients_python_poetry_cache` | `/home/app/.cache/pypoetry` | Poetry cache (`clients_python`). |
| `./docker_volumes/configuration` | configuration dir | Future work. Local env/config files. |
| `./docker_volumes/cache` | cache dir | Future work. Composer/Yarn caches. |

Rows marked "Future work" are not set up yet.

There is no volume for the built frontend: `make build-fe-release` writes it to
`source/static/`, which `app` already serves at `/` through the `./source` mount
(see [frontend/build.md](../frontend/build.md)).

`docker_volumes/` is git-ignored except for placeholder files keeping the folders.
Exact container paths are fixed when the Dockerfiles are written.

Yarn removes the `.gitkeep` of a `node_modules` volume on a full install. So every install
command (`make fe-install`, `clients/scripts/checks.sh`, `clients/scripts/integration.sh`) runs
`touch node_modules/.gitkeep` right after `yarn install`, and the placeholders stay tracked. A
yarn command typed by hand may still delete one; restore it with `touch` before committing.

The Python virtualenv volume is mounted outside the project (`POETRY_VIRTUALENVS_PATH`), not at
`clients/python/.venv`: `poetry sync` wipes a `.venv` folder it did not create, placeholder
included. Under `/home/app/.venvs`, Poetry writes a named subfolder and the `.gitkeep` stays.
