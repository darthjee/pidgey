# Wire into python_checks.sh

In `clients/scripts/python_checks.sh`, after the `coverage lcov` step, add three `echo "==> …"` steps:

1. `changelog heading`: source `python_release_lib.sh` and run `check_changelog "$(project_version)"`.
2. `"${CLIENTS_DIR}/scripts/python_smoke_test.sh"`.
3. `"${CLIENTS_DIR}/scripts/test/python_release_scripts_test.sh"`.

Also update the header comment. The script must leave the working tree clean: the CI job fails on any change, and `clients/*/dist/` is git-ignored, but all the new scripts build into `mktemp -d` anyway. Run `make clients-python-checks`, and, if possible, the 3.11 and 3.15 images, to confirm the new steps pass offline in all three.

## Files to Change

- `clients/scripts/python_checks.sh`: the three new steps and the header comment.
