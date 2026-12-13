# Verify locally

- Validate the config: `circleci config validate .circleci/config.yml`. If the CLI is not available, run `circleci config process` in a container, or at least parse the YAML and check that every anchor resolves.
- In the house image (`darthjee/circleci_django:0.2.0`, as `circleci`), from a clean checkout: `clients/scripts/python_release_build.sh pidgey-client-python-v<current pyproject version> release`, then `clients/scripts/python_release_publish.sh --dry-run --index testpypi pidgey-client-python-v<version> release` and the same with `--index pypi`. This exercises the gates, the build and the byte check without a token. A changelog-gate failure for a version with no heading is expected and proves the gate.
- Run `make clients-python-checks` to confirm nothing else changed.
- Report the resolved digest and the outcome of the dry runs to the coordinator, for `pipeline.md`.

## Files to Change

- None (verification only).
