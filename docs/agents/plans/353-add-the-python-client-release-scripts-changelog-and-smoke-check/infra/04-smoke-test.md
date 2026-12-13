# Build smoke check

Create `clients/scripts/python_smoke_test.sh`, exactly as [testing.md > Build smoke check](../../../specs/python-client/testing.md#build-smoke-check) describes. It needs no argument and no network, works in `mktemp -d`, and sources `python_release_lib.sh`.

1. `build_dist` into the temp folder.
2. `check_file_lists`.
3. **Wheel in a clean venv.** Create it with `python3 -m venv`, without system site packages, then run `pip install --no-index <whl>` without `--no-deps`. In that interpreter, check:
   - `pidgey_client.__version__ == importlib.metadata.version("pidgey-client")`;
   - `"django" not in sys.modules`;
   - `import pidgey_client.django` raises `ImportError` with the install hint.
4. **Sdist.**
   - Run `pip wheel --no-deps --no-build-isolation --no-index <tgz>` with the dev virtualenv's Python (`poetry run python -m pip`, from `PYTHON_DIR`), which has `poetry-core`.
   - Its `wheel_members` must equal the step-1 wheel's.
   - Install it in a second clean venv and import `pidgey_client`.
5. **Wheel metadata.** In `METADATA`, check for:
   - `Provides-Extra: django`;
   - exactly one `Requires-Dist: django>=5.2; extra == "django"` (normalise the spacing/quoting variants Poetry emits);
   - no unconditional `Requires-Dist`.

A failure prints one line naming the failed step and the offending file or value, as `smoke_test.sh` does.

## Files to Change

- `clients/scripts/python_smoke_test.sh`: new.
