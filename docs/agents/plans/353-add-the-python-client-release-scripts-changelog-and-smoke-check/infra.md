# Infra Plan: Add the Python client release scripts, changelog and smoke check

Main plan: [plan.md](plan.md)

## Shared contracts

- **Consumes** (product-owner): the token variables and the partial-upload rule, as written in [plan.md](plan.md#shared-contracts) and in `packaging.md`.
- **Consumes** (python):
  - the `release` group (`twine`) and the dev `poetry-core`;
  - `CHANGELOG.md`, with headings matching `^## X\.Y\.Z( |$)`;
  - `wheel-files.txt` and `sdist-files.txt` in the agreed normalised form, with `pidgey_client-<version>` replaced by `pidgey_client-VERSION` and the sdist's leading `pidgey_client-<version>/` stripped.
- **Produces:** the script interfaces in [plan.md](plan.md#shared-contracts), plus the `PYTHON_RELEASE_WAIT_INTERVAL` / `PYTHON_RELEASE_WAIT_TIMEOUT` overrides and `twine` called from `PATH`.

## Steps

- [01: Release library](infra/01-release-lib.md)
- [02: Build script](infra/02-build-script.md)
- [03: Publish script](infra/03-publish-script.md)
- [04: Build smoke check](infra/04-smoke-test.md)
- [05: Release script tests](infra/05-release-script-tests.md)
- [06: Wire into python_checks.sh](infra/06-python-checks-wiring.md)

## CI Checks

- `clients/python` and `clients/scripts`: `make clients-python-checks`, or `docker compose run --rm clients_python clients/scripts/python_checks.sh` (CI job: `clients_python_checks` on `cimg/python:3.11.18`, `darthjee/circleci_django:0.2.0` and `cimg/python:3.15.2`; it also fails if the working tree changed).
- The npm `clients_checks` job must stay green and untouched.

## Notes

- Conventions, as in `release_pack.sh`, `release_publish.sh` and `smoke_test.sh`:
  - `#!/usr/bin/env bash` and `set -euo pipefail`;
  - a `fail()` that prints one line naming the step and the value;
  - a header comment giving usage, what the script checks and from where it may be called;
  - `# shellcheck source-path=SCRIPTDIR source=python_release_lib.sh` before `source`;
  - no `set -x`, and only `mktemp -d` work dirs with a `trap` cleanup.
- Every script must run in all three CI images. `curl` and `python3` exist in all of them, `jq` does not: parse JSON with `python3`.
- **Risk:** byte-identical rebuilds. The happy-path byte scenario in step 05 proves that `poetry build` with `SOURCE_DATE_EPOCH` is reproducible for both the wheel and the sdist. If the sdist (tar.gz mtime or ordering) is not reproducible with the image's Poetry 2.5.1, stop and report it rather than weaken the check.
- The CircleCI jobs, the executor and the contexts are #354's. Do not edit `.circleci/config.yml` here.
