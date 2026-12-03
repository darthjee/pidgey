# Write the CI decision in testing.md

Replace the `**Pending decision** (#281)` line at the end of `docs/agents/specs/python-client/testing.md > ## CI` with the decided design, keeping the two already-decided paragraphs (matrix, Django matrix) as the section's opening. Add these subsections, each with `**Decision:**` and `**Rejected:**` as in the rest of the file, taking the content from the issue's **Solution > Decisions**:

1. **Job** — `clients_python_checks`, `python_image` matrix parameter, steps: `checkout`, `clients/scripts/python_checks.sh`, "Working tree unchanged", coverage upload on the house image only (`when: equal`). Rejected: folding into `clients_checks`, docker compose on a machine executor, tox/nox.
2. **Images** — the table (3.11 `cimg/python:3.11.18`, 3.12 `darthjee/circleci_django:0.2.0`, 3.15 `cimg/python:3.15.2`), exact-tag pinning, Poetry 2.5.1 pinned through the tags, how tags move. Rejected: `darthjee/circleci_python` (pipenv), `cimg/python:3.12.x` for the house version, floating tags.
3. **Django per Python version** — why one `django = ">=5.2"` locks 5.2 everywhere (Django 6 requires Python 3.12+), the multiple-constraints TOML block for `django` and the same split for `django-stubs`, what each job installs, "newest" means newest in `poetry.lock`, and that the published extra stays `django>=5.2`. Rejected: a CI-only `pip install` override, a second lock or group per Django line.
4. **Integration** — no new job. `clients_integration` already runs `make clients-integration`, which includes `python_integration.sh`. Add the two Python volume folders to its prepare step, and `requires: [clients_checks, clients_python_checks]`. It runs on Python 3.12 through the `clients_python` service. Rejected: a separate integration job.
5. **Coverage** — `python_checks.sh` ends the coverage stage with `coverage lcov -o coverage/lcov.info` (from `clients/python`, gitignored by `clients/*/coverage/`). Only the house job uploads it with `upload_codacy_coverage` (`report: clients/python/coverage/lcov.info`, `prefix: clients/python`). `coverage_final` requires the job, and every job still enforces 100 %. Rejected: Cobertura XML, uploading from every job.
6. **Workflow** — `filters: *all_tags`, no `requires`, in `release_checks`, not required by the deploy build jobs.
7. **Edge cases, cost and security** — the newest-only failure, version-specific branches and `# pragma: no cover`, matrix `requires` waiting for all instances, no cache (rejected: `restore_cache` keyed on `poetry.lock`), no context or secret, `poetry sync` as the only network access.

Also update, in the same file:

- The intro paragraph ("the CI jobs are still pending ([CI](#ci))"): the CI jobs are now decided here.
- `## Decided`: add a bullet for the CI (the job, its three-image matrix, integration and coverage on the house version), linking `#ci`.
- Line "the CI jobs stay with #281 (see [CI](#ci))" in `## Tests`: state that they are decided in [CI](#ci).
- `### Django test setup`: "is #281's CI matrix (see [CI](#ci))" becomes a link to the Django-per-Python decision.
- `### Edge cases, performance and security`: "The version matrix is #281's" becomes a link to [CI](#ci).

## Files to Change

- `docs/agents/specs/python-client/testing.md` — the `## CI` section decided, the marker removed, and the internal "#281" references turned into links.
