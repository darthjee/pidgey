# Issue: Enhance the Python client specs: CI

## Description

Enhancement sub-issue of epic #271: decide **the CI** for the Python client and record the decision in its specs.

- Parent epic: #271 ("Create and publish a Python client for Pidgey").
- Depends on: the *Write the Python client specs* sub-issue of #271.
- Docs only: edits the spec files under `docs/agents/specs/python-client/` and replaces only this sub-issue's **Pending decision** markers in the hub `docs/agents/specs/python-client.md`. No code, CI or agent change.
- Owner: `product-owner`, consulting `infra`.

## Problem

No CircleCI job exists for a Python client. The Node clients have `clients_checks` (floor + current Node.js), `clients_integration` (against a real Pidgey), and the Codacy coverage upload (`docs/agents/clients.md`, `.circleci/config.yml`).

## Expected Behavior

- `testing.md > CI` states the decisions below: the `clients_python_checks` job and its three-image matrix, the Django split by Python version, the Python integration in the existing `clients_integration` job, the LCOV coverage upload from the house-version job only, and the job's place in the workflow (`coverage_final`, `clients_integration` and `release_checks`).
- `make tests` and the CI checks job run the same `clients/scripts/python_checks.sh`, on the same Python and Poetry for the house version, so green locally means green in CI.
- The `**Pending decision** (#281)` marker in `testing.md` is replaced, and the #281 row is removed from the hub's pending table in `docs/agents/specs/python-client.md`.
- Rejected alternatives are recorded with the reason (as `docs/agents/clients.md` does for the Node client).
- Specs that this decision touches get a link or a short note: the Django development dependency split (testing.md / packaging.md, development group), and `coverage lcov` as the last coverage step of `python_checks.sh` (development.md).

## Solution

Update `testing.md > CI` and the hub, following the existing client jobs in `.circleci/config.yml`.

### Inputs already decided elsewhere

