# Python client (`pidgey-client`)

The Python library for Pidgey's `/v1` API, the package `pidgey-client` (imported as
`pidgey_client`), in `clients/python/`. It covers `POST /v1/messages` only and ships an optional
Django email backend. Its first consumer is Majora's Django backend, which sends email with
`django.core.mail.send_mail` and can switch to Pidgey with settings only.

**Status: built, not released.** The library with its retries, the Django backend, the
[integration tests](#integration-tests), the [release scripts](#release-scripts), the
`CHANGELOG.md`, the offline build smoke check and the CircleCI [release jobs](#release-jobs) are
built. The package is at version `0.1.0`, but **`0.1.0` is on neither PyPI nor TestPyPI**: the
release PR (#355) is merged, no `pidgey-client-python-v*` tag has been pushed, the release jobs
have never run, and both indexes serve only the `0.0.0` name placeholder (yanked on PyPI). What
is left to publish it is in [First release](#first-release-010).

The usage is in the [Python client guide](../../guides/pidgey-python/README.md);
`clients/python/README.md`, the PyPI long description, holds only the installation, one example
and a link to that guide.

| File | Content |
| --- | --- |
| This file | Stack, modules, deviations from the Node client, versioning, checks, package contents, releases, integration tests, commands. |
| [python-library.md](python-library.md) | The library's behaviour: options, `send`, request headers, timeouts, cleartext rule and TLS, types, errors, failure classification, retries, token secrecy, connections, response cap. |
| [python-django.md](python-django.md) | The Django email backend: packaging, settings, message mapping, sending, logging, shared client and token hygiene. |

## Scope

The shared scope and non-goals of the clients are in [clients.md](../clients.md#scope). Specific
to Python:

- **No command-line client:** [`pidgey-cli`](cli.md) already covers the command line.
- **No async API.** The client is synchronous, as Django's `send_mail` and gunicorn sync workers
  are. The HTTP layer is one internal module, so an async transport (for example
  `httpx.AsyncClient` behind a future extra) can be added without changing the sync API.
- **No backend change:** the client consumes the API as built.

## Stack

- **Location and names.** In this repository, so it shares `make tests`, `clients/scripts/` and
  the integration stack, which tests against the branch's own Pidgey (a separate repository was
  rejected). Distribution `pidgey-client`, the same name as the npm library, imported as
  `pidgey_client`; PyPI treats `pidgey-client`, `pidgey_client` and `pidgey.client` as one
  project. The PyPI name `pidgey` belongs to an unrelated library.
- **Python 3.11 or later, no upper bound** (`requires-python = ">=3.11"`); the classifiers list
  the tested versions only. 3.11 is Majora's constraint, and 3.10 is end-of-life. A cap on a
  library would propagate to every consumer under Poetry. The floor moves to the next minor at
  the latest when it reaches end of life (3.11: October 2027), provided the house images run it;
  a floor raise is [breaking](#versioning-and-breaking-changes).
- **Zero runtime dependencies.** The HTTP layer is the standard library's `http.client`, with
  `ssl` and `json`: it never follows redirects, separates connecting from writing and reading
  (which tells "not sent" from "possibly sent") and allows a deadline per attempt. Rejected:
  `urllib.request` (follows redirects, hides the failing phase, reads proxy variables silently),
  `requests` and `httpx` (dependency trees every consumer would inherit; `httpx` stays the
  candidate for an async extra). Adding a runtime dependency is a recorded decision, and
  `security` is consulted before any dependency is added.
- **One extra, `django`** (`django>=5.2`). Every declared range has a floor only; a cap is added
  only for a version known to break the client.
- **Build and layout.** `poetry-core` (`>=2.0,<3`), PEP 621 `[project]` metadata, a `src/`
  layout with the tests outside it. A pure-Python wheel and an sdist. The package ships
  `py.typed`, so consumers get the types.
- **Development environment.** Poetry 2 with a committed `poetry.lock`, in the one-off
  `clients_python` compose service on the stock image `darthjee/django:0.2.0` (the house Python,
  3.12; Django itself comes from the lock). No image of its own. The virtualenv lives in a volume
  outside the project ([docker/volumes.md](../docker/volumes.md)).
- **Tools.** ruff (lint and format, `line-length = 100`, `target-version = "py311"`), mypy
  `--strict` targeting 3.11 over sources and tests, `django-stubs` without its mypy plugin (it
  needs a settings module), pytest and coverage.py. All configured in `pyproject.toml`; the tool
  versions are pinned exactly.

## Modules

In `clients/python/src/pidgey_client/`. The public names are the three exported by `__init__.py`
and the two exported by `django/__init__.py`.

| Module | Content |
| --- | --- |
| `__init__.py` | Exports `PidgeyClient`, `PidgeyError` and `__version__`. |
| `_version.py` | The `__version__` literal, kept equal to `pyproject.toml` by a test. |
| `_client.py` | `PidgeyClient` (constructor, `send` with its retry loop and deadlines, `close`, context manager), the `SendResult` type, the classification of failures and the building of `PidgeyError`. |
| `_options.py` | Validation of the options and of the `send` arguments, the `base_url` parsing, the cleartext rule and the JSON request body. |
| `_retry.py` | The retry decision and the backoff delay, as two pure functions mirroring `retry.js` of the Node.js client. |
| `_errors.py` | `PidgeyError`, the client-local codes and the clearing and redaction of the cause chain. |
| `_secret.py` | `_Secret`, the wrapper holding the token and its redaction forms. It is private, but `django/_settings.py` and `django/_cache.py` import it too. |
| `_pool.py` | The lock-protected, fork-safe pool of idle connections and the stale-connection check. |
| `_transport.py` | One attempt over `http.client`: connecting, the phases, the deadline and the response cap. It never raises `PidgeyError`. |
| `_types_v1.py` | `TypedDict` types generated from `source/openapi/v1.json`, committed and never edited by hand. |
| `django/__init__.py` | Exports `EmailBackend` and `UnsupportedMessageError`. Without Django, importing it raises `ImportError` with the install hint. `pidgey_client` never imports it. |
| `django/_settings.py` | The `PIDGEY_*` settings, the resolution of the keyword overrides and `_client_for`, which finds or builds the shared client and raises `ImproperlyConfigured`. |
| `django/_cache.py` | The process-wide, fork-safe LRU [cache of clients](python-django.md#shared-client) and `token_digest`. |
| `django/_mapping.py` | `UnsupportedMessageError`, `Send` (the arguments of one request) and `plan_batch`, which checks a whole batch and maps it to requests. |
| `django/_backend.py` | `EmailBackend`: sending, `fail_silently` and the logging. |

## Deviations from the Node client

Parity with the Node.js library ([nodejs.md](nodejs.md)) is the default. Adding, removing or
changing a deviation updates this table in the same PR, and a behaviour change meant for both
libraries is one PR.

| Node | Python | Why |
| --- | --- | --- |
| `camelCase`, milliseconds (`timeoutMs`, `retryDelayMs`) | `snake_case`, seconds (`timeout`, `retry_delay`) | Python naming; the standard library's timeouts are in seconds. |
| Options object | Keyword-only arguments | Python idiom; swapping `token` and `base_url` is impossible. |
| `send(message, { signal, idempotencyKey })` | `send(*, to, subject, text, html, integration, idempotency_key)` | Typed whitelist; there is no `AbortSignal`. |
| `ABORTED` code, `signal` | None; `KeyboardInterrupt` and friends propagate | Sync API, no cancellation primitive. |
| `VERSION` | `__version__` | Python convention. |
| Absent fields on the error | `None` | Python attributes are always defined. |
| Transport ambiguity from cause codes; timeout always ambiguous | [Phase rule](python-library.md#failure-classification); a connect timeout is not ambiguous | `http.client` exposes the phases. |
| `application` option, prefixed to `User-Agent` | No counterpart | Added to Node only (#404). |
| (none) | `close()` and context manager | Python resource idiom for kept connections. |
| No whole-call option (`AbortSignal.timeout()` instead) | `total_timeout` option, default `None` | No `AbortSignal` in sync Python. |
| JSON body as produced by `JSON.stringify` (UTF-8) | `ensure_ascii=False`, UTF-8 | Same wire size as Node. |
| No minimum token length; redacts the raw token | Token of at least 16 characters; redacts the raw, JSON-escaped and URL-encoded forms | Keeps the redaction from rewriting short substrings, and covers an echo inside JSON or a URL. |
| Pack check, `.d.ts` declarations | [Expected-file lists](#package-contents), generated `TypedDict` module | Python packaging and typing. |

## Versioning and breaking changes

The same rules as the Node packages ([clients.md](../clients.md#versioning)). The first real
release is `0.1.0`. On `0.x`, a breaking change bumps the **minor** and anything else bumps the
patch; moving to `1.0.0` is a later, explicit decision. Versions are plain `X.Y.Z`, with no pre-,
post- or dev-releases. The version is static in `[project] version`, independent of the npm
library and of the backend, and `__version__` in `_version.py` is kept equal to it by a test.
Bump with `scripts/bump-version.sh python-client [X.Y.Z]` rather than by hand
([what it updates](../clients.md#versioning)). The primary release path is
`scripts/release.sh --python-client [X.Y.Z]`, alone or with its other targets: it bumps the
version, takes it through a release PR and, once CI passes on `main`, pushes the
[release tag](#release-tag) and creates the GitHub release. Without a version, it takes the next
patch of the `pyproject.toml` one on `origin/main`
([procedure](../deployment/operations.md#release-the-python-client)).

| | Changes |
| --- | --- |
| Breaking | Removing or renaming a public name, a keyword argument or a `PidgeyError` field; changing a default (timeouts, retries, ambiguous retry); retrying more cases; changing an error code; changing a Django setting name or the backend's documented behaviour (`fail_silently`, the message mapping); raising the Python floor; adding a runtime dependency to the core; raising the extra's floor; renaming or removing an extra. |
| Not breaking | Adding an extra; moving the house or newest tested Python version; adding an optional keyword argument whose default keeps today's behaviour; a new client-local code. |

**Compatibility.** `/v1` is additive-only, so an existing client keeps working; a new request
field needs a client release. The `integration` selector needs
[Pidgey 0.7.0 or later](python-library.md#integration-selector). When the API gains a field (the
pending items of
[email/message-scope.md](../email/message-scope.md#pending-decisions-future-scope)), the Django
backend will map it natively instead of fanning out or refusing, which can be a visible change.

## Checks

`clients/scripts/python_checks.sh` is the single entry point of the checks. It takes no argument,
can be called from any working directory and runs, from `clients/python/`, stopping at the first
failure:

1. `poetry check --lock`, which fails on a stale `poetry.lock`;
2. `poetry sync`;
3. the ruff format check, then the ruff lint;
4. mypy in strict mode over the sources and the tests (the type annotations of the test functions
   are optional);
5. the unit tests with pytest under coverage, which must reach **100 %** of lines and branches
   (the [integration tests](#integration-tests) are not collected, but are linted and type-checked);
6. an LCOV report, written to `clients/python/coverage/lcov.info`;
7. the changelog heading: `clients/python/CHANGELOG.md` must have a `## X.Y.Z` heading (alone or
   followed by a space and more text) for the current `pyproject.toml` version, so a version bump
   adds its heading in the same change;
8. the build smoke check, `clients/scripts/python_smoke_test.sh`
   ([below](#build-smoke-check));
9. the [release script tests](#release-script-tests),
   `clients/scripts/test/python_release_scripts_test.sh`, offline;
10. the [status script tests](#release-script-tests),
    `clients/scripts/test/python_release_status_test.sh`, offline.

The checks publish nothing and need no git checkout. No source file is rewritten. The tools are
pinned by `poetry.lock` and configured in `clients/python/pyproject.toml`. Besides the lint, type,
test and coverage tools, the development dependencies are:

| Dependency | Use |
| --- | --- |
| `datamodel-code-generator` | Generates `_types_v1.py`; the contract test regenerates it and fails when the committed module differs. |
| `django` | The Django backend and its tests: `==5.2.20` below Python 3.12, `==6.1.4` from 3.12. |
| `django-stubs` | Types `pidgey_client.django` for mypy, without the mypy plugin: `==5.2.9` below Python 3.12, `==6.1.3` from 3.12. |
| `jsonschema` | The contract test validates request bodies and response fixtures against the OpenAPI document. |
| `poetry-core` | The build backend, within the `[build-system]` range: the smoke check builds a wheel from the sdist without build isolation, so with no package index. |
| `trustme` | Throwaway certificates for the TLS tests against the local server. |

Both `make clients-python-checks` (which `make tests` also runs) and the CircleCI job
`clients_python_checks` call this script:

- `make clients-python-checks` runs it in the `clients_python` compose service, on Python 3.12
  ([docker/compose.md](../docker/compose.md)).
- `clients_python_checks` runs it on Python 3.11, 3.12 and 3.15, then fails if the working tree
  changed. The Codacy coverage upload is done by the 3.12 job only.

### Build smoke check

It takes no argument, needs no network and no git checkout (nothing it builds is published) and
works in temporary folders. It builds the sdist and the wheel and checks:

- their members against the [expected-file lists](#package-contents);
- the wheel, installed offline **with** its dependencies into a clean virtualenv: any runtime
  dependency would fail the install. `pidgey_client` imports, `__version__` matches the installed
  metadata, `django` is not imported, and `import pidgey_client.django` raises `ImportError` with
  the install hint;
- the sdist: a wheel built from it offline has the same members as the built one, and installs and
  imports in a second clean virtualenv;
- the wheel metadata: the `django` extra declaring `django>=5.2`, and no unconditional
  dependency.

### Test approach

- **Real HTTP, never mocked.** The unit tests run against a scripted `ThreadingHTTPServer`
  (`tests/support/server.py`) on `127.0.0.1` with port `0`, which records every request; only a
  real socket proves redirects, timeouts, drips, drops and connection reuse. TLS cases use a
  `trustme` CA. No test calls a real external service.
- **Layout.** `tests/unit/` mirrors the package module by module and is the only default
  collection; `tests/integration/` is named explicitly by its runner.
- **Time.** The client calls `time.sleep` and `time.monotonic` through the `time` module, so tests
  spy on or fake them; per-attempt deadlines are tested in real time with sub-second values and
  upper bounds only. `pytest-timeout` caps each test at 10 s.
- **Coverage.** 100 % of lines and branches, unit run only. A `# pragma: no cover` carries its
  reason on the same line.
- **Django per Python version.** The development group pins Django 5.2 below Python 3.12 and 6.x
  from 3.12, so the floor job tests Majora's line and the others the newest Django.

### Python versions in CI

The matrix is the floor (3.11, `cimg/python`), the house version (3.12,
`darthjee/circleci_django`, the counterpart of the development image) and the newest stable
minor (3.15, `cimg/python`), pinned by exact tag. Integration tests and the coverage upload run
on the house version only. The newest tag moves to the next minor once `cimg/python` publishes
it, together with the classifiers. Every check job, `release_checks` included, has no context and
no publishing secret ([deployment/pipeline.md](../deployment/pipeline.md#check-jobs)).


## Package contents

The wheel and the sdist must hold exactly the files the committed lists name.
`clients/python/wheel-files.txt` and `clients/python/sdist-files.txt` hold one member path per
line, sorted with `LC_ALL=C sort`, with no blank lines. The paths are normalised, so a version bump
needs no list change:

- `pidgey_client-<version>` inside a path is written `pidgey_client-VERSION`
  (`pidgey_client-VERSION.dist-info/METADATA`);
- the sdist's leading `pidgey_client-<version>/` folder is stripped.

Both lists include the `py.typed` marker. The smoke check compares them, and so does the
[release build](#release-scripts); any file added or missing fails and prints the diff. Why: a
build configuration alone does not stop a file from slipping into a package unnoticed, such as a
secret or a test.

When the package legitimately gains or loses a file, regenerate both lists from `clients/python/`
and review the diff by hand. With no tooling on the host, run them in a shell of the service
(`docker compose run --rm clients_python bash`, then `cd clients/python`):

```sh
out="$(mktemp -d)" && poetry build -o "$out"
python3 -c 'import re,sys,zipfile; print("\n".join(re.sub(r"pidgey_client-\d+\.\d+\.\d+", "pidgey_client-VERSION", n) for n in zipfile.ZipFile(sys.argv[1]).namelist()))' "$out"/*.whl | LC_ALL=C sort > wheel-files.txt
python3 -c 'import re,sys,tarfile; print("\n".join(re.sub(r"pidgey_client-\d+\.\d+\.\d+", "pidgey_client-VERSION", n.split("/", 1)[1]) for n in tarfile.open(sys.argv[1]).getnames()))' "$out"/*.tar.gz | LC_ALL=C sort > sdist-files.txt
rm -rf "$out"
```

If an unexpected file appears, narrow the package contents instead of accepting it in the list.

## Releases

The reasons and rules of the release chain. The CircleCI side is described in
[deployment/pipeline.md](../deployment/pipeline.md#pypi-publish-chain) and the procedures in
[deployment/operations.md](../deployment/operations.md#release-the-python-client).

### Publish mechanism

Project-scoped PyPI **API tokens** used from CircleCI, one per index: `TESTPYPI_API_TOKEN` in the
context `pidgey-testpypi` and `PYPI_API_TOKEN` in `pidgey-pypi`
([variables](../deployment/variables.md#pypi-contexts)). Each context supplies its index's token.
Each publish step also unsets the other index's variable (`PYPI_API_TOKEN` for TestPyPI,
`TESTPYPI_API_TOKEN` for PyPI) before invoking the [publish script](#publishing), so a token
configured at project level does not make the release fail. The script still refuses to run when
it can see the other index's token. Every release goes to TestPyPI first and to PyPI only if that
succeeded. Nobody approves anything after the tag is pushed. There are no PEP 740 attestations
([known gap](../deployment/known-gaps.md#python-packages-published-without-attestations)).

Rejected: PyPI Trusted Publishing (it does not support CircleCI); a GitHub Actions publish
workflow (a second CI system, splitting the release gate); manual `twine` uploads for every
release (kept as the [emergency path](../deployment/operations.md#publish-a-python-client-release-manually));
a human approval job (the npm chain has none, and the context restriction is the gate).

### Release tag

`pidgey-client-python-vX.Y.Z`, filter `/^pidgey-client-python-v\d+\.\d+\.\d+$/`. It carries the
runtime because the npm library of the same name is released by `pidgey-client-vX.Y.Z`, and it
matches neither the npm nor the deploy filters. Each package is released on its own.

### Trigger and job chain

Three tag-only jobs: `python_release_build` (no context, after every check job), then
`python_publish_testpypi`, then `python_publish_pypi`
([jobs](../deployment/pipeline.md#pypi-publish-chain)).

- **Byte check.** The build job runs third-party code (the build backend) without a secret, while
  the publish jobs hold one. So each publish job rebuilds from the checkout, with the token
  removed from the environment, and requires byte-identical files.
- **One shared executor**, the digest-pinned house image
  ([release executor](../deployment/pipeline.md#release-executor)), which keeps that comparison
  meaningful. It must keep providing Poetry 2, Python, `git` and `curl`.
- **Build tools of the rebuild.** `poetry build` uses the `poetry-core` bundled with the image's
  Poetry, not the one in `poetry.lock` (2.5.0, the version the images bundle; nothing enforces
  the match). A bundled version outside the `>=2.0,<3` of `[build-system]` would make Poetry do
  an isolated build, fetching an unlocked `poetry-core` inside the job that holds the token.

### Partial-upload rule

A version is two files, so an index can hold only part of it. The publish script reads
`GET <json base>/pidgey-client/<version>/json` (`https://test.pypi.org/pypi` or
`https://pypi.org/pypi`) and compares `urls[].filename` and `urls[].digests.sha256` with the
files of `dist/`:

| Answer | Outcome |
| --- | --- |
| `404` | Nothing is served: upload, then wait. |
| `200`, every file served with the same digest | Nothing is uploaded or waited for. Success; on TestPyPI, outside a dry run, only if the [install check](#install-check) passes. |
| `200`, a served file with another digest | Fail. |
| `200`, a served filename missing from `dist/` | Fail. |
| `200`, only some files served, all matching | Upload the missing ones (`twine upload --skip-existing`), then wait. |
| Any other status, or JSON that does not parse | Fail. |

Why: a check on the version alone would skip a partial upload forever on rerun.

### Install check

Run for TestPyPI only, never in a dry run. It installs the version from TestPyPI into a clean
virtualenv, from a requirements file pinned to the `sha256` of the rebuilt wheel
(`--require-hashes`, `--no-deps`, wheels only, pip isolated), and imports `pidgey_client` with
`python3 -I`. The hash keeps another file added to that version from being installed. It also
runs when everything was already served: files are uploaded before they are checked, so a rerun
after a failed check or a wait timeout must not pass unverified and let PyPI be published.

### Changelog and rollback

`clients/python/CHANGELOG.md` has an empty `## Unreleased` heading, then `## X.Y.Z` or
`## X.Y.Z - YYYY-MM-DD` entries. The build job fails without a heading for the tag version, and
the [checks](#checks) require one for the current `pyproject.toml` version.

A bad release is **yanked** and fixed forward with a patch, never deleted: PyPI never allows a
filename to be reused. The exception is a secret leaked inside a file: delete the release and
rotate the secret ([runbook](../deployment/operations.md#yank-a-python-client-release)).

### Name reservation

`pidgey-client 0.0.0`, a placeholder with no code, was uploaded by hand to TestPyPI and PyPI on
2026-12-12 (#348) and yanked on PyPI, so `pip install pidgey-client` never resolves to it. Only an
upload reserves a name, and the existing project is what allows project-scoped tokens before the
first release. Deleting the account-wide token used for the upload, and confirming that both
projects belong to the maintainer's 2FA account, have not been confirmed. No typo variants are
registered.

### First release (`0.1.0`)

Not done. `0.1.0` is to be published **by CI**, not by hand: unlike npm, the placeholder lets the
tokens exist before the first release. The version, the changelog entry and the merged release PR
are in place. What remains, as the maintainer's steps in the
[first PyPI publish checklist](../deployment/operations.md#first-pypi-publish):

1. [Set up PyPI publishing](../deployment/operations.md#set-up-pypi-publishing): the two
   project-scoped tokens in their restricted contexts, and no account-wide token left.
2. With CI green, dry-run both indexes, then push `pidgey-client-python-v0.1.0` on the release
   commit of `main`.
3. Check that all three jobs are green, that `pip install pidgey-client==0.1.0` works and that
   `0.0.0` stays yanked.

## Release scripts

In `clients/scripts/`. The build and publish scripts are the bodies of the CircleCI
[release jobs](#release-jobs), and also run locally; the [status script](#release-status) is run
by hand only. The rules behind the chain are in [Releases](#releases), and the
[release tag](#release-tag) is `pidgey-client-python-vX.Y.Z`.

| Script | Does |
| --- | --- |
| `python_release_build.sh <tag> <out_dir>` | Checks that the tag version equals the `pyproject.toml` one and has a changelog heading, builds with `SOURCE_DATE_EPOCH` set to the [`HEAD` commit time](#commit-time) (so a rebuild gives the same bytes), runs `twine check --strict`, the [expected-file lists](#package-contents) and the [smoke check](#build-smoke-check), then writes exactly one wheel and one sdist into `<out_dir>`, which must be missing or empty. |
| `python_release_publish.sh [--dry-run] --index testpypi\|pypi <tag> <dist_dir>` | Publishes the files of `<dist_dir>` to one index, as below. |
| `python_release_status.sh <tag>` | Reports [where a release attempt stands](#release-status). It only reads. |
| `python_release_lib.sh` | Sourced, never run: the tag, version, changelog, commit time, build and file-list checks, and the comparison of the files an index serves with local ones, shared by the publish and status scripts. |
| `test/python_release_scripts_test.sh` | The [release script tests](#release-script-tests) of the build and publish scripts. |
| `test/python_release_status_test.sh` | The [tests](#release-script-tests) of the status script. |

`twine` comes from the optional `release` dependency group, which a plain `poetry sync` does not
install, and is called as found on `PATH`. The build needs the development group too, for the
smoke check's `poetry-core`; the publish needs only `release`. The builds themselves use the
`poetry-core` bundled with Poetry, not the locked one
([why it matters](#trigger-and-job-chain)). Locally, from
`clients/python/`:

```sh
poetry sync --with release
poetry run ../scripts/python_release_build.sh <tag> <out_dir>

poetry sync --only release
poetry run ../scripts/python_release_publish.sh --dry-run --index testpypi <tag> <dist_dir>
```

### Release jobs

Pushing a `pidgey-client-python-vX.Y.Z` tag runs, after every check job,
`python_release_build`, then `python_publish_testpypi`, then `python_publish_pypi`. The build job
has no context; each publish job uses the context of its index (`pidgey-testpypi` or
`pidgey-pypi`). Each publish step unsets the other index's token variable before running the
publish script. The jobs, their executor and their installs are described in
[PyPI publish chain](../deployment/pipeline.md#pypi-publish-chain).

They have never run: no such tag has been pushed, and the two contexts and their tokens are
still to be created ([First release](#first-release-010)).

### Commit time

The release build and the publish rebuild need a git checkout: `SOURCE_DATE_EPOCH` is the `HEAD`
commit time, and any `SOURCE_DATE_EPOCH` of the environment is replaced.
`PYTHON_RELEASE_SOURCE_DATE_EPOCH` stands in only where git cannot give a commit time, as in the
`clients_python` compose service, which has no git. It prints a warning, and is refused when git
answers or when `CIRCLECI` is set.

### Publishing

**Tokens.** `--index testpypi` uses `TESTPYPI_API_TOKEN` and `--index pypi` uses `PYPI_API_TOKEN`.
The script fails if the other index's variable is set to any value, even empty, dry run included;
outside a dry run it also fails if its own is unset or empty. The token reaches only `twine`, in
its environment (`TWINE_USERNAME=__token__`, `TWINE_PASSWORD`).

The publish script, in order:

1. The tag and version gates, and `<dist_dir>` holding exactly the expected wheel and sdist.
2. A rebuild from the checkout ([git needed](#commit-time)), which must be byte-identical to
   `<dist_dir>`.
3. The files the index already serves for the version are compared with `<dist_dir>`, by name and
   `sha256` ([partial-upload rule](#partial-upload-rule)): all
   served and equal means nothing is uploaded or waited for, and the run succeeds, on TestPyPI
   outside a dry run only if step 6 passes; a different digest, a served file that `<dist_dir>`
   lacks or an unexpected answer fails; otherwise the missing files are to be uploaded.
4. With `--dry-run`, it stops here: no token is needed, and nothing is uploaded, waited for or
   installed.
5. `twine upload --skip-existing`, then a wait until the index serves every file with its digest,
   polled every 10 s for at most 300 s (`PYTHON_RELEASE_WAIT_INTERVAL`,
   `PYTHON_RELEASE_WAIT_TIMEOUT`).
6. On TestPyPI only, the [install check](#install-check): the
   version is installed from there into a clean virtualenv, pinned to the `sha256` of the rebuilt
   wheel (`--require-hashes`, `--no-deps`), and imported, with `python3 -I`. It also runs when
   step 3 found everything served, so that a rerun after a failed install or a wait timeout does
   not pass unchecked. Its retries have the same interval and bound as the wait.

### Release status

`python_release_status.sh <tag>` shows where a release attempt stands, for example before rerunning
a failed publish ([runbook](../deployment/operations.md#release-the-python-client)). It only reads:
nothing is retried, uploaded, fixed, fetched or checked out. From `clients/python/`, on the
checked-out tag:

```sh
poetry run ../scripts/python_release_status.sh pidgey-client-python-vX.Y.Z
```

The report, on stdout, ends with `Result: clean`, `not clean` or `undetermined`:

| Section | Reports |
| --- | --- |
| Tag | Whether the tag is on `origin`, and on which commit. |
| CI | The newest state and URL of `python_release_build`, `python_publish_testpypi` and `python_publish_pypi`, or `not reported`. Skipped when the tag is not on `origin`. |
| Digests | Whether the served files are compared with a local build of the tag and, if not, why. |
| TestPyPI, PyPI | The wheel and the sdist: `matches`, `differs`, `missing` or `not checked`. Any other served file is `unexpected`. |

A section that cannot be read says `unknown`, and the others are still reported.

**Digests.** The local build is made as the publish rebuild is, and only when `HEAD` is the tag
commit and `clients/python` has no change. A toolchain other than the one of the CI image can
change the bytes, so when a file `differs` the report gives the local Poetry version and says so.

**Requirements.** `git`, `curl`, `python3`, and Poetry for the digests; neither `twine` nor `gh`.
It reads no token (the token variables are unset before anything else runs): the sources are
`git ls-remote origin`, the public GitHub commit statuses API and the JSON API of the two indexes,
all but the first unauthenticated. The GitHub rate limit for unauthenticated requests can leave the
CI section `unknown`.

| Exit | Meaning |
| --- | --- |
| `0` | Clean: the tag is on `origin`, the three jobs succeeded and both indexes serve both files with matching digests. |
| `1` | The report is complete and the state is not clean, a tag absent from `origin` included. |
| `2` | Usage error, or something could not be determined, a served file whose digest is not checked included. Takes precedence over `1`. |

### Release script tests

`test/python_release_scripts_test.sh` needs no argument and no network, and publishes nothing. It
needs the development dependencies, because its builds are real. It puts stubs first on `PATH`:

- `twine` is faked, and `curl` answers from the fixtures of each scenario;
- `python3 -I -m venv` makes a fake virtualenv whose `pip` and `python` only record their calls,
  so the install check installs nothing;
- `env`, `poetry`, `dirname`, `mktemp`, `cmp`, `sleep`, `rm` and `find` record their calls and run
  the real command.

The records are how every scenario asserts that the token is never printed or put on a command
line, and is in the environment of `twine upload` only. git is never stubbed there; where it cannot
give a commit time, the tests set `PYTHON_RELEASE_SOURCE_DATE_EPOCH`.

`test/python_release_status_test.sh`, for the status script, has the same needs and also makes
real builds, but fakes `git` as well as `curl`: the tag, `HEAD`, the tree state and the commit
time come from each scenario. `twine` and `gh` are stubs that fail, and every scenario asserts
that neither is called, that only reading git subcommands and GET requests are made, and that no
token is printed or reaches any command.

## Integration tests

In `clients/python/tests/integration/`, against the real Pidgey of the client integration stack,
with delivery asserted through Mailpit's HTTP API
([clients.md](../clients.md#integration)). They never count for coverage, and a plain
`poetry run pytest` does not collect them.

| Case | Expected |
| --- | --- |
| `send` | Not a replay, and exactly one message with the run's unique subject, to the recipient. |
| Same `Idempotency-Key` and body again | `replayed` is true and there is still one message. |
| Same key, different body | `422 IDEMPOTENCY_KEY_REUSED`. |
| Token of an organization with no SMTP connection | `409 NO_SMTP_CONNECTION`, `possibly_sent` false. |
| Revoked token | `401 UNAUTHORIZED`. |
| Django `send_mail` through `pidgey_client.django.EmailBackend` | Returns `1`, and the message reaches Mailpit. |
| `send` with `integration="billing"`, not the lowest id | The message is delivered from the `billing` connection's `fromAddress`. |
| `send` with an unknown integration slug | `422 UNKNOWN_INTEGRATION`, `possibly_sent` false. |

`409 IDEMPOTENCY_KEY_IN_USE` is not covered (it needs a send still in flight). The clients are
built with `allow_insecure_http=True` and no retries.

**Seed.** The test process itself creates two fresh organizations per run through the admin JSON
API: one with an active Mailpit connection, a `send` token and a revoked one, and one with a
`send` token and no SMTP connection. The first one also has a second integration, `billing`, with
its own active Mailpit connection and `fromAddress`, and a token linked to both it and `default`.
The tokens stay in the memory of that process: no token file,
no environment variable, nothing printed. A failed seed request reports the method, path and
status with the error code, or why it could not be sent, without a traceback.

**Runner.** `clients/scripts/python_integration.sh` waits (at most 60 s each) for Pidgey and
Mailpit to answer, runs `poetry sync`, and runs the tests with a 60 s timeout per test. It takes
no argument and can be called from any working directory. `make clients-integration`, and so
`make tests` and the CircleCI job `clients_integration`, run it in the `clients_python` service
after the Node.js run.

**Skip or required.** The tests read `PIDGEY_INTEGRATION_URL` and `PIDGEY_INTEGRATION_MAILPIT_URL`,
which the script defaults to `http://integration_app` and `http://mailpit-plain:9025`. With either
unset and `PIDGEY_INTEGRATION` not `required`, every case is skipped. The script sets
`PIDGEY_INTEGRATION=required`, so a missing variable fails the run, naming it and never a value.

## Commands

No tooling is needed on the host. To regenerate the lock:

```bash
docker compose run --rm clients_python sh -c "cd clients/python && poetry lock"
```

To regenerate `_types_v1.py`, in the same change set as a change to `source/openapi/v1.json` (the
arguments are `GENERATOR_ARGUMENTS` of `tests/unit/test_contract.py`; keep them identical):

```bash
docker compose run --rm clients_python sh -c "cd clients/python && poetry run python -m datamodel_code_generator --input ../../source/openapi/v1.json --input-file-type openapi --output-model-type typing.TypedDict --formatters ruff-check ruff-format --disable-timestamp --target-python-version 3.11 --output src/pidgey_client/_types_v1.py"
```

To fix format and lint findings:

```bash
docker compose run --rm clients_python sh -c "cd clients/python && poetry run ruff format && poetry run ruff check --fix"
```

To run the integration tests of every client, `make clients-integration`. To run only the Python
ones, with the stack already up and prepared (`integration_app` running):

```bash
docker compose run --rm clients_python clients/scripts/python_integration.sh
```
