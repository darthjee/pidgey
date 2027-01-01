# Repository Layout

Define the top-level folders of the repository and their responsibilities.

| Path | Content |
| --- | --- |
| `source/` | Backend (PHP). Contains `composer.json`, `lib/` (PSR-4 code), the public web root with the front controller, migrations and tests. |
| `frontend/` | React admin UI (Vite project). See [frontend/layout.md](../frontend/layout.md). |
| `clients/` | Client packages: `nodejs/` (library `pidgey-client`, owner `nodejs`), `cli/` (CLI `pidgey-cli`, owner `cli`), `python/` (Python library `pidgey-client` with its optional Django email backend, owner `python`), `scripts/` (shared check, integration and publish scripts, owner `infra`; checks: `checks.sh`, `pack_cli.sh`, `smoke_test.sh`, `test/release_scripts_test.sh`, `python_checks.sh`, `python_smoke_test.sh`, `test/python_release_scripts_test.sh`; Python release: `python_release_build.sh`, `python_release_publish.sh`, `python_release_lib.sh`, see [clients/python.md](../clients/python.md#release-scripts); integration: `integration.sh` (Node) and `python_integration.sh` (Python); npm release: `release_pack.sh`, `release_publish.sh`, `release_lib.sh`, and `trust_setup.sh`, run by hand to set up npm trusted publishing; see [deployment/pipeline.md](../deployment/pipeline.md#npm-publish-chain)). Files directly under `clients/` belong to `architect`. See [clients.md](../clients.md). |
| `dockerfiles/` | Docker image definitions: `dev_pidgey-base/`, `dev_pidgey/`, `circleci_pidgey-base/`, `vite_pidgey-base/`, `vite_pidgey/`. See [docker/images.md](../docker/images.md). |
| `docker_volumes/` | Host-side persistent data mounted into containers (mysql data, vendor, node_modules, configuration, cache). Git-ignored except placeholders. |
| `dev/` | Development helpers (sample configuration, seed data, local scripts not used in production). |
| `scripts/` | Host-side / CI-only operational scripts (DB scripts live in `source/bin/`, since only `source/` ships in a release). Holds `check_openapi_breaking.sh`, the `/v1` OpenAPI breaking-change check run by `backend_checks` and `make openapi-diff`. Also holds `bump-version.sh` (version bump of the project and the clients: CLI, Node.js and Python) and `release.sh` (the release flow, see [deployment/operations.md](../deployment/operations.md#release)), each with its sourced scripts in a folder of the same name. |
| `docs/agents/` | Agent documentation, starting at `AGENTS.md`. |
| `docs/README.md`, `docs/guides/` | Consumer-facing guides for users of the `/v1` API and of the official Node.js library, kept apart from the agent documentation. |
| `docker-compose.yml`, `Makefile` | Local orchestration. See [docker](../docker.md). |
| `.circleci/` | CI configuration (owned by infra), including `.circleci/backend-exclude.txt`, the list of paths the backend upload leaves out of a release (see [deployment/pipeline.md](../deployment/pipeline.md#exclude-list)). See [deployment](../deployment.md). |
| `.codacy.yml` | Codacy static-analysis exclusions (`exclude_paths`). See [pipeline](../deployment/pipeline.md#codacy). |
| `AGENTS.md` | Agent entry point. |
| `README.md` | Human-facing project intro, first-run setup and common commands. |

## Inside `source/`

| Path | Content |
| --- | --- |
| `source/composer.json` | Dependencies and composer scripts (see [testing](../contributing/testing.md)). |
| `source/lib/` | PSR-4 root for namespace `Pidgey\`. |
| `source/bin/` | Executable PHP CLI entry points (`wait-for-db`, `create-db`, `drop-db`, `migrate`), backed by `Pidgey\Infra`. See [database.md](database.md#database-scripts). |
| `source/public/` | Apache document root (web root): only the `index.php` front controller and the `.htaccess` ([request-handler/rewrite.md](../request-handler/rewrite.md)). The front controller is specified in [request-handler/front-controller.md](../request-handler/front-controller.md). No frontend files live here. |
| `source/static/` | The built frontend (`index.html` and `assets/`), outside the web root. Git-ignored; filled by `make build-fe-release` in dev and uploaded with the release in production ([frontend/build.md](../frontend/build.md)). Served at `/` by `StaticFileHandler` ([request-handler/static-files.md](../request-handler/static-files.md)). |
| `source/config/` | Runtime configuration. In production it holds `config/.env`, a symlink to the shared env file on the host (see [configuration.md](configuration.md#env-file) and [deployment/server.md](../deployment/server.md#the-configenv-link)). `config/.env` is git-ignored. |
| `source/migrations/` | Plain SQL migration files. See [database.md](database.md). |
| `source/openapi/` | The committed OpenAPI 3.1 document of the `/v1` API (`v1.json`), served verbatim at `GET /v1/openapi.json` by `OpenApiHandler`. Shipped with the rest of `source/`. See [api](../api.md). |
| `source/tests/unit/`, `source/tests/integration/` | PHPUnit suites. |
| `source/tests/support/`, `source/tests/fixtures/` | Shared test helpers and test fixture data (e.g. migration fixture sets in `source/tests/fixtures/migrations/`). |
