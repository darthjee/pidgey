# Plan: Add a diagnostics tool for the Python client's first release run

Issue: [388-add-a-diagnostics-tool-for-the-python-client-s-first-release-run.md](../../issues/388-add-a-diagnostics-tool-for-the-python-client-s-first-release-run.md)

## Overview

Add the read-only `clients/scripts/python_release_status.sh <tag>`, which reports the tag, the
three CircleCI jobs and each file on TestPyPI and PyPI. The partial-upload comparison moves from
the publish script into `python_release_lib.sh`, so both scripts use one implementation. It
should be merged before `pidgey-client-python-v0.1.0` is pushed.

## Agents involved

- [infra](infra.md)
- [product-owner](product-owner.md)

The coordinator (`architect`) also updates
`docs/agents/deployment/operations.md`: in "Release the Python client" (step 3) and "Rerun a
failed PyPI publish", say that `clients/scripts/python_release_status.sh <tag>`, run on the
checked-out tag, shows where the attempt stands.

## Shared contracts

What `infra` builds and the docs describe:

- Usage: `python_release_status.sh <tag>`, `<tag>` being `pidgey-client-python-vX.Y.Z`.
- Sections: tag (on `origin`, commit); CI (`python_release_build`, `python_publish_testpypi`,
  `python_publish_pypi`: state and URL, or "not reported"); TestPyPI and PyPI (per file:
  `matches`, `differs`, `missing`, `not checked`, `unexpected`). A section that could not be
  read says `unknown`.
- Digests are checked only when `HEAD` is the tag commit and `clients/python` is clean.
- Exit `0` clean; `1` complete but not clean, an absent tag included; `2` usage error or something
  undetermined. `2` takes precedence.
- Reads no token; uses `git ls-remote`, the public GitHub statuses API and the indexes' JSON API.
  Needs `git`, `curl`, `python3`, and Poetry for the digests; no `twine`, no `gh`.
