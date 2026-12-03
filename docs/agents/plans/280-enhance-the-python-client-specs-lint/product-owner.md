# Product Owner Plan: Enhance the Python client specs: lint

Main plan: [plan.md](plan.md)

## Overview

Write the decided static checks of the Python client into its spec, so the implementation
sub-issues have one source of truth:

- ruff as the linter and formatter, with its rule set;
- mypy `--strict` with `django-stubs`, with the tests checked loosely;
- the formatting of the generated `_types_v1.py` (ruff, `--disable-timestamp`);
- `py.typed`;
- the order of the checks in `python_checks.sh`, and the fix command;
- the locked development tools and the cache folders.

Every decision keeps its rejected alternatives with the reason, as `docs/agents/clients.md`
does for the Node clients.

## Context

- The issue body ([../../issues/280-enhance-the-python-client-specs-lint.md](../../issues/280-enhance-the-python-client-specs-lint.md),
  section **Solution**) holds the agreed decisions, one `###` subsection per topic. It is the
  content to transcribe; do not re-decide anything. The tool versions it quotes are those of the
  2026-12-03 verification, not pins: the spec says "pinned exactly by `poetry.lock`" and names
  no version.
- References to #280 today:
  - `development.md:119`: step 3 of `python_checks.sh`, "pending, #280";
  - `development.md:171`: the marker;
  - `library.md:276`: "the package ships `py.typed` if #280 says so";
  - `packaging.md:165`: the floor sentence, which stays (it only links);
  - `packaging.md:360`: "Locked development tools (#280)";
  - `testing.md:72`: "The linter, formatter and type checker stay with #280";
  - hub `python-client.md:104`: the constraint pointer;
  - hub `python-client.md:109`: the pending-table row.
- Still pending and untouched: #281 (CI jobs), #282 (releases), #283, #284.
- Spec conventions (hub `python-client.md > Pending decisions`): each sub-issue replaces only its
  own markers; a question touching several files has one owning marker and the others link to it.

## Steps

- [01 — Write the Lint and types decisions in development.md](product-owner/01-development-md-lint-and-types.md)
- [02 — Update the cross-references in the other spec files and the hub](product-owner/02-cross-references.md)
- [03 — Verify markers and links](product-owner/03-verify.md)

## CI Checks

None apply: CI has no docs or link check, and this change touches only Markdown under
`docs/agents/`. `make tests` is unaffected.

## Notes

- Keep the house style of the spec files:
  - `**Decision:**` paragraphs and short bullets;
  - a `**Rejected:**` list per decision;
  - relative links with anchors;
  - lines wrapped near 100 characters.
- The issue's "Scope, compatibility, security, performance" subsection is guidance for this
  work, not spec content. Only its security and performance facts may go into the spec, as
  short bullets.
- `testing.md > CI` and its #281 marker stay as they are. The CI matrix running these checks on
  each Python version is stated as a fact of `python_checks.sh`, with no CI job named.
