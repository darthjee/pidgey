# python_checks.sh

Write `clients/scripts/python_checks.sh`, the single entry point for `make clients-python-checks` and the CI job. Model its header, `set -euo pipefail` and folder resolution on `clients/scripts/checks.sh`.

- Called with no argument, from any working directory: resolve `clients/python` from `$(dirname "$0")/../python` and `cd` into it.
- Run the eight commands of the shared contract in order, each with a short `echo "==> ..."` line before it, as `checks.sh` does. Stop at the first failure.
- Do **not** call `python_smoke_test.sh` (row 8 adds the call) or anything about integration (row 7).
- Make the file executable (`git update-index --chmod=+x` if needed), as `checks.sh` is.

## Files to Change
- `clients/scripts/python_checks.sh` — new, executable.
