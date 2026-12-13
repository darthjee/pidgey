# Release jobs and workflow entries

Add two job definitions after `publish_package`, with a header comment like the npm one: the build job runs third-party code with no context, and the publish jobs hold a token and rebuild from the checkout, so all three share one executor.

- `python_release_build` (executor `python-release`): `checkout`, then `clients/scripts/python_release_build.sh "$CIRCLE_TAG" release`, then `persist_to_workspace` (`root: .`, `paths: [release]`).
- `python_publish` with a parameter `index` (enum `testpypi`, `pypi`), executor `python-release`: `checkout`, `attach_workspace` at `/tmp/workspace`, then one run step `clients/scripts/python_release_publish.sh --index << parameters.index >> "$CIRCLE_TAG" /tmp/workspace/release`, with `no_output_timeout` above the script's wait bound (check #353's bound; for example 20m). No `set -x` and no echo of the environment.

In `workflows: main: jobs:`, after the npm entries, add a comment pointing to `docs/agents/deployment/pipeline.md`, then:

- `python_release_build`: `requires: *release_checks`, `filters: *python_client_tags`.
- `python_publish` with `name: python_publish_testpypi`, `index: testpypi`, `context: pidgey-testpypi`, `requires: [python_release_build]`, `filters: *python_client_tags`.
- `python_publish` with `name: python_publish_pypi`, `index: pypi`, `context: pidgey-pypi`, `requires: [python_publish_testpypi]`, `filters: *python_client_tags`.

Every job in `release_checks` must also run on these tags (they use `*all_tags` today, so check that this still holds).

## Files to Change

- `.circleci/config.yml`: the two job definitions and three workflow entries.
