# Plan: Add the Python client release scripts, changelog and smoke check

Issue: [353-add-the-python-client-release-scripts-changelog-and-smoke-check.md](../../issues/353-add-the-python-client-release-scripts-changelog-and-smoke-check.md)

## Overview

This issue adds everything the Python client's tag-triggered release needs except the CircleCI wiring, which is #354:

- **Spec first:** record #354's two decisions in `packaging.md`, the token variable names and the partial-upload rule.
- **`clients/python/`:** a `release` group holding `twine`, `poetry-core` in the dev group, `CHANGELOG.md`, and the expected-file lists.
- **Release scripts:** `python_release_lib.sh`, `python_release_build.sh`, `python_release_publish.sh`, and their stubbed offline test suite.
- **Checks:** the offline build smoke check, plus the changelog heading check for the current version, wired into `python_checks.sh`.

## Agents involved

- [product-owner](product-owner.md): the spec update and the `docs/agents/clients/python.md` section. Goes first.
- [python](python.md): `pyproject.toml`, `poetry.lock`, `CHANGELOG.md`, `wheel-files.txt` and `sdist-files.txt`.
- [infra](infra.md): every script under `clients/scripts/` (the release scripts, their tests, the smoke check) and the `python_checks.sh` wiring.

## Shared contracts

**Token variables** (spec, product-owner; consumed by infra):

- `TESTPYPI_API_TOKEN` is used for `--index testpypi` (context `pidgey-testpypi`).
- `PYPI_API_TOKEN` is used for `--index pypi` (context `pidgey-pypi`).
- The publish script fails if the other index's variable is set to any value, the empty string included, dry run included.
- Outside a dry run it fails if the selected one is unset or empty.
- The token reaches `twine` only as `TWINE_USERNAME=__token__` and `TWINE_PASSWORD` in the environment.

**Partial-upload rule** (spec, product-owner; implemented by infra). Fetch `GET <json base>/pidgey-client/<version>/json`, where the base is `https://test.pypi.org/pypi` or `https://pypi.org/pypi`:

- `404`: nothing is served.
- `200`: the `urls[].filename` / `urls[].digests.sha256` pairs are compared with `dist/`:
  - every local file served with the same digest: no-op success;
  - a served file with a different digest: fail;
  - a served filename missing from `dist/`: fail;
  - otherwise: `twine upload --skip-existing` of the `dist/` files, then wait.
- Any other status, or JSON that does not parse: fail.

**Script interfaces** (infra; the docs name them):

- `clients/scripts/python_release_build.sh <tag> <out_dir>`: writes exactly one wheel and one sdist of the tag version into `<out_dir>`.
- `clients/scripts/python_release_publish.sh [--dry-run] --index testpypi|pypi <tag> <dist_dir>`.
- `clients/scripts/python_smoke_test.sh` takes no argument.
- `clients/scripts/test/python_release_scripts_test.sh` takes no argument.
- Wait constants: an interval of 10 s and a bound of 300 s, overridable through `PYTHON_RELEASE_WAIT_INTERVAL` and `PYTHON_RELEASE_WAIT_TIMEOUT`, so the test suite can run its timeout scenario quickly. #354 sets `no_output_timeout` above 300 s.
- `twine` is called as found on `PATH`, so it can be stubbed. Locally it runs as `poetry run clients/scripts/python_release_build.sh …` after `poetry sync --with release`.

**Files in `clients/python/`** (python; consumed by infra):

- `wheel-files.txt` and `sdist-files.txt`: one member path per line, sorted with `LC_ALL=C sort`, no blank lines.
  - The sdist paths have the leading `pidgey_client-<version>/` stripped.
  - Both lists include the `py.typed` marker.
- `CHANGELOG.md`: release headings match `^## X\.Y\.Z( |$)`. It holds an `## Unreleased` heading and `## 0.0.0 - 2026-12-12`.
- `pyproject.toml`:
  - an optional `[tool.poetry.group.release]` with `twine` pinned (`==`);
  - `poetry-core` pinned (`==`, inside the build-system range `>=2.0,<3`) in the dev group, so the smoke check can build a wheel from the sdist with `--no-build-isolation`.
