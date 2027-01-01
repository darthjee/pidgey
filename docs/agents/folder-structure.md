# Folder Structure

The layout below is the current one; details are in
[architecture/repository-layout.md](architecture/repository-layout.md).
Entries marked *(planned)* do not exist yet.

## Project Root

| Directory / File | Description |
|-----------------|-------------|
| `source/` | PHP backend: `composer.json`, PSR-4 code under `lib/` (namespace `Pidgey\`), public web root with the front controller, SQL migrations and PHPUnit tests. |
| `frontend/` | React admin UI (Vite project); its built `dist/` is released into `source/static` (`make build-fe-release`) and served at `/` by the PHP static-file handler. |
| `clients/` | Client packages: `nodejs/` (library `pidgey-client`, owner `nodejs`), `cli/` (CLI `pidgey-cli`, owner `cli`), `python/` (Python library `pidgey-client` with its optional Django email backend, owner `python`), `scripts/` (shared check, integration and publish scripts, owner `infra`; checks: `checks.sh`, `pack_cli.sh`, `smoke_test.sh`, `test/release_scripts_test.sh`, `python_checks.sh`, `python_smoke_test.sh`, `test/python_release_scripts_test.sh`; Python release: `python_release_build.sh`, `python_release_publish.sh`, `python_release_lib.sh`, see [clients/python.md](clients/python.md#release-scripts); integration: `integration.sh` (Node) and `python_integration.sh` (Python); npm release: `release_pack.sh`, `release_publish.sh`, `release_lib.sh`, and `trust_setup.sh`, run by hand to set up npm trusted publishing; see [deployment/pipeline.md](deployment/pipeline.md#npm-publish-chain)). Files directly under `clients/` belong to `architect`. See [clients.md](clients.md). |
| `dockerfiles/` | Docker image definitions: `dev_pidgey-base/`, `dev_pidgey/`, `circleci_pidgey-base/` (CI image, built and pushed manually with `make build-ci-base && make push-ci-base`), `vite_pidgey-base/`, `vite_pidgey/` (frontend Node images), `mysql/`; `pidgey/` *(planned)*. |
| `docker_volumes/` | Host-side persistent data mounted into containers. Git-ignored except placeholders. |
| `dev/` | *(planned)* Development helpers: sample configuration, seed data, local-only scripts. |
| `scripts/` | Host-side / CI-only operational scripts. DB scripts live in `source/bin/`, since only `source/` ships in the image. Holds `check_openapi_breaking.sh`, the `/v1` OpenAPI breaking-change check run by `backend_checks` and `make openapi-diff`. Also holds `bump-version.sh` (version bump of the project and the clients: CLI, Node.js and Python) and `release.sh` (the release flow, see [deployment/operations.md](deployment/operations.md#release)), each with its sourced scripts in a folder of the same name. |
| `.circleci/` | CircleCI configuration (`config.yml`): `backend_checks`, `backend_tests` and `frontend_checks` on every branch and tag. |
| `.codacy.yml` | Codacy analysis configuration (`exclude_paths`). |
| `docker-compose.yml`, `Makefile` | Local orchestration and `make` targets (including `build-ci-base`/`push-ci-base` for the CI image). CI does not call `make`; its jobs run `composer` directly. |
| `.env` | Committed, development-only values (local MySQL credentials, DB/SMTP hosts) loaded by the compose services. Never holds real secrets. |
| `docs/agents/` | Agent documentation: area docs, guides, issues and plans. The area docs are indexed in `docs/agents/specs.md`. |
| `docs/README.md`, `docs/guides/` | Consumer-facing documentation: the index and one folder per guide ([`guides/pidgey-api/`](../guides/pidgey-api/README.md), for third-party client authors; [`guides/pidgey-nodejs/`](../guides/pidgey-nodejs/README.md), for users of the `pidgey-client` library; [`guides/pidgey-python/`](../guides/pidgey-python/README.md), for users of the Python `pidgey-client` package). |
| `.github/` | PR template, commit message templates and Copilot instructions. |
| `AGENTS.md` | Agent entry point (rules and documentation index). |
| `CLAUDE.md` | Points Claude Code to `AGENTS.md`. |
| `README.md` | Project intro, first-run setup and local test/lint commands. |
| `LICENSE` | Project license. |

## source/

| Subdirectory | Description |
|--------------|-------------|
| `lib/` | PSR-4 root for namespace `Pidgey\` (e.g. `Infra/Env.php`). |
| `public/` | Apache document root: only the `index.php` [front controller](request-handler/front-controller.md) and the `.htaccess`. |
| `static/` | The built frontend (`index.html` and `assets/`), git-ignored and outside the web root; served at `/` by `StaticFileHandler` (see [static files](request-handler/static-files.md)). |
| `bin/` | Thin PHP CLI entry points (`wait-for-db`, `create-db`, `drop-db`, `migrate`), exposed as `composer db:*` scripts; logic lives in `Pidgey\Infra`. |
| `migrations/` | Plain SQL migrations named `NNNN_description.sql`, exactly one statement per file. |
| `openapi/` | The committed OpenAPI 3.1 document of the `/v1` API (`v1.json`), served verbatim at `GET /v1/openapi.json` (see [api](api.md)). |
| `tests/unit/` | PHPUnit unit suite (no database, no network). |
| `tests/integration/` | PHPUnit integration suite (against dockerized MySQL and Mailpit), run against the `pidgey_test` database prepared by `composer db:prepare`. |
| `phpcs.xml`, `phpmd*.xml`, `phpunit.xml`, `phpdoc.dist.xml` | Lint, complexity, test and API-docs tool configuration, run via the `composer.json` scripts. |
| `tests/support/`, `tests/fixtures/` | Shared test helpers and static test data. |

## docker_volumes/

| Subdirectory | Description |
|--------------|-------------|
| `mysql_data/` | MySQL persistence. |
| `vendor/` | Composer vendor directory, kept out of the source tree. |
| `node_modules/` | Frontend Yarn dependencies, mounted into `frontend_dev`. |
| `configuration/` | *(planned)* Local env/config files. |
| `cache/` | *(planned)* Composer/Yarn caches. |

## docs/agents/

| Subdirectory / File | Description |
|---------------------|-------------|
| `specs.md` | Hub indexing the area docs. |
| `<area>.md`, `<area>/` | Area hubs and their detail files (overview, architecture, persistence, request-handler, docker, organizations, email, api, frontend, contributing, deployment). |
| `folder-structure.md`, `flow.md` | Guides. |
| `issues/` | Detailed issue files (`<issue_id>_<issue_name>.md`). |
| `plans/` | Implementation plans (`<issue_id>_<topic>/`). |
