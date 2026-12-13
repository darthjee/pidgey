# Executor and tag filter

Resolve the multi-arch index digest of `darthjee/circleci_django:0.2.0` (`docker buildx imagetools inspect darthjee/circleci_django:0.2.0`, using the top-level index digest, not a per-platform manifest). Add a `python-release` executor under `executors:`, next to `client-release`, with a comment in the same style: the house image, the CI counterpart of `darthjee/django:0.2.0` (Python 3.12, Poetry 2.5.1); pinned by digest so the build and both publish jobs rebuild byte-identical artifacts; shared by all three jobs; runs as `circleci`; and a reminder that a house image bump also updates the `clients_python_checks` matrix entry.

Add the `python_client_tags` anchor after `cli_tags`, and extend the "Per-package release tags. Neither matches…" comment to cover three filters (none matches another or `deploy_tags`).

## Files to Change

- `.circleci/config.yml`: `python-release` executor, `python_client_tags` anchor, comment update.
