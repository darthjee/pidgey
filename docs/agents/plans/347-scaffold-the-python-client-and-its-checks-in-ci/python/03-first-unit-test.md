# First unit test

Add the required "`__version__` equal to `pyproject.toml`" case (testing.md > Tests), which gives `coverage` a real file to measure at 100 %, so `coverage report` never stops on "No data to report".

- `tests/unit/test_version.py`: read `clients/python/pyproject.toml` with `tomllib` (resolve its path from the test file, not from the working directory) and assert `pidgey_client.__version__ == project["version"]`. Also assert that `__version__` is a `str`.
- Add `tests/__init__.py` / `tests/unit/__init__.py` only if mypy (`files = ["src", "tests"]` plus the `tests.*` override) or pytest's import mode needs them. Pick one layout and document the reason in a comment in `pyproject.toml` if it is not obvious.
- Run all eight commands of the shared contract from `clients/python` in the image (`docker run ... darthjee/django:0.2.0` or, once infra's service exists, `make clients-python-checks`). All must pass, with 100 % line and branch coverage, and `ruff`/`mypy` must report nothing.

## Files to Change
- `clients/python/tests/unit/test_version.py` — new: the `__version__` case.
- `clients/python/tests/__init__.py`, `clients/python/tests/unit/__init__.py` — new, only if needed (see above).
