# Plan: Fold the Python client specs into the as-built docs

Issue: [286_fold-the-python-client-specs-into-the-as-built-docs.md](../../issues/286-fold-the-python-client-specs-into-the-as-built-docs.md)

## Overview
Docs only. `product-owner` compares every spec file with the code and the as-built docs, moves
what is missing and still true, and deletes the specs. The other owners then repoint their own
references to the removed files.

## Agents involved

- [product-owner](product-owner.md) (first)
- [architect](architect.md)
- [python](python.md)
- [infra](infra.md)

## Shared contracts

`product-owner` creates these anchors, which the other agents link to:

- `docs/agents/clients/python.md#deviations-from-the-node-client` (the deviations table).
- `docs/agents/clients/python.md#versioning-and-breaking-changes`.

Release mechanism (publish mechanism, trigger and job chain, partial-upload rule) lives in
`docs/agents/clients/python.md` or `docs/agents/deployment/pipeline.md`; `product-owner` reports
the final anchors. A detail file that grows too large may be split into further files under
`docs/agents/clients/`, keeping the two anchors above in `python.md`.
