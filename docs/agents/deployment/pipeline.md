# Pipeline

Describe the CircleCI workflow as defined in `.circleci/config.yml`: which jobs run,
when, in which order, with which secrets, and how they reach the host.

The workflow is `main`. Every job is in it; filters decide which jobs run for a branch or a
tag. Besides the checks, it holds three release chains: the [deploy chain](#deploy-chain) of the
application, the [npm publish chain](#npm-publish-chain) of the Node.js client packages and the
[PyPI publish chain](#pypi-publish-chain) of the Python client.

## Check jobs

These run on **every branch and every tag** (`tags: only: /.*/`).

| Job | Image | What it does |
| --- | --- | --- |
| `backend_checks` | `darthjee/circleci_pidgey-base` | `composer lint`, then the `OpenAPI breaking-change check` step: `scripts/check_openapi_breaking.sh` compares `source/openapi/v1.json` against its version at the merge-base with `main` (`oasdiff breaking --fail-on ERR`), see [`/v1` is additive-only](../api/endpoints/openapi.md#v1-is-additive-only). The job holds no context. |
| `backend_tests` | `darthjee/circleci_pidgey-base` (which ships the Mailpit binary), plus a `mysql:9` service container | Starts the three test Mailpit instances on `localhost` and waits for them, then `composer db:prepare`, `composer coverage`, then a partial Codacy coverage upload. |
| `frontend_checks` | `darthjee/circleci_node` | `yarn install --frozen-lockfile`, `npm run lint`, `npm run coverage`, then a partial Codacy coverage upload. |
| `clients_checks` | A matrix over two Node.js images: `cimg/node:22.12.0` (the floor of `engines`) and `darthjee/circleci_node:0.2.1` (the current one) | `clients/scripts/checks.sh`, the same script as `make clients-checks`: for the packages `nodejs` and `cli`, the frozen install, `yarn lint`, `yarn typecheck`, `yarn coverage` (100 % threshold) and the pack file-list check, the committed-file lint for `cli`, then the pack smoke test once and the [release script tests](#release-script-tests). A step then asserts that the working tree is unchanged (`git status --porcelain` is empty). The instance on `darthjee/circleci_node:0.2.1` then does two partial Codacy coverage uploads (`clients/nodejs` and `clients/cli`); the floor instance does none. The job holds no context. See [clients.md](../clients.md#checks) and [clients/cli.md](../clients/cli.md). |
| `clients_python_checks` | A matrix over three Python images: `cimg/python:3.11.18` (the floor), `darthjee/circleci_django:0.2.0` (3.12, the house version) and `cimg/python:3.15.2` (the newest) | `clients/scripts/python_checks.sh`, the same script as `make clients-python-checks`: for `clients/python/`, `poetry check --lock`, `poetry sync`, `ruff format --check`, `ruff check`, `mypy`, the unit tests with a 100 % coverage threshold and the LCOV report. A step then asserts that the working tree is unchanged (`git status --porcelain` is empty). Only the 3.12 instance then does one partial Codacy coverage upload (`clients/python`). The job holds no context. |
| `clients_integration` | A machine executor (`ubuntu-2404`), not a Docker one: the stack is booted with `docker compose` | Requires `clients_checks` and `clients_python_checks`. Builds the dev base image from `dockerfiles/dev_pidgey-base` (`make build-base`; `darthjee/dev_pidgey-base` is not published to Docker Hub and the job has no registry credentials), builds the dev image on top of it (`docker compose build base_build`), creating `docker_volumes/clients_python_venv` and `docker_volumes/clients_python_poetry_cache` (with the other bind-mounted volumes) before the stack is booted, then runs `make clients-integration`, the same command as locally: it starts `mysql` and `mailpit-plain`, prepares the `pidgey_integration` database, starts `integration_app`, and runs `clients/scripts/integration.sh` (seed through the admin API, then `yarn test:integration` in `clients/nodejs` and `clients/cli`) and, against the same stack, `clients/scripts/python_integration.sh` in the `clients_python` service (`poetry sync`, then `pytest tests/integration` in `clients/python`, whose session fixture seeds its own organizations and tokens). A final step, `docker_volumes unchanged`, fails the job when `git status --porcelain -- docker_volumes` is not empty: it catches a Yarn run that deleted a tracked `.gitkeep` placeholder from a bind-mounted `node_modules` volume. The job holds no context and uploads no coverage; it does not feed `coverage_final` and the deploy jobs do not require it (the client [pack jobs](#npm-publish-chain) and [`python_release_build`](#pypi-publish-chain) do). See [clients.md](../clients.md#checks). |
| `coverage_final` | `darthjee/circleci_node` | Requires `backend_tests`, `frontend_checks`, `clients_checks` and `clients_python_checks`; sends the Codacy `final` call. |

### Database access in CI

`backend_tests` connects to MySQL as **root**: the `mysql` service sets
`MYSQL_ROOT_PASSWORD=root`, and the primary container sets `DB_HOST=mysql`, `DB_PORT=3306`,
`DB_NAME=pidgey_test`, `DB_USER=root`, `DB_PASSWORD=root` and `PHP_ENV=test`.

Why: CircleCI service containers cannot run the `initdb.d` grant script used locally (see
[docker/compose.md](../docker/compose.md)), and the tests create both `pidgey_test` and
`pidgey_runner_*_test` databases, which a restricted user could not do. The CI database is
throwaway, so root carries no risk.

### Email test instances

Rules: [email/testing.md](../email/testing.md#reaching-the-instances) (instances, ports, `TEST_MAILPIT_*`, TLS fixtures); [docker/compose.md](../docker/compose.md).

`backend_tests` runs the three test Mailpit instances as **background run steps** on
`localhost`, not as service containers. The `mailpit` binary (`v1.32.0`, the same tag as
compose) is baked into `darthjee/circleci_pidgey-base` from `0.0.4` on. Each step runs
`mailpit` with:

| Instance | Mode | Auth | SMTP bind | API bind |
| --- | --- | --- | --- | --- |
| plain | plain | none | `0.0.0.0:2025` | `0.0.0.0:9025` |
| STARTTLS | `MP_SMTP_REQUIRE_STARTTLS=true` | `MP_SMTP_AUTH=pidgey-test:pidgey-test-password` | `0.0.0.0:2587` | `0.0.0.0:9587` |
| SSL | `MP_SMTP_REQUIRE_TLS=true` (implicit TLS) | `MP_SMTP_AUTH=pidgey-test:pidgey-test-password` | `0.0.0.0:2465` | `0.0.0.0:9465` |

The two TLS instances set `MP_SMTP_TLS_CERT=tests/fixtures/tls/server.pem` and
`MP_SMTP_TLS_KEY=tests/fixtures/tls/server-key.pem`, relative to the flattened checkout
(the leaf's SAN includes `localhost`).

A `Wait for Mailpit` step then polls `http://localhost:<apiPort>/api/v1/info` for each
instance with `curl -fsS`, up to 30 seconds, and fails the job naming the instance that
never answered, before `composer db:prepare` runs.

Why not service containers: Mailpit reads the TLS certificate and key only from file paths,
and CircleCI service containers cannot mount files from the checkout.

The primary container's env sets:

| Key | Value |
| --- | --- |
| `TEST_MAILPIT_PLAIN` | `localhost:2025:9025` |
| `TEST_MAILPIT_STARTTLS` | `localhost:2587:9587` |
| `TEST_MAILPIT_SSL` | `localhost:2465:9465` |
| `SMTP_ALLOW_PRIVATE_HOSTS` | `true` |
| `SMTP_CA_FILE` | `tests/fixtures/tls/ca.pem` |
| `SMTP_ENCRYPTION_KEY` | a test-only key |

The `TEST_MAILPIT_*` keys (form `host:smtpPort:apiPort`) are read only by
`Pidgey\Tests\Support\Mailpit`; they are test-only, not deployment variables.

## Codacy

- `backend_tests` and `frontend_checks` each upload their coverage report
  (`coverage/clover.xml` and `coverage/lcov.info`) as a **partial** report, through the
  `upload_codacy_coverage` command. That command first rewrites the report's file paths to be
  repository-relative (`source/…`, `frontend/…`), because each job flattens its folder to the
  working directory's root.
- `clients_checks` uploads `clients/nodejs/coverage/lcov.info` and
  `clients/cli/coverage/lcov.info` the same way, with the prefixes `clients/nodejs` and
  `clients/cli`, but only from the instance on `darthjee/circleci_node:0.2.1`. Why: one
  partial report per package is enough, and the floor instance runs the same specs on the
  same code.
- `clients_python_checks` uploads `clients/python/coverage/lcov.info` the same way, with the
  prefix `clients/python`, but only from the instance on `darthjee/circleci_django:0.2.0`.
- `coverage_final` sends the Codacy `final` call once every partial report is in; it requires
  `backend_tests`, `frontend_checks`, `clients_checks` and `clients_python_checks` (every
  instance of both matrices).
- Both the partial uploads and the `final` call go through the `codacy_reporter` command, which
  downloads the reporter script with `curl --fail --retry` and retries the whole download and
  upload up to 3 times with a short backoff, so a transient network error (e.g. an HTTP/2
  framing error) does not fail the job; a persistent failure still fails it.
- Frontend coverage is therefore in Codacy, next to backend coverage (#75). This settles the
  open question of whether `frontend_checks` should upload it.
- The uploads use `CODACY_PROJECT_TOKEN`, a CircleCI **project** variable (see
  [variables.md](variables.md#where-they-live)); it is never committed.
- Static-analysis exclusions live in `.codacy.yml` at the repository root (`exclude_paths`):
  generated and third-party files (`source/vendor/**`, coverage, phpdoc and PHPUnit caches,
  `frontend/node_modules/**`, `**/yarn.lock`), `docs/**`, `docker_volumes/**` and
  `.claude/**`.

## Deploy chain

These run **only on semver tags**: the filter is `tags: only: /^\d+\.\d+\.\d+$/` with
`branches: ignore: /.*/`. A tag such as `1.2.3` deploys; `v1.2.3`, `1.2` or any branch push
does not.

| Job | Context | Requires | What it does |
| --- | --- | --- | --- |
| `build_backend` | None | `backend_checks`, `backend_tests`, `frontend_checks` | Renames `source/` to `backend/`, runs `composer install --no-dev --optimize-autoloader`, persists `backend/` to the workspace. |
| `build_frontend` | None | `backend_checks`, `backend_tests`, `frontend_checks` | Keeps only `frontend/`, runs `yarn install --frozen-lockfile` and `yarn build`, persists the output as `frontend-dist/`. |
| `upload_backend` | `pidgey-deploy` | `build_backend` | Attaches the workspace, runs `deploy_setup`, uploads `backend/` into the staging folder with the exclude list. |
| `upload_frontend` | `pidgey-deploy` | `build_frontend`, `upload_backend` | Attaches the workspace, runs `deploy_setup`, uploads `frontend-dist/` into the staging folder's `static/`. |
| `release` | `pidgey-deploy` | `upload_backend`, `upload_frontend` | Runs `deploy_setup`, links the shared `.env`, runs `bin/check-config` and `bin/migrate` in staging, swaps staging into live, then runs `cleanup` to remove stale staging folders. |

Order:

1. The three check jobs pass.
2. `build_backend` and `build_frontend` run in parallel.
3. `upload_backend` runs after `build_backend`.
4. `upload_frontend` runs after `build_frontend` **and** `upload_backend`, so the two uploads
   never write to the staging folder at the same time.
5. `release` runs after both uploads.

A tag on a red commit deploys nothing: every deploy job depends, directly or through other
jobs, on all three check jobs.

No production image is built: a release is identified by its git semver tag, and the host runs
the uploaded files. The deploy chain builds the UI and uploads it into `static/`
(the frontend delivery decision in
[frontend/build.md](../frontend/build.md#production-delivery)).

## npm publish chain

Publishes the client packages to the public npm registry. Each package is released by its own
tag, and its jobs run **only on that tag** (`branches: ignore: /.*/`):

| Package | Tag filter | Jobs |
| --- | --- | --- |
| `pidgey-client` (`clients/nodejs/`) | `/^pidgey-client-v\d+\.\d+\.\d+$/` | `pack_client`, `publish_client` |
| `pidgey-cli` (`clients/cli/`) | `/^pidgey-cli-v\d+\.\d+\.\d+$/` | `pack_cli`, `publish_cli` |

Neither filter matches the other, nor the deploy filter `/^\d+\.\d+\.\d+$/`, nor the
[Python client filter](#pypi-publish-chain): a client tag never deploys the backend, and a
deploy tag publishes nothing.

Publishing has two authentication modes, and each run uses exactly one, chosen from the
`pidgey-npm` context:

- **token mode**, when `NPM_TOKEN` is set in the context and not empty: the publish job
  authenticates with that npm token (see [Token mode](#token-mode));
- **OIDC mode**, when `NPM_TOKEN` is unset or empty: npm **trusted publishing**, where each
  publish job proves its identity to npm with a CircleCI ID token (see
  [ID token](#id-token) and [Trusted publisher](#trusted-publisher)). No npm secret is stored.

The maintainer switches modes by adding or removing `NPM_TOKEN` in the context (see
[operations.md](operations.md#set-up-token-publishing)); there is no other mode setting. In both
modes no human approves a publish: a release is "merge the release PR, push the tag". Token
mode can also publish the first version of a package, which OIDC cannot, since a trusted
publisher needs an existing package.

`pidgey-client@0.1.0` was
[published by hand](operations.md#publish-a-client-release-manually) on 2026-11-30, and
`pidgey-cli` was not on npm on that date. No real release has gone through this chain yet (see
[known-gaps.md](known-gaps.md#npm-publishing-from-ci-not-exercised-yet)).

| Job | Context | Requires | What it does |
| --- | --- | --- | --- |
| `pack_client` / `pack_cli` | None | `backend_checks`, `backend_tests`, `frontend_checks`, `clients_checks` and `clients_python_checks` (every instance of both matrices), `clients_integration` | `clients/scripts/release_pack.sh "$CIRCLE_TAG" release`, then persists `release/` (the tarball) to the workspace. |
| `publish_client` / `publish_cli` | `pidgey-npm` | Its pack job | Checks out the repository (the scripts and the package sources come from git), attaches the workspace at `/tmp/workspace`, fails unless it holds exactly one `release/*.tgz`, then runs `clients/scripts/release_publish.sh "$CIRCLE_TAG" <tarball>`. |

The four workflow entries use two job definitions, `pack_package` and `publish_package`, on
the executor `client-release`: `cimg/node:24.22.3`, pinned by its multi-arch index digest in
`.circleci/config.yml`, with npm 11.19.1.

Why this image:

- trusted publishing needs npm 11.5.1 or later and Node.js 22.14.0 or later, and no Node.js
  22 release bundles npm 11 (nodejs.org `dist/index.json`, read 2026-11-30: 22.12.0 ships npm
  10.9.0, 22.23.5 ships npm 10.9.9, 24.11.0 ships npm 11.6.1, 24.22.3 ships npm 11.19.1);
- both jobs share it, so the [byte comparison](#publish-script) holds and the publish job
  installs nothing. Rejected: installing npm 11 in the jobs, which would install code in the
  job that can publish; and packing on one Node.js while publishing on another, since two npm
  majors may pack different bytes;
- it is **not** the floor of the packages' `engines` (`>=22.12.0`). The floor stays tested by
  the `cimg/node:22.12.0` instance of [`clients_checks`](#check-jobs).

### Pack script

`release_pack.sh <tag> <out_dir>` fails unless, in order:

1. the tag is `pidgey-client-vX.Y.Z` or `pidgey-cli-vX.Y.Z`;
2. the tag version equals `version` in the package's `package.json`;
3. the package's `CHANGELOG.md` has a heading `## X.Y.Z` (optionally followed by a date);
4. `yarn install --frozen-lockfile --ignore-scripts` succeeds, and for the library
   `yarn build:types` (the `.d.ts` files of `dist/`);
5. the package packs to `<out_dir>/<name>-<version>.tgz` (the CLI through `pack_cli.sh`, so
   its dependency on the library is `^<library version>`);
6. the file list of that tarball equals the package's `pack-files.txt`.

It prints the tarball path.

### Publish script

`release_publish.sh [--dry-run] <tag> <tarball>` does not trust the tarball, which was built
in a job that runs third-party code. npm is never given it, and nothing is decided from its
`package.json`. A real publish first picks its [mode](#npm-publish-chain) and logs it, on
stderr, as `Publishing with NPM_TOKEN` or `Publishing with OIDC trusted publishing` (never the
token). Then the script:

1. takes the package and version from the **tag**, and checks them against the `package.json`
   of the checkout;
2. packs a **reference** tarball from the checkout, the same way as the pack script. The only
   content taken from the received tarball is the library's `dist/`, from a private copy that
   may hold regular files only;
3. fails unless the reference's file list equals `pack-files.txt` and the reference is
   **byte-identical** to the received tarball;
4. ends as a **no-op success** if `npm view <name>@<version>` already answers. Any npm error
   other than "not found" fails the job;
5. for the CLI, polls npm for the library floor (the `^X.Y.Z` it depends on) every 10 s for
   up to 5 minutes;
6. in OIDC mode only, fetches a CircleCI OIDC **ID token** for npm (see [ID token](#id-token)).
   It fails when `circleci` is not on the `PATH`, when the command fails and when it prints
   nothing. Token mode does not call `circleci`;
7. publishes the reference (the same bytes) with
   `npm publish <tarball> --access public --ignore-scripts`, without `--provenance` (see
   [known-gaps.md](known-gaps.md#npm-packages-published-without-provenance)), with the
   credential of its mode. A failure ends the job with a hint for that mode: in token mode, to
   check that `NPM_TOKEN` is valid, not expired, read-write on the package, allowed to bypass
   2FA, and that the package's publishing access allows tokens; in OIDC mode, to check the
   package's trusted publisher. There is no retry, and no fallback to the other mode;
8. polls every 10 s, for up to 5 minutes, until npm serves the new version.

The ID token is fetched after every check and wait, so a long wait for the library cannot
expire it. A rerun of a job whose publish already succeeded stops at step 4 and uses no
credential, in either mode.

The byte comparison needs `npm pack` to give the same bytes in both jobs, so both run on the
same executor and both pack from a staging copy with normalized file modes. A difference fails
the publish; nothing is published.

In both modes the `npm publish` command gets its own npm user configuration and an **empty**
global one (two files in the work directory, since npm refuses to load one twice), so no
credential stored in a user or global npmrc on the executor is read. npm still reads its builtin
npmrc and honours the `npm_config_*` environment variables.

### Token mode

The user npmrc of `npm publish` holds a single line, with a literal environment reference that
npm expands itself:

```
//registry.npmjs.org/:_authToken=${NPM_TOKEN}
```

The token value is never written to a file or printed, and no release script enables shell
tracing. `npm publish` runs with `NPM_TOKEN` and without `NPM_ID_TOKEN`. `NPM_TOKEN` stays in
the environment of the script's other npm calls (`npm pack`, `npm view`), which do not use it.
An expired or under-scoped token, or one that needs a one-time password (2FA without bypass),
fails the publish with `E401`, `E403`, `EOTP` or `ENEEDAUTH`.

### ID token

Used in OIDC mode only.

The script gets it with
`circleci run oidc get --claims '{"aud":"npm:registry.npmjs.org"}'`, keeps it in a shell
variable that is not exported, passes it as `NPM_ID_TOKEN` in the environment of the
`npm publish` command only, and unsets it afterwards. It is never printed or written to a
file, and no release script enables shell tracing. In this mode the user npmrc of that command
is empty too, so no stored credential can stand in for the token exchange, and the command runs
without `NPM_TOKEN`, even an empty one.

Inside `npm publish`, npm exchanges the ID token for a short-lived token for that one package.
A rejected exchange is not an error by itself: npm logs it at `verbose` level only, and the
publish then fails with a generic authentication error (`E401`, `E403` or `ENEEDAUTH`); this
is why the script adds its hint (npm 11.17 `lib/utils/oidc.js`, read 2026-11-30). The
`CIRCLE_OIDC_TOKEN` that context jobs get by default has another audience, and npm does not
read it.

Never request a V3 token (`--v3`): it lacks the `vcs-origin` and `pipeline-definition-id`
claims ([CircleCI OIDC tokens](https://circleci.com/docs/guides/permissions-authentication/openid-connect-tokens/),
read 2026-11-30).

### Dry run

`--dry-run` runs the same path without publishing: the same checks, comparison and
"already published" no-op; the CLI floor is checked once and a missing floor is only a
warning; no mode is picked and no credential is used: `npm publish --dry-run` runs with no ID
token, so `circleci` is not needed, and `NPM_TOKEN` is not read; there is no wait for npm. CI never passes it. See
[operations.md](operations.md#dry-run-a-client-release-locally).

### Release script tests

`clients/scripts/test/release_scripts_test.sh` tests `release_publish.sh` and
`trust_setup.sh` against stand-in `npm` and `circleci` executables: nothing is published or
configured. It covers both publish modes: in token mode, that `circleci` is not called, that the
npmrc given to `npm publish` holds the `${NPM_TOKEN}` reference and not the value, and that no ID
token is passed; that an empty `NPM_TOKEN` selects OIDC mode and that `NPM_TOKEN` never reaches
npm in OIDC mode; each mode's failure hint; and that the token value never appears in the
output. `clients/scripts/checks.sh` runs it last, so
[`clients_checks`](#check-jobs) and `make clients-checks` cover it. It packs both packages with
`release_pack.sh`, so the checks also fail when a package's `CHANGELOG.md` has no heading for
the version in its `package.json`.

### Trusted publisher

Used in OIDC mode only. Each package's trusted publisher on npm is what accepts the ID token.
It is configured by hand
with `clients/scripts/trust_setup.sh` (see
[operations.md](operations.md#set-up-trusted-publishing)), the same way for both packages:

| Setting | Value |
| --- | --- |
| Organization ID, project ID, pipeline definition ID | The identifiers of the CircleCI organization, project and pipeline definition. |
| VCS origin | `github.com/darthjee/pidgey`: the repository URL without its scheme, as in the token's `vcs-origin` claim. |
| Context ID | The `pidgey-npm` context, and no other. |
| Allowed action | `--allow-publish`; the script never passes `--allow-stage-publish`. |

- The context ID is **mandatory**. The pack job runs third-party code and has no context;
  without this restriction any job of the project could get a token that matches.
- The publisher does not match the commit, branch or tag (see
  [known-gaps.md](known-gaps.md#client-tags-are-not-protected)).
- npm does not check the configuration when it is saved: a wrong value shows only when a
  publish fails.
- npm rejects a token from an SSH rerun.
- A new configuration must complete its first publish within 2 days, or it expires.
- `npm stage publish` cannot be switched off: npm allows it on every configuration created
  after 2026-09-03, so a matching job could also stage a version. A staged version is not
  published until a person approves it with 2FA.
- npm's pages disagree on how many publishers a package may have: the website page says up to
  10, the `npm trust` command page says one. The setup script refuses a package that already
  has one.

Read on 2026-11-30 in [trusted publishers](https://docs.npmjs.com/trusted-publishers) (edited
2026-10-06), [`npm trust`](https://docs.npmjs.com/cli/v11/commands/npm-trust) (edited
2026-06-02) and CircleCI's
[deploy to the npm registry](https://circleci.com/docs/guides/deploy/deploy-to-npm-registry/).

## PyPI publish chain

Publishes the Python client (`pidgey-client`, `clients/python/`) to TestPyPI and then to PyPI.
Its jobs run **only on its own tag** (`branches: ignore: /.*/`):

| Package | Tag filter | Jobs |
| --- | --- | --- |
| `pidgey-client` (`clients/python/`) | `/^pidgey-client-python-v\d+\.\d+\.\d+$/` | `python_release_build`, `python_publish_testpypi`, `python_publish_pypi` |

The filter (the `python_client_tags` anchor) matches neither the [npm filters](#npm-publish-chain)
nor the deploy filter. No tag of this form has been pushed yet: only the yanked `0.0.0` name
placeholder is on PyPI, and the first release is #355 (see
[known-gaps.md](known-gaps.md#pypi-publishing-from-ci-not-exercised-yet)).

There is one mode only: a project-scoped API token per index, since PyPI Trusted Publishing does
not support CircleCI
([publish mechanism](../clients/python.md#publish-mechanism)). No human approves a publish: a
release is "merge the release PR, push the tag".

| Job | Context | Requires | What it does |
| --- | --- | --- | --- |
| `python_release_build` | None | `backend_checks`, `backend_tests`, `frontend_checks`, `clients_checks` and `clients_python_checks` (every instance of both matrices), `clients_integration` | `poetry sync --with release`, then `clients/scripts/python_release_build.sh "$CIRCLE_TAG" release`, then persists `release/` (the wheel and the sdist) to the workspace. |
| `python_publish_testpypi` | `pidgey-testpypi` | `python_release_build` | Checks out the repository, attaches the workspace at `/tmp/workspace` (outside the checkout), runs `poetry sync --only release`, unsets `PYPI_API_TOKEN` in the publish step (so a project-level PyPI token does not conflict; see the next row for the other direction), then runs `clients/scripts/python_release_publish.sh --index testpypi "$CIRCLE_TAG" /tmp/workspace/release`. |
| `python_publish_pypi` | `pidgey-pypi` | `python_publish_testpypi` | The same with `--index pypi`, unsetting `TESTPYPI_API_TOKEN` instead (so a project-level TestPyPI token does not conflict). |

The two publish entries use one job definition, `python_publish`, with an `index` parameter
(`testpypi` or `pypi`), so both indexes run identical steps. PyPI is published only after
TestPyPI succeeded, on every release.

**How the scripts are run.** Each job installs with Poetry and then runs the script with the
virtualenv's `bin` on `PATH`, not through `poetry run`, so that nothing depends on how Poetry
starts the script. No job restores a cache or a virtualenv written by another job. The publish
jobs set `no_output_timeout: 20m`, above the script's two 300 s waits.

### Release executor

All three jobs run on the executor `python-release`: the house image
`darthjee/circleci_django:0.2.0`, pinned by its multi-arch index digest in
`.circleci/config.yml`, as the `circleci` user (Python 3.12, Poetry 2.5.1; decided in #285, see
[trigger and job chain](../clients/python.md#trigger-and-job-chain)).

- One shared executor is what makes the [byte check](#python-publish-script) meaningful:
  `poetry build` uses the `poetry-core` bundled with the image's Poetry.
- The image must keep providing Poetry 2, Python, `git` and `curl`, and its Poetry must bundle a
  `poetry-core` within `>=2.0,<3`. Outside that range `poetry build` does an isolated build, which
  fetches an unlocked `poetry-core` inside the job that holds the token. The lock pins
  `poetry-core` 2.5.0 for the smoke check, but nothing enforces that it matches the bundled one.
- Rejected: a stock `cimg/python` image, a second toolchain to track.
- A bump of the house image changes, in the same PR, the executor's tag and digest, the
  `darthjee/circleci_django` entry of the [`clients_python_checks`](#check-jobs) matrix (not
  pinned by digest) and that job's condition for the coverage upload. A re-pushed `0.2.0` could
  make the unpinned matrix entry drift from the pinned release image.

### Python build script

`python_release_build.sh <tag> <out_dir>` fails unless the tag is `pidgey-client-python-vX.Y.Z`,
its version equals the one in `pyproject.toml`, `CHANGELOG.md` has a `## X.Y.Z` heading, the
built wheel and sdist pass `twine check --strict` and hold exactly the files of
`wheel-files.txt` and `sdist-files.txt`, and the build smoke check passes. The build sets
`SOURCE_DATE_EPOCH` to the `HEAD` commit time, so one commit always gives the same bytes. See
[clients/python.md](../clients/python.md#release-scripts).

### Python publish script

`python_release_publish.sh [--dry-run] --index testpypi|pypi <tag> <dist_dir>` does not trust
`<dist_dir>`, which comes from a job that ran third-party code. In order, it:

1. fails if the **other** index's token variable is set, even to an empty value, and (outside a
   dry run) if the selected one is unset or empty; then removes both from its environment,
   keeping the selected token in a shell variable that is not exported. The CI publish step
   first unsets the other index's variable (`PYPI_API_TOKEN` for TestPyPI,
   `TESTPYPI_API_TOKEN` for PyPI), so a token configured at project level does not make the
   script fail;
2. checks the tag version against `pyproject.toml`, and that `<dist_dir>` holds exactly the
   wheel and the sdist;
3. **byte check:** builds the checkout again and fails, publishing nothing, unless both files are
   byte-identical to the received ones;
4. asks the index which files of the version it serves. **All served** with matching digests: a
   success with nothing uploaded. **Some missing:** those are uploaded, which is how a rerun
   completes a partial upload. A different digest, or a served file that was not built, fails the
   job (see the [partial-upload rule](../clients/python.md#partial-upload-rule));
5. uploads with `twine upload --skip-existing`, the token reaching that command only, as
   `TWINE_PASSWORD`;
6. polls every 10 s, for up to 300 s, until the index serves every file;
7. on TestPyPI only, installs that exact wheel (pinned by `sha256`) from TestPyPI into a clean
   virtualenv and imports `pidgey_client`. It also does so when everything was already served,
   so a rerun cannot skip the check.

`--dry-run` needs no token and ends before the upload. CI never passes it (see
[operations.md](operations.md#dry-run-a-python-client-release-locally)). The scripts are tested
by `clients/scripts/test/python_release_scripts_test.sh`, which
[`clients_python_checks`](#check-jobs) runs.

### What holds the token

The context variable is in the environment of **every step** of a publish job, and the script's
own cleanup cannot erase it from the environment the step was started with
(`/proc/<pid>/environ`). So a publish job runs as little as possible:

- the steps are the checkout, the workspace attach, the Poetry install and the script;
- the only third-party code it installs is the locked `release` group (`twine` and its
  dependencies, hashes in `poetry.lock`), from wheels only
  (`POETRY_INSTALLER_ONLY_BINARY=:all:`), so none of it runs a build step. It does run when
  `twine` runs;
- `poetry sync --only release` also installs the project itself, the repository's own code, with
  the image's `poetry-core`;
- the build job, which installs the development group, has no context;
- the scripts run with the virtualenv's `bin` on `PATH`, not through `poetry run`: the script's
  `unset` of a token does not erase it from the environment it was started with, so no `poetry`
  process is left as one more holder.

The publish jobs have no `serial-group`: each version has its own file names, and two runs for
one version are covered by the partial-upload rule and `--skip-existing`.

## Build jobs and context jobs

- **Build jobs** (`build_backend`, `build_frontend`, `pack_client`, `pack_cli`,
  `python_release_build`) have **no context**. Apart from the Python publish jobs below, they are
  the only release jobs that install third-party code (Composer, Yarn and Poetry packages). The
  deploy build jobs run their scripts and plugins; the pack jobs install with
  `--ignore-scripts`.
- **Deploy context jobs** (`upload_backend`, `upload_frontend`, `release`) use the
  `pidgey-deploy` context, which holds every deploy variable (see
  [variables.md](variables.md)). They install and build nothing; they only run
  `deploy_frontend.sh` actions on files already built.
- **npm publish jobs** (`publish_client`, `publish_cli`) use the `pidgey-npm` context, which
  holds either no variable (OIDC mode) or `NPM_TOKEN` (token mode). They install nothing and run
  no package lifecycle script; they run the committed release scripts and the tools of the image.
- **Python publish jobs** (`python_publish_testpypi`, `python_publish_pypi`) each use the context
  of their own index, which holds one PyPI token. Each publish step unsets any ambient token of
  the other index before invoking the script, so a project-level token does not conflict with
  the selected one. Unlike the npm jobs these jobs install third-party code, the locked
  `twine` and its dependencies (see [What holds the token](#what-holds-the-token)).

Why: third-party code never runs next to the deploy key, or in a job that can publish to npm,
and the only third-party code next to a PyPI token is the locked uploader.
A compromised dependency in a build job finds no secret to read; at worst it alters the release
content, which is the same risk any dependency carries at runtime. For the npm packages that is
narrower still, since the publish job rebuilds the tarball from the checkout (see
[Publish script](#publish-script); the exception is in
[known-gaps.md](known-gaps.md#npm-type-declarations-are-not-verified-at-publish)). Builds hand
their output to the context jobs as plain files, through the CircleCI workspace
(`persist_to_workspace` / `attach_workspace`). Because the deploy build jobs hold no secret,
Composer's `--no-scripts --no-plugins` (and their Yarn equivalents) are not needed there.

## Context restriction

Attaching the context in `config.yml` alone would let any branch that edits the config
reach the deploy variables. The `pidgey-deploy` context is therefore restricted in the
CircleCI organization settings with an expression restriction:

```
pipeline.git.tag =~ "^[0-9]+\.[0-9]+\.[0-9]+$"
```

Only pipelines on semver tags get the context; any other pipeline that attaches it gets an
unauthorized error and no variables. There is no security group on top of it: security
groups are not available on the CircleCI free plan. "Pass secrets to builds from forked pull
requests" stays off (see [variables.md](variables.md#where-they-live)).

Why: the restriction is enforced by CircleCI, outside the repository, so no change to
`config.yml` can lift it. Together with the tag filter, only someone who can push a semver tag
can reach the deploy key (see [Who can deploy](#who-can-deploy)).

The `pidgey-npm` context is a separate context, so the deploy key and the right to publish are
never reachable from the same job. It holds no variable, or only `NPM_TOKEN` (see
[variables.md](variables.md#npm-context)). It is the publish gate in both modes: in OIDC mode
each [trusted publisher](#trusted-publisher) accepts only jobs that use it, and in token mode
only jobs that get it receive the token; the pack jobs, which run third-party code, never do. It
takes two restrictions (see [operations.md](operations.md#set-up-trusted-publishing)):

- a **project restriction** to the Pidgey project. Without one, every project of the CircleCI
  organization can use a context;
- an **expression restriction**:

  ```
  pipeline.git.tag =~ "^pidgey-(client|cli)-v[0-9]+\.[0-9]+\.[0-9]+$" and not job.ssh.enabled
  ```

  Only pipelines on client release tags get the context, and an SSH rerun of a publish job
  does not. The CircleCI documentation lists `matches /…/` as its regular-expression operator
  and does not list `=~`; if the settings reject the expression, write the same pattern with
  `matches`. A false expression fails closed: the job does not get the context. An expression
  that was never saved restricts nothing, and since the context is empty no publish would show
  it, so check that both restrictions are listed on the context page.

The two PyPI contexts, `pidgey-testpypi` and `pidgey-pypi`, are separate from each other and
from the others, and the committed `config.yml` attaches one of them per publish job. CircleCI
does not enforce that: both have the same restrictions, so the configuration of a tagged commit
could attach both to one job. Each holds one token (see
[variables.md](variables.md#pypi-contexts)) and takes the same two kinds of restriction, set by
the maintainer with the first release (#355, see
[operations.md](operations.md#set-up-pypi-publishing)):

- a **project restriction** to the Pidgey project;
- an **expression restriction**:

  ```
  pipeline.git.tag =~ "^pidgey-client-python-v[0-9]+\.[0-9]+\.[0-9]+$" and not job.ssh.enabled
  ```

  Only pipelines on Python client release tags get the context, and an SSH rerun, which would
  give a shell with the token, does not.

They are also meant to be restricted to the maintainer. A security group would do that, but security
groups are not available on the CircleCI free plan, so it rests on who can push a release tag
(see [Who can publish](#who-can-publish)).

## Serial group

The three deploy context jobs share

```yaml
serial-group: << pipeline.project.slug >>/pidgey-deploy
```

so deploys run one at a time. Pushing or rerunning an older tag deploys that older code only
when no migration was applied after it; otherwise `bin/migrate` stops before the swap (see
[operations.md](operations.md#rerun-a-failed-workflow)).

The two publish jobs share their own group,

```yaml
serial-group: << pipeline.project.slug >>/pidgey-npm
```

so publishes run one at a time.

In both groups, CircleCI starts jobs in the order they join the queue, but **skips** a job
that tries to join a busy group with a lower pipeline number than the job waiting or running.
For the npm group this matters when both packages are released: `publish_cli` holds the group
while it waits for the library. Release the library first and push the CLI tag only after
`publish_client` succeeded (see [operations.md](operations.md#release-a-client-package) and
[known-gaps.md](known-gaps.md#releasing-both-clients-at-once)).

## `deploy_setup`

Every context job starts with the `deploy_setup` command:

1. **`SSH_KNOWN_HOSTS` guard:** fails the job when `SSH_KNOWN_HOSTS` is unset or empty.
   Without it the deploy script would fall back to `StrictHostKeyChecking=no`, and a machine
   impersonating the host would receive the release and run the deploy commands. Its value comes from a
   verified `ssh-keyscan` (see [variables.md](variables.md#ssh_known_hosts-format)).
2. **`deploy_frontend.sh generate_key_file`:** writes `SSH_PRIVATE_KEY` to `~/ssh_key` and
   `SSH_KNOWN_HOSTS` to `~/ssh_known_hosts` (both mode `600`), turning each literal `\n`
   into a newline (see [variables.md](variables.md)). Every later SSH and rsync call uses
   these files with `StrictHostKeyChecking=yes`.

## Deploy script

The context jobs use `deploy_frontend.sh` from `darthjee/scripts:0.12.0`. The version comes
from the `SCRIPTS_VERSION` build argument of `dockerfiles/circleci_pidgey-base/Dockerfile`,
which copies the script to `/usr/local/sbin/`; bumping the script means bumping that argument
and rebuilding the CI image.

Each workflow uploads into its own staging folder,
`${SSH_REMOTE_TEMP_DIR}-${CIRCLE_WORKFLOW_WORKSPACE_ID}` (see [server.md](server.md)).

Actions used:

| Action | Job | Inputs | What it does |
| --- | --- | --- | --- |
| `generate_key_file` | every context job | `SSH_PRIVATE_KEY`, `SSH_KNOWN_HOSTS` | Writes the key and known-hosts files (see above). |
| `upload` | `upload_backend` | `SOURCE=/tmp/workspace/backend/`, `EXCLUDE_FROM=.circleci/backend-exclude.txt` | Creates the staging folder and rsyncs `SOURCE` into it, skipping the excluded paths. |
| `upload` | `upload_frontend` | `SOURCE=/tmp/workspace/frontend-dist/`, `DEPLOY_PATH=static/` | Rsyncs the built UI into staging's `static/`. |
| `link` | `release` | `SOURCE="$REMOTE_HOME/$SHARED_DIR/.env"`, `DEPLOY_PATH=config/.env` | Runs `mkdir -p config` in staging (it already holds the route files) and adds a symlink `config/.env` → the shared `.env` (`ln -sfn`). |
| `run` | `release` | `COMMAND="$PHP_BIN bin/check-config"` | Runs the configuration checks inside staging. |
| `run` | `release` | `COMMAND="$PHP_BIN bin/migrate"` | Applies pending migrations inside staging. |
| `release` | `release` | none | Checks that staging exists, moves live aside to `<live>_old_<timestamp>`, moves staging to live, removes the old folder. |
| `cleanup` | `release` | none (uses the SSH settings, `SSH_REMOTE_TEMP_DIR` and `CIRCLE_WORKFLOW_WORKSPACE_ID`) | Removes other `${SSH_REMOTE_TEMP_DIR}-*` staging folders older than one day (the default `CLEANUP_MAX_AGE_MINUTES=1440`, which Pidgey does not override). The current workflow's folder and younger folders, which may belong to a deploy in progress, are kept. |

`upload_backend` checks out the repository only to read the exclude list; the files it
uploads come from the workspace.

**Migrations on deploy:** `bin/check-config` and `bin/migrate` run in staging, before the
swap. Why: new code never serves an old schema, and a missing `.env` setting or a failed
migration stops the deploy with the live release untouched instead of causing a site-wide
`500` after the swap (see [operations.md](operations.md#failure-before-the-swap)).

**Cleanup:** the `release` job ends with a `Cleanup` step (`deploy_frontend.sh cleanup`), run
after the swap. It is a plain step: if it fails, the job and the workflow fail even though the
new release is already live, so leftover folders get noticed. Fall back to removing them by
hand (see [operations.md](operations.md#removing-stale-staging-folders)).

## Exclude list

`.circleci/backend-exclude.txt` is passed to rsync as `--exclude-from`. It keeps out of the
release:

- `tests/` and `coverage/`;
- lint, phpdoc and PHPUnit configuration and caches: `phpcs.xml`, `phpcs/`, `phpmd*.xml`,
  `phpdoc.dist.xml`, `phpdoc/`, `.phpdoc/`, `phpunit.xml`, `.phpunit.result.cache`,
  `.phpunit.cache`;
- any `.env*` file;
- `.git`.

Everything else under `source/` ships: `bin/`, `config/` (route files; the `release` job adds
the `.env` link), `lib/`, `migrations/`, `public/`, `vendor/`
(production dependencies only), `composer.json` and `composer.lock`. Next to `public/`, the
release also holds `static/`: the built frontend, uploaded by `upload_frontend`, not by
`upload_backend`. Only the live release's `public/` is web-reachable; `static/` is not, and its
files are served through `public/index.php` (see [server.md](server.md#web-directory)).

A new top-level path in `source/` ships too unless it is added to the exclude list. Rule: any
change that adds a top-level path to `source/` adds it, in the same change, either to
`.circleci/backend-exclude.txt` or to the shipped list above. Why: the list is an exclude
list, so anything forgotten reaches the host by default.

## Logs

- `bin/check-config` reports which check failed, never a value (see
  [architecture/configuration.md](../architecture/configuration.md#bincheck-config)).
- The deploy never prints the shared `.env` or any secret: the key files are written by
  `generate_key_file`, and the `.env` is linked on the host, never read by CI.

Why: CircleCI job output is visible to anyone with access to the project, and it is kept.

## Who can deploy

Anyone who can push a semver tag to the repository. Today that is only the owner, the sole
collaborator, so there is no GitHub tag ruleset.

Why this is enough: the deploy chain runs only on semver tags, every deploy job requires the
backend and frontend check jobs, and the `pidgey-deploy` context is available only to
semver-tag pipelines (see [Context restriction](#context-restriction)). Pushing a branch, or
editing `config.yml` on a branch, never reaches the host.

## Who can publish

Anyone who can get a CircleCI job running with the `pidgey-npm` context, which in practice is
anyone who can push a client release tag: today only the owner, the same access model as the
deploy. This includes any token, app or agent with push access to the repository. The pipeline
configuration comes from the tagged commit, and the tag may point at any commit, so the tag
push is the trust boundary (see
[known-gaps.md](known-gaps.md#client-tags-are-not-protected)). Pushing a branch never gets the
context.

The same holds for PyPI: whoever can push a `pidgey-client-python-v*` tag can get a job running
with `pidgey-testpypi` or `pidgey-pypi`. Those tokens are long-lived and work from anywhere until
revoked. Outside CI, publishing takes the PyPI account that owns the project, with 2FA (see
[operations.md](operations.md#publish-a-python-client-release-manually)).

CircleCI can also start a pipeline by hand (web app and API), so rights to trigger pipelines of
the project count too; how far they reach is
[not verified](known-gaps.md#client-tags-are-not-protected).

In OIDC mode CircleCI stores no npm credential, so a leaked CircleCI variable cannot publish,
and each package's publishing access may be set by hand to disallow tokens (see
[operations.md](operations.md#set-up-trusted-publishing)). In token mode `NPM_TOKEN` itself can
publish both packages until it is revoked or expires (see
[known-gaps.md](known-gaps.md#npm-token-mode-stores-a-long-lived-secret)). Outside CI, publishing takes the npm
account that owns the packages, with 2FA (see
[operations.md](operations.md#publish-a-client-release-manually)).
