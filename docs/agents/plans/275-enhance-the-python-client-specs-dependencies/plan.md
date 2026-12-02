# Plan: Enhance the Python client specs: dependencies

Issue: [275-enhance-the-python-client-specs-dependencies.md](../../issues/275-enhance-the-python-client-specs-dependencies.md)

## Overview
Docs-only change: record the dependency decisions of #275 in the Python client spec (HTTP layer
`http.client` with zero runtime dependencies, the floor-only range rule, one Django extra,
`poetry-core` with `[project]` metadata and a `src/` layout, Poetry 2 with a committed lock),
link the sibling spec sections that depend on them, and close the `#275` pending marker.

See [product-owner.md](product-owner.md) for the full plan.
