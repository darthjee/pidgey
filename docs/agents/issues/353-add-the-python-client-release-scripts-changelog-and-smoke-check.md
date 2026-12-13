# Issue: Add the Python client release scripts, changelog and smoke check

## Description

Row 8 of the Python client breakdown (epic #271, decided in #285): release scripts, changelog and build smoke check.

- Owner: `infra` (scripts), with `python` for their tests.
- Depends on: #347 and #351.
- Specs: [packaging.md > Release scripts and their tests](docs/agents/specs/python-client/packaging.md#release-scripts-and-their-tests), [Changelog](docs/agents/specs/python-client/packaging.md#changelog), [Versioning and breaking changes](docs/agents/specs/python-client/packaging.md#versioning-and-breaking-changes), [testing.md > Build smoke check](docs/agents/specs/python-client/testing.md#build-smoke-check).

## Problem

The Python client can be built and tested, but nothing turns a tag into checked release artifacts. There is no tag/version or changelog gate, no `CHANGELOG.md`, no check that the wheel and sdist ship exactly the expected files and install offline with zero runtime dependencies, and no publish script for #354's CI jobs to call. The spec also still lacks two decisions from #354: the token variable names and the partial-upload rule. Under the current "already on the index means no-op" wording, a wheel-only partial upload would never be completed.

## Expected Behavior

- Tag/version gate (`pidgey-client-python-vX.Y.Z` against `pyproject.toml`) and changelog gate.
- `CHANGELOG.md` with a heading per version.
- `clients/scripts/python_smoke_test.sh` and the committed `wheel-files.txt` and `sdist-files.txt`, offline.
- The release scripts have their own tests.
- Spec first (decided in #354): [packaging.md > Publish mechanism](docs/agents/specs/python-client/packaging.md#publish-mechanism) and [Release scripts and their tests](docs/agents/specs/python-client/packaging.md#release-scripts-and-their-tests) name the token variables `TESTPYPI_API_TOKEN` (context `pidgey-testpypi`) and `PYPI_API_TOKEN` (context `pidgey-pypi`). `python_release_publish.sh` reads only the selected index's variable and refuses if the other one is present.
- Spec first (decided in #354): partial uploads. The "already served" check compares the files the index lists for the version (JSON API `urls`) with `dist/`. It ends as a no-op only when every file is served. When some are served, it uploads the missing ones with `twine upload --skip-existing`, then waits. Otherwise a wheel-only partial upload would be skipped forever on rerun. The script tests cover the partial case.

## Solution

### Scope

In scope:

- **Spec first** ([packaging.md](docs/agents/specs/python-client/packaging.md)), before any script: write the two #354 decisions into [Publish mechanism](docs/agents/specs/python-client/packaging.md#publish-mechanism), [Trigger and job chain](docs/agents/specs/python-client/packaging.md#trigger-and-job-chain) and [Release scripts and their tests](docs/agents/specs/python-client/packaging.md#release-scripts-and-their-tests). These are the token variable names (`TESTPYPI_API_TOKEN` in `pidgey-testpypi`, `PYPI_API_TOKEN` in `pidgey-pypi`) and the partial-upload rule, which replaces the "already on the index means no-op" wording. #354 relies on both.
- `clients/scripts/python_release_lib.sh`, `python_release_build.sh`, `python_release_publish.sh` and `test/python_release_scripts_test.sh`, as the spec table describes.
- `clients/scripts/python_smoke_test.sh`, plus the committed `clients/python/wheel-files.txt` and `clients/python/sdist-files.txt`.
- `clients/python/CHANGELOG.md`, in the Node format (see Backward compatibility for the `0.0.0` heading).
- A `release` Poetry dependency group in `pyproject.toml` holding `twine`, locked in `poetry.lock`. The group is optional, so the dev `poetry sync` does not install it.
- `clients/scripts/python_checks.sh` gains three steps after the coverage report: the changelog heading check for the current `pyproject.toml` version, `python_smoke_test.sh`, and `test/python_release_scripts_test.sh`.
- `docs/agents/clients/python.md`: a short section on the expected-file lists with the one-liner that regenerates them, following `nodejs.md`'s pack-check section.

Out of scope:

- The CircleCI jobs, the tag filter anchor, the executor and its digest, the contexts, and the `deployment/*.md` docs. All of these belong to #354, which only calls these scripts.
- Creating the tokens and contexts, and the `0.1.0` version bump and tag (#355).
- Folding the specs into the as-built docs (#286).
- Any change to the npm release scripts.

### Alternative solutions

- **Python-specific scripts, not an extended `release_lib.sh`.** The spec already decided this: the npm library is built on `node -p` and `npm pack`.
- **Partial-upload handling:** upload only the missing files with `twine upload --skip-existing`. Rejected: treating "version exists" as done, which would leave a wheel-only release half-published forever.
- **Reading the JSON API:** `curl` fetches it (present in `darthjee/django:0.2.0` and in the `cimg/python` images), and `python3` parses it with `json` from the standard library. Rejected: `jq`, which the house image does not ship. The tests stub `curl`, as the spec says.
- **Byte check:** rebuild with `SOURCE_DATE_EPOCH` set to the tag commit's time, then compare with `cmp`, file by file, by name. Rejected: comparing only `sha256` lists, which gives the same guarantee but a worse failure message.

### Edge cases

- **Tag:** anything other than `pidgey-client-python-vX.Y.Z` fails, PEP 440 pre-, post- and dev-releases included. A tag version that differs from `[project] version` fails, and the message names both.
- **Changelog:** the gate needs a level-2 heading that starts with the bare version (`## X.Y.Z` or `## X.Y.Z - YYYY-MM-DD`), matched as `release_pack.sh` matches it. A missing `CHANGELOG.md` fails.
- **`dist_dir` contents:** it must hold exactly one wheel and one sdist of the tag version. Extra, missing or foreign-version files fail before any network call.
- **"Already served" check**, against `/pypi/pidgey-client/<v>/json`:
  - A `404` means nothing is served. Any other non-`200` answer, or JSON that does not parse, fails the script.
  - Every file in `dist/` is served, with the same `sha256` as the index's `digests.sha256`: a no-op success.
  - Some are served and every served one matches: upload the missing ones with `--skip-existing`, then wait.
  - A served file whose `sha256` differs from the local one: fail. The index never accepts a filename twice, so only a new patch version can fix this, and `--skip-existing` would hide the mismatch.
  - The index serves a file for the version that `dist/` does not have: fail, because the build is not the one released.
- **Wait loop:** poll until every `dist/` file is served, every 10 s for at most 300 s, the same constants as `release_publish.sh`. A timeout fails the script. #354 sets `no_output_timeout` above this bound.
- **Tokens:** the publish fails if the other index's variable is set, dry run included. Outside a dry run it fails if the selected variable is missing or empty. A dry run never reads the token. The token reaches `twine` only through the environment (`TWINE_USERNAME=__token__`, `TWINE_PASSWORD`), never on a command line. The rebuild runs with both token variables and `TWINE_PASSWORD` removed (`env -u`).
- **TestPyPI install check:** after the TestPyPI wait, `pip install --no-deps --index-url https://test.pypi.org/simple/ pidgey-client==<v>` into a clean venv, then `import pidgey_client`. Index lag between the JSON API and the simple index is covered by retrying the install inside the same wait bound.

### Backward compatibility

- The npm scripts, `checks.sh` and the npm tag filters stay unchanged.
- `pyproject.toml` stays at `0.0.0` (the bump is #355). Because the Python checks require a heading for the current version, `CHANGELOG.md` gets an empty `## Unreleased` and a `## 0.0.0 - 2026-12-12` entry that records the yanked name-reservation placeholder (#348).
- `python_checks.sh` runs longer by two builds and two venv installs. It still needs no network, so the three-version CI matrix keeps working offline.
- The new `release` group is optional, so the lock changes but dev installs do not.

### Testing strategy

- `test/python_release_scripts_test.sh`, modelled on `test/release_scripts_test.sh`: stub `twine`, `curl` and `env` first on `PATH`, recording their calls. The stub `env` catches a token on a command line. It runs real `poetry build` for the byte check, uses no network, and writes only under `mktemp -d`. It prints one `ok`/`FAIL` line per scenario. The scenarios:
  - build: bad tag, pre-release tag, version mismatch, missing changelog heading, the happy path (`dist/` holds the expected pair), and `twine check` called;
  - publish: wrong-index token refused (both directions, dry run included), missing token, `dist/` with extra files, byte mismatch, already fully served (no upload), partial upload (only the missing file uploaded, with `--skip-existing`), served digest mismatch, extra served file, wait timeout, unexpected JSON API status, dry run (no token read, no upload, no wait), and the token never in `argv`.
- `python_smoke_test.sh` follows [testing.md > Build smoke check](docs/agents/specs/python-client/testing.md#build-smoke-check) step by step, and is run by `python_checks.sh` in all three CI Python versions.
- Every failure prints one line naming the step and the offending file or value.
- Shell lint: no `shellcheck` run exists in CI; the new scripts carry the same `# shellcheck source-path=SCRIPTDIR source=…` directives as the npm scripts, and adding a shellcheck job stays out of scope.

### Performance & security considerations

- `set -euo pipefail`, `fail()`, no `set -x` anywhere a token may be in the environment.
- The publish script reads only the selected index's variable and keeps the token out of `argv`, logs and error messages.
- The rebuild in the publish script runs third-party build code with no token in its environment. Build tools come from `poetry.lock`.
- The smoke check and the script tests are offline, so they add no network dependency or flakiness to the checks. The cost is a few seconds per Python version.

## Benefits

- #354 can wire the CircleCI chain by calling tested scripts, with no release logic of its own.
- Every pull request catches a packaging regression (a missing file, a new runtime dependency, a missing `py.typed`) offline, in all three Python versions.
- A failed or partial publish can be completed by rerunning the job. The script never publishes artifacts that differ from the build, and never leaks a token.