- Matrix: floor 3.11, house version 3.12, newest stable minor 3.15. Each job runs the full Python checks. Integration tests and the coverage upload run on the house version only ([packaging.md > Python versions](../specs/python-client/packaging.md#python-versions)).
- Django: 5.2 on the Python floor, the newest stable Django on the newest Python ([django.md > Testing](../specs/python-client/django.md#testing)).
- `clients/scripts/python_checks.sh` is the single entry point for `make tests` and CI. `python_integration.sh` runs inside the existing `clients-integration` target ([development.md](../specs/python-client/development.md#makefile-targets-and-scripts)).

### Decisions

These were checked against `.circleci/config.yml` and the images on 2026-12-03. Every candidate image ships Poetry 2.5.1, git, and runs as `circleci`. `darthjee/circleci_django:0.2.0` runs Python 3.12.16 with no Django installed. `cimg/python:3.11.18` and `cimg/python:3.15.2` run their own minors.

#### Job shape

**Decision:** a new job, `clients_python_checks`, with a `python_image` parameter run as a matrix, the counterpart of `clients_checks`. Steps:

1. `checkout`;
2. `clients/scripts/python_checks.sh` (the same script as `make clients-python-checks`, run directly in the CI image, as `clients_checks` runs `checks.sh`);
3. "Working tree unchanged" (`git status --porcelain` empty), as `clients_checks`;
4. on the house image only (`when: equal [<house image>, << parameters.python_image >>]`), the coverage upload ([Coverage upload](#coverage-upload)).

**Rejected:**

- Folding the Python checks into `clients_checks`: the Node images carry no Poetry or Python matrix, and `checks.sh` stays Node-only (development.md).
- Running `make clients-python-checks` (docker compose) on a machine executor: slower to boot, and the matrix needs one interpreter per job anyway.
- tox or nox to run the matrix inside one job: a second runner next to `python_checks.sh`, against the "same script locally and in CI" rule. The images already provide the interpreters.

#### CI images

**Decision:**

| Python | Image | Why |
| --- | --- | --- |
| 3.11 (floor) | `cimg/python:3.11.18` | Stock image, as the Node floor uses stock `cimg/node:22.12.0`. |
| 3.12 (house) | `darthjee/circleci_django:0.2.0` | The CI counterpart of the development image `darthjee/django:0.2.0` (same Python 3.12.16, same Poetry 2.5.1), as `darthjee/circleci_node:0.2.1` is for Node. Green locally means green in CI. |
| 3.15 (newest) | `cimg/python:3.15.2` | Stock image. No house image runs 3.15. |

- Pinned by **exact tag** (patch version), like `cimg/node:22.12.0` and the house images. No digest: the digest pin is kept for the release executor, where byte-identical packing matters.
- **Poetry** is pinned through the image tags: all three ship Poetry 2.5.1, which matches the development image. A tag bump that changes the Poetry major is reviewed with the bump.
- **Moving tags:** the house tag moves with the development image (development.md). The floor and newest tags are bumped by hand. The newest tag moves to the next minor once `cimg/python` publishes it, together with the trove classifiers (packaging.md).

**Rejected:**

- `darthjee/circleci_python:0.2.0` for the house version: it ships `pipenv`, like `darthjee/python`, so it does not match the Poetry-based development image.
- `cimg/python:3.12.x` for the house version: it works, but it drifts from the development image, which is the reason house CI images exist.
- Floating tags (`cimg/python:3.11`): a new patch could change the interpreter or Poetry under an unchanged config.

#### Django matrix mechanics

`poetry.lock` resolves one version per dependency over the whole `requires-python` range. With `django = ">=5.2"` it would pick 5.2.x everywhere, because Django 6 requires Python 3.12 or later.

**Decision:** declare Django in the development group with **multiple constraints** split on the Python version, and do the same for `django-stubs`:

```toml
django = [
  { version = ">=5.2,<6", python = "<3.12" },
  { version = ">=6",      python = ">=3.12" },
]
```

- The floor job (3.11) installs Django 5.2.x, which is Majora's line. The house (3.12) and newest (3.15) jobs install the newest Django locked. `make tests` (3.12) runs the newest Django too.
- Everything still comes from `poetry.lock` through `poetry sync`. CI does no extra install, so local and CI stay identical per Python version.
- "Newest stable Django" means the newest one in `poetry.lock`: a lock refresh moves it, as for every development tool.
- The published extra stays `django>=5.2` (django.md). The split only affects the development group.

**Rejected:**

- A CI-only `pip install "django==5.2.*"` override in the floor job: it mutates the locked virtualenv, needs a branch in `python_checks.sh` or the config, and breaks "same script, same result".
- A second lock file or a Poetry group per Django line: more files to keep in sync for one constraint that the markers express directly.

#### Integration in CI

**Decision:** no new job. The existing `clients_integration` job already runs `make clients-integration`, which runs `python_integration.sh` after the Node script (development.md). In that job:

- add `docker_volumes/clients_python_venv` and `docker_volumes/clients_python_poetry_cache` to the "Prepare bind-mounted volumes" step (`mkdir -p` and `chmod -R a+rwX`);
- `requires: [clients_checks, clients_python_checks]`.

The integration tests run in the `clients_python` compose service (`darthjee/django:0.2.0`, Python 3.12), which is the house version required by packaging.md.

**Rejected:** a separate `clients_python_integration` job: it would boot and prepare the integration stack a second time. The separate Makefile target is already rejected for the same reason.

#### Coverage upload

**Decision:**

- `python_checks.sh` writes an LCOV report after `coverage report`, with `coverage lcov -o coverage/lcov.info` run from `clients/python`. This runs locally too, so the script behaves the same everywhere. `clients/python/coverage/` is already ignored (`clients/*/coverage/` in `.gitignore`).
- The house-image job uploads it with the existing `upload_codacy_coverage` command (`report: clients/python/coverage/lcov.info`, `prefix: clients/python`), exactly as the Node clients do. The SF paths are relative (`src/pidgey_client/...`), so the existing rewrite prefixes them.
- `coverage_final` adds `clients_python_checks` to its `requires`.
- Every matrix job still enforces `fail_under = 100`. Only the house job uploads.

**Rejected:**

- `coverage xml` (Cobertura): Codacy accepts it, but the existing path rewrite targets LCOV `SF:` lines, so it would need a new rewrite.
- Uploading from every matrix job: three partial reports for the same files.

#### Workflow placement

**Decision:**

- `clients_python_checks`: `filters: *all_tags`, no `requires` (it runs in parallel with the other check jobs), `matrix.parameters.python_image` with the three images above.
- `clients_integration` and `coverage_final` require it (above).
- **`release_checks` includes `clients_python_checks`.** The anchor is documented as "every check job". It gates the npm releases now and the PyPI release (#282) later, and a red Python job means a red `main` anyway.
- Not in the `requires` of `build_backend` / `build_frontend`: those deploy jobs do not depend on `clients_checks` either.

#### Scope

- Docs only, as stated above. This issue edits `testing.md > CI` and replaces its marker and the hub row for #281. The `.circleci/config.yml`, `python_checks.sh` and `pyproject.toml` changes are written down here and built by the implementation issue.
- Out of scope: the PyPI release and publish jobs, their images and contexts (#282), and the owning agent (#284).

#### Edge cases

- **A new Python minor or a new Django breaks only the newest job:** this is the purpose of that job, and it blocks the merge like a Node floor failure. The fix is in the client, or the tag stays on the previous version while the fix is made.
- **A version-specific branch:** each job enforces 100 % coverage on its own run, so code that only runs on one Python must take `# pragma: no cover` with a reason (testing.md), or be avoided.
- **Mypy per Python:** mypy targets the floor through its config (development.md), so its result does not change with the job's interpreter, but each job still runs it.
- **CircleCI matrix `requires`:** requiring `clients_python_checks` waits for all three matrix instances, as `clients_checks` today.

#### Backward compatibility

- The Node jobs stay unchanged. Only `clients_integration` (volumes, `requires`), `coverage_final` (`requires`) and `release_checks` change, and only additively.
- An npm release now also waits for the Python checks (see Workflow placement).

#### Testing strategy

- The implementation PR's own pipeline is the test: the three `clients_python_checks` jobs, `clients_integration` running both scripts, and the Codacy report listing files under `clients/python/`.
- `circleci config validate` before pushing.
- `make tests` locally runs the same `python_checks.sh` that the house job runs, in the same Python and Poetry.

#### Performance and security

- **No CircleCI cache** for the virtualenv, like the Node check jobs (they `yarn install` each run). `poetry sync` of a small development group takes seconds. **Rejected:** `restore_cache` keyed on `poetry.lock` and the Python version: more config for a small gain. It can be added later if the job gets slow.
- **No context and no secret** in `clients_python_checks`. The Codacy token is a project variable, as for the existing uploads. Integration tokens stay in the test process (testing.md).
- **Network:** `poetry sync` reaches PyPI (as `yarn install` reaches the npm registry). The tests and the smoke check stay offline.

## Benefits

- The Python client gets the same CI guarantees as the Node clients: every supported Python line tested, an end-to-end check against a real Pidgey, and coverage in Codacy.
- The first consumer's path (Django 5.2 on Python 3.11, Majora's line) is tested on every PR.
- No new runner, cache or secret: the jobs reuse `python_checks.sh`, the integration stack and the Codacy upload command.
