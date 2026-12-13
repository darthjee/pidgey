# Product Owner Plan: Build the Python client release pipeline

Main plan: [plan.md](plan.md)

## Shared contracts

- The executor decision from #285: `python_release_build` and both publish jobs share one executor, the house image `darthjee/circleci_django:0.2.0`, pinned by its multi-arch index digest in `.circleci/config.yml`, run as the `circleci` user. Its Python 3.12 and Poetry 2.5.1 are the ones the tests use, and `twine` comes from the locked `release` group. Rejected: a stock `cimg/python` image (a second toolchain to track).

## Implementation Steps

### Step 1 — Record the executor decision in the spec (spec first)

- In `docs/agents/specs/python-client/packaging.md` > "Trigger and job chain", replace the `**Pending decision** (#282 follow-up): …` paragraph with a `**Decision** (#285): …` paragraph carrying the contract above, the reason (one shared executor keeps the byte-identical check meaningful, as the Node release does) and the rejected alternative.
- In `docs/agents/specs/python-client.md` > "Pending decisions": remove the `#282 follow-up` table row. With no row left, replace the table with one line saying no decision is pending. Add "executor decided by #285" to the release-flow sentence above it, as #285 promised.
- In `docs/agents/specs/python-client/testing.md` near line 429 ("the digest pin is kept for the release executor"), link to the new decision if the sentence otherwise reads as still open.

## Files to Change

- `docs/agents/specs/python-client/packaging.md`: pending paragraph replaced by the decision.
- `docs/agents/specs/python-client.md`: pending row removed, release-flow sentence updated.
- `docs/agents/specs/python-client/testing.md`: link only, if needed.

## Notes

- Do this first: the spec is the source of truth, and `infra` builds against it.
