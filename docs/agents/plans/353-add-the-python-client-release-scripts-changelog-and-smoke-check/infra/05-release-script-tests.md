# Release script tests

Create `clients/scripts/test/python_release_scripts_test.sh`, modelled on `test/release_scripts_test.sh`:

- It works under `mktemp -d`, unsets the caller's `TESTPYPI_API_TOKEN`, `PYPI_API_TOKEN`, `TWINE_*` and `PYTHON_RELEASE_*` variables, and prints one `ok` / `FAIL <scenario>` line per scenario. It exits non-zero on any failure. It uses no network.
- Stubs come first on `PATH`, and each records its arguments (and, for `twine`, whether `TWINE_PASSWORD` is set):
  - `twine`;
  - `curl`, which answers from per-scenario fixture files: status code and JSON body, a sequence for the wait;
  - `env`, which records its arguments and execs the real one, catching a token on a command line;
  - `python3`, which on `-m venv <dir>` creates a fake venv whose `bin/pip` and `bin/python` record their calls and succeed, and otherwise execs the real `python3`. It is used only for the publish scenarios, not for the real builds.
- The real `poetry build` produces the reference `dist/` once, through `python_release_build.sh` with `twine` stubbed, at the current `pyproject.toml` version. Each scenario then copies or alters it. Changelog and version scenarios use a temporary copy of `CHANGELOG.md`, through a `PYTHON_DIR` override, or by running against a copy of `clients/python/`. Pick the less invasive option and never edit the real files.
- Set `PYTHON_RELEASE_WAIT_INTERVAL=0` and `PYTHON_RELEASE_WAIT_TIMEOUT=1`.

Scenarios:

- **Build:**
  - bad tag;
  - pre-release tag (`…v0.1.0rc1`);
  - tag/version mismatch;
  - missing changelog heading;
  - happy path: `out_dir` holds the pair, `twine check` was called, and the file lists passed;
  - non-empty `out_dir` refused.
- **Publish:**
  - the wrong-index token refused, both directions, dry run included, and an empty other-index variable also refused;
  - the selected token missing;
  - `dist/` with an extra file, or with a file missing;
  - a byte mismatch (an altered wheel);
  - a JSON API `404`, which uploads both files then waits;
  - fully served with matching digests: no `twine` call;
  - partial (wheel served): `twine upload --skip-existing` called, then waits until both are served;
  - a served digest mismatch, which fails;
  - an extra served file, which fails;
  - an unexpected status (`500`), which fails;
  - invalid JSON, which fails;
  - a wait timeout, which fails;
  - a dry run: no token read, no `twine upload`, no wait;
  - the token never appears in any recorded `argv`;
  - the TestPyPI install check runs the venv `pip` with `--no-deps` and the TestPyPI simple index, and only for `--index testpypi`.

## Files to Change

- `clients/scripts/test/python_release_scripts_test.sh`: new.
