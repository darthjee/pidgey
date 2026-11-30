# Add the release script tests to the client checks

Create `clients/scripts/test/release_scripts_test.sh` (plain bash, no new dependency) and call it at the end of `clients/scripts/checks.sh` (after the smoke test), so `clients_checks` and `make clients-checks` run it on both Node images.

Harness:

- A temporary directory with stub executables `npm` and `circleci` first on `PATH`. Each stub appends its arguments and the relevant environment (`NPM_ID_TOKEN` presence, `NPM_CONFIG_USERCONFIG` and that file's content) to a log, and answers according to scenario variables. `npm pack` and `npm view` must behave well enough for `release_publish.sh` to reach each step: the stub delegates `npm pack` to the real npm (saved before `PATH` is changed) and fakes `npm view`, `npm publish` and `npm trust`.
- Use the real tarballs: pack once with `release_pack.sh` for the current `package.json` versions (the tag is derived from them), reuse across scenarios. Scenarios must not touch the network.
- A fixed stub token string (e.g. `stub-id-token-266`) that must never appear in captured stdout/stderr.

Scenarios (from the issue's Testing strategy):

| Script | Scenario | Expected |
| --- | --- | --- |
| `release_publish.sh` | real publish, all checks pass | `circleci run oidc get --claims {"aud":"npm:registry.npmjs.org"}` logged after the `npm view` calls; `npm publish` sees `NPM_ID_TOKEN` and an empty userconfig; no other `npm` call sees `NPM_ID_TOKEN`; exit 0 |
| | `NPM_TOKEN` set | exit non-zero with the remove-from-context message; no `npm pack` logged |
| | `circleci` missing / exits 1 / prints nothing | exit non-zero, clear message; no `npm publish` logged |
| | `npm publish` fails | exit non-zero; the trusted-publisher hint printed |
| | version already on npm | exit 0; no `circleci` logged |
| | `--dry-run` with `NPM_TOKEN` set | exit 0; no `circleci` logged; `npm publish --dry-run` logged |
| | tarball differs from the checkout | exit non-zero; no `npm publish` logged |
| | every scenario | the stub token never in stdout/stderr |
| `trust_setup.sh` | IDs empty | exit non-zero naming the missing constant; no `npm trust` logged |
| | no configuration exists | `npm trust circleci <pkg>` with exactly the expected flags (incl. `--context-id`, `--allow-publish`, no `--allow-stage-publish`), then `npm trust list <pkg>`, for both packages |
| | a configuration exists | refuses for that package, prints the revoke command, no `npm trust circleci` for it, exit non-zero |

`trust_setup.sh` tests need the ID constants: let the script read them from the environment when set (e.g. `ORG_ID="${PIDGEY_TRUST_ORG_ID:-<committed value>}"`) only if that keeps the committed values authoritative; otherwise copy the script into the temp dir and substitute the constants there. Prefer the copy, so the committed script has no override.

Print one line per scenario (`ok` / `FAIL`) and exit non-zero on any failure. Keep the working tree unchanged (the `clients_checks` job asserts `git status --porcelain` is empty): everything goes into `mktemp -d`.

## Files to Change
- `clients/scripts/test/release_scripts_test.sh` — new.
- `clients/scripts/checks.sh` — run the test script after the smoke test.
