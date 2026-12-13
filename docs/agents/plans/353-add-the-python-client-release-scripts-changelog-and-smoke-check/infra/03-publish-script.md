# Publish script

Create `clients/scripts/python_release_publish.sh [--dry-run] --index testpypi|pypi <tag> <dist_dir>`, the body of #354's publish jobs. The index selects:

- the token variable (`TESTPYPI_API_TOKEN` or `PYPI_API_TOKEN`);
- the upload URL (`https://test.pypi.org/legacy/` or `https://upload.pypi.org/legacy/`);
- the JSON base (`https://test.pypi.org/pypi` or `https://pypi.org/pypi`).

The steps, in order:

1. **Arguments and tokens.** Parse the arguments and fail on a usage error. Fail if the other index's variable is set, even to an empty value, dry run included. Outside a dry run, fail if the selected one is empty. Copy the token into a non-exported shell variable, then `unset` both variables.
2. **Gates.** `parse_tag`, `check_version`, `check_dist_dir`.
3. **Byte check.** Rebuild with `build_dist` into a `mktemp -d` folder, run through `env -u TESTPYPI_API_TOKEN -u PYPI_API_TOKEN -u TWINE_PASSWORD`, then `cmp` each file with its `dist_dir` counterpart. A mismatch names the file.
4. **Already-served check.** `curl -sS -o <file> -w '%{http_code}'` on the JSON URL, then parse the answer with `python3`, applying the partial-upload rule from [plan.md](../plan.md#shared-contracts). This yields one of: no-op success, fail, or the list of files to upload.
5. **Dry run.** Log what would be uploaded, then end successfully: no token read, no upload, no wait.
6. **Upload.** `TWINE_USERNAME=__token__ TWINE_PASSWORD="$token" twine upload --non-interactive --skip-existing --repository-url <url> <files>`. The token goes only in the environment of that one command, never on its arguments.
7. **Wait.** Poll the JSON URL every `${PYTHON_RELEASE_WAIT_INTERVAL:-10}` s until every `dist/` file is served with its digest. After `${PYTHON_RELEASE_WAIT_TIMEOUT:-300}` s, fail.
8. **TestPyPI install check** (`--index testpypi` only):
   - create a venv with `python3 -m venv` in `mktemp -d`;
   - run `"$venv/bin/pip" install --no-deps --index-url https://test.pypi.org/simple/ pidgey-client==<v>`, retried within the same wait bound because the simple index can lag the JSON API;
   - check that `"$venv/bin/python" -c 'import pidgey_client'` succeeds.

## Files to Change

- `clients/scripts/python_release_publish.sh`: new.
