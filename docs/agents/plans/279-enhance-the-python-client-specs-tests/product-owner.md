# Product Owner Plan: Enhance the Python client specs: tests

Main plan: [plan.md](plan.md)

## Overview

Write the decided test approach for the Python client into its spec, so the implementation
sub-issues have one source of truth for the framework, the layout, the local test server,
coverage, fast time handling, the Django test setup, the build smoke check and the integration
tests. Every decision keeps its rejected alternatives with the reason, as
`docs/agents/clients.md` does for the Node clients.

## Context

- The issue body ([../../issues/279-enhance-the-python-client-specs-tests.md](../../issues/279-enhance-the-python-client-specs-tests.md),
  section **Solution**) holds the agreed decisions, one `###` subsection per topic. It is the
  content to transcribe; do not re-decide anything.
- Already decided elsewhere and only linked, never restated: the required test cases
  (`library.md`, `errors-and-retry.md`, `packaging.md > Constraints handed on`,
  `django.md > Testing`), the contract test (`library.md > OpenAPI document`), the compose service,
  `python_checks.sh` and the integration placement (`development.md`).
- Still pending and untouched: #280 (lint and types), #281 (CI jobs, the version matrix,
  coverage upload), #282 (releases), #283, #284.
- Spec conventions (hub `python-client.md > Pending decisions`): each sub-issue replaces only its
  own markers; a question touching several files has one owning marker and the others link to it.

## Steps

- [01 — Write the Tests decisions in testing.md](product-owner/01-testing-md-tests.md)
- [02 — Update the cross-references in the other spec files](product-owner/02-cross-references.md)
- [03 — Verify markers and links](product-owner/03-verify.md)

## CI Checks

None apply: CI has no docs or link check, and this change touches only Markdown under
`docs/agents/`. `make tests` is unaffected.

## Notes

- Keep the house style of the spec files: `**Decision:**` paragraphs, short bullets, a
  `**Rejected:**` list per decision, relative links with anchors, lines wrapped near 100
  characters.
- The issue's "Scope boundaries" and "Verifying this issue" subsections are guidance for this
  work, not spec content: they do not go into `testing.md` (only a one-line pointer to what stays
  with #280 and #281 does).
- `testing.md > CI` and its #281 marker stay as they are.
