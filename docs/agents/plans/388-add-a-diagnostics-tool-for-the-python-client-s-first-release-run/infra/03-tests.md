# Test it and run the tests in the checks

New `clients/scripts/test/python_release_status_test.sh`, following
`python_release_scripts_test.sh` (stubs first on `PATH`, one `ok`/`FAIL` line per scenario). The
builds are real; `curl` (indexes and GitHub) and `git` (`ls-remote`, `log`, `status`, `rev-parse`)
are faked, because the `clients_python` service has no git. With the fake `git` answering `log`,
`PYTHON_RELEASE_SOURCE_DATE_EPOCH` must be unset.

Scenarios: clean release (`0`); malformed tag; tag absent; annotated tag; `HEAD` not on the tag;
dirty tree; build failure; partial upload; digest mismatch; unexpected file, including a name with
a newline; failed, pending, re-run and unreported jobs; index `404`, other status and bad JSON;
GitHub rate limit and `ls-remote` failure. Shared assertions: no token in any child's environment
or command line, no `twine` or `gh` call, only reading `git` subcommands, only `GET` requests.

Run it from `python_checks.sh` next to the existing release tests, and update its header comment.

## Files to Change
- `clients/scripts/test/python_release_status_test.sh` — new tests
- `clients/scripts/python_checks.sh` — run them
