# Plan: Hide TESTPYPI_API_TOKEN during the pidgey production PyPI release

Issue: [428-hide-testpypi-api-token-during-the-pidgey-production-pypi-release.md](../../issues/428-hide-testpypi-api-token-during-the-pidgey-production-pypi-release.md)

## Overview
Make the Python client publish step remove the other index's token in both directions, so that a
project-level token does not make the publish script refuse to run.

See [infra.md](infra.md) for the full plan.
