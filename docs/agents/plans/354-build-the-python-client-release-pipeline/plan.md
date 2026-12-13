# Plan: Build the Python client release pipeline

Issue: [354-build-the-python-client-release-pipeline.md](../../issues/354-build-the-python-client-release-pipeline.md)

## Overview

Add the tag-only PyPI publish chain for the Python client to `.circleci/config.yml`: `python_release_build`, then `python_publish_testpypi`, then `python_publish_pypi`, all on one digest-pinned `python-release` executor (`darthjee/circleci_django:0.2.0`). The jobs only call the release scripts from #353. In the same change, the spec's leftover pending executor decision is replaced by the #285 decision, and the as-built `deployment/` docs gain the PyPI chain.

## Agents involved

- [product-owner](product-owner.md): spec first, the executor decision in `packaging.md` and the hub.
- [infra](infra.md): executor, tag filter, jobs and workflow entries, local verification.

Coordinator work (`architect`, which owns `docs/agents/deployment/`), done after `infra` finishes, from its final config:

- `deployment/pipeline.md`: a "PyPI publish chain" section modelled on "npm publish chain" (tag filter, job table with context and requires, executor and why, byte check, token unset during the rebuild, "already served" and partial-upload behaviour, dry run). Extend the "Neither filter matches…" sentence to the third filter, the "Who can publish" section to both PyPI contexts, and the "Context restriction" section to `pidgey-testpypi` and `pidgey-pypi`. Note that a house image bump changes the `clients_python_checks` matrix entry and the release digest in the same PR.
- `deployment/variables.md`: a "PyPI contexts" section. `pidgey-testpypi` holds only `TESTPYPI_API_TOKEN`, `pidgey-pypi` only `PYPI_API_TOKEN`: project-scoped to `pidgey-client`, never project variables, attached only to their publish job.
- `deployment/operations.md`: "Release the Python client" (release PR, tag, what the chain does), "Set up PyPI publishing" (create the project-scoped tokens, store them in the restricted contexts, delete any account-wide token), "Dry-run a Python client release locally", "Rerun a failed PyPI publish" (no-op, partial upload), "Publish a Python client release manually" (emergency `twine upload` of the build job's artifacts), "Yank a Python client release" (no deletion, except a leaked secret), "Rotate or revoke a PyPI token".
- `deployment/known-gaps.md`: "PyPI publishing from CI not exercised yet" (until #355) and "Python packages published without attestations" (no PEP 740 until PyPI accepts CircleCI identities; the long-lived token is the price of one CI system).
- `docs/agents/deployment.md`: index lines, if it lists sections.

## Shared contracts

- **Executor name:** `python-release`, image `darthjee/circleci_django:0.2.0@sha256:<multi-arch index digest>`, user `circleci`. Shared by all three jobs.
- **Tag filter anchor:** `python_client_tags`: `tags: only: /^pidgey-client-python-v\d+\.\d+\.\d+$/`, `branches: ignore: /.*/`.
- **Jobs and contexts:**

  | Job | Context | Requires | Runs |
  | --- | --- | --- | --- |
  | `python_release_build` | none | `*release_checks` | `clients/scripts/python_release_build.sh "$CIRCLE_TAG" release`, persists `release/` |
  | `python_publish_testpypi` | `pidgey-testpypi` | `python_release_build` | `clients/scripts/python_release_publish.sh --index testpypi "$CIRCLE_TAG" /tmp/workspace/release` |
  | `python_publish_pypi` | `pidgey-pypi` | `python_publish_testpypi` | `clients/scripts/python_release_publish.sh --index pypi "$CIRCLE_TAG" /tmp/workspace/release` |

- **Token variables** (fixed in the spec by #353): `TESTPYPI_API_TOKEN` in `pidgey-testpypi`, `PYPI_API_TOKEN` in `pidgey-pypi`.
- **Decision text** for the spec: the #285 "Decision: executor of the release jobs" paragraph.
