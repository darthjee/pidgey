# Plan: Enhance the Python client specs: release flow

Issue: [282-enhance-the-python-client-specs-release-flow.md](../../issues/282-enhance-the-python-client-specs-release-flow.md)

## Overview
This is a docs-only change. It records the Python client's release-flow decisions in `docs/agents/specs/python-client/packaging.md > Releases`: CircleCI publishing with project-scoped tokens, the `pidgey-client-python-vX.Y.Z` tag, the build/TestPyPI/PyPI job chain, the Python release scripts, the changelog, versioning, rollback and the first-release checklist. It removes the #282 **Pending decision** from that file and from the hub `docs/agents/specs/python-client.md`, and it aligns the other spec files that link forward to #282. No code, CI, script or agent file changes.

See [product-owner.md](product-owner.md) for the full plan.
