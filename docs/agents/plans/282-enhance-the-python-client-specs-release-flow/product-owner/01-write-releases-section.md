# Write packaging.md > Releases
Rewrite `## Releases` in `docs/agents/specs/python-client/packaging.md` (L381-389). Keep the short Node comparison (L383-385) and the floor-raise sentence (L387) where they still fit. Replace the `**Pending decision** (#282)` paragraph (L389) with the issue's decisions. Add subsections (`###`) in this order, each with `**Decision:**` and `**Rejected:**` where the issue has them:

1. **Publish mechanism**
   - Project-scoped API tokens from CircleCI: one for TestPyPI, one for PyPI.
   - Restricted contexts `pidgey-testpypi` and `pidgey-pypi`, each used only by the tag-only publish job of its index. Each job holds only its own index's token.
   - Manual rotation and revocation are covered in the runbook.
   - Known gap: no PEP 740 attestations, recorded later in `known-gaps.md`.
   - Rejected:
     - Trusted Publishing from CircleCI: not supported (docs.pypi.org, read 2026-12-03).
     - A GitHub Actions workflow: a second CI system (#223, #266).
     - Manual `twine` uploads for every release: kept as the emergency path.
     - An approval job.
2. **Release tag**
   - `pidgey-client-python-vX.Y.Z`, with the filter `/^pidgey-client-python-v\d+\.\d+\.\d+$/`.
   - Explain why it matches neither `client_tags`, `cli_tags`, `deploy_tags` nor `RELEASE_TAG_PATTERN`.
   - Plain `X.Y.Z` only, with no PEP 440 pre-, post- or dev-releases.
   - Rejected: the `-py-` tag, `python-client-v…`, and a shared tag with npm.
3. **Trigger and job chain**
   - Three tag-only jobs (`branches: ignore: /.*/`): `python_release_build` (no context, `requires: *release_checks`), then `python_publish_testpypi`, then `python_publish_pypi`.
   - For each job, write the gates exactly as the issue lists them: the tag/version gate, the changelog gate, `SOURCE_DATE_EPOCH`, `twine check`, the expected-file lists and the smoke check (link testing.md#build-smoke-check, #279), the byte check, the "already served" no-op, and the wait and install check.
   - TestPyPI runs on every release.
   - Explain why the byte check exists: the rebuild runs with the token removed and the tools come from `poetry.lock`.
   - Executor image: see the Notes in [product-owner.md](../product-owner.md).
4. **Release scripts and their tests**
   - The issue's table: `python_release_lib.sh`, `python_release_build.sh`, `python_release_publish.sh`, and `test/python_release_scripts_test.sh`, run by `clients/scripts/python_checks.sh` (#278).
   - The conventions they follow.
   - Why the npm scripts are not extended.
   - The `release` Poetry group that holds `twine`.
5. **Changelog**
   - `clients/python/CHANGELOG.md`, in the Node format.
   - The gates in the build job and in the checks.
   - It is not shipped in the wheel. Whether it ships in the sdist follows #279's expected-file list.
6. **Versioning and breaking changes**
   - `0.x` semver, starting at `0.1.0`, with a static version that is independent of npm and the backend.
   - The issue's full breaking and not-breaking lists.
7. **Rollback**
   - Yank and fix forward, never delete.
   - The exception: delete and rotate if a secret leaked inside an artifact.
8. **First release (`0.1.0`)**
   - Published by CI.
   - The 4-step checklist, whose first prerequisite is [Name reservation](#name-reservation).
   - The manual `twine upload` stays as the emergency path.
9. **Docs updated later**
   - The as-built list: `deployment/pipeline.md`, `operations.md`, `variables.md`, `known-gaps.md`.
   - These are written by the implementation or #286, not by this spec.

## Files to Change
- `docs/agents/specs/python-client/packaging.md`: rewrite the `## Releases` section and remove the #282 Pending decision.
