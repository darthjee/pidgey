# Plan: Enhance the Python client specs: Django adapter

Issue: [277-enhance-the-python-client-specs-django-adapter.md](../../issues/277-enhance-the-python-client-specs-django-adapter.md)

## Overview
Write the Django backend decisions from the issue's **Solution** into the spec, in the shape the sibling spec files use: a **Decision:** paragraph, then **Rejected:** with each reason. Then clear every "pending" mention of #277 across the Python client specs. The issue's Solution section is the source: copy its decisions faithfully and invent none.

## Context
- The issue's Solution holds every decision:
  - scope boundaries with #283, #279 and #281;
  - packaging: the `[django]` extra with `django>=5.2`, and `pidgey_client.django.EmailBackend`;
  - flat `PIDGEY_*` settings;
  - the message mapping table, including the `email` advisor's corrections;
  - the send semantics, rejected alternatives, edge cases, backward compatibility, required test cases, and logging / fan-out cost.
- #283 keeps its own marker in `django.md > Security and performance` (token setting, debug-report filtering, client reuse). This plan must leave it untouched and only link to it.
- The hub's convention: each sub-issue replaces only its own markers. A question touching several files has one owning marker; the other files link to it.

## Steps

- [01 — Write the Django backend decisions](product-owner/01-write-django-backend-decisions.md)
- [02 — Clear #277 from the hub](product-owner/02-clear-277-from-the-hub.md)
- [03 — Update the cross-references](product-owner/03-update-cross-references.md)

## Notes
- The `email` advisor already reviewed the mapping during `discuss-issue`, and its corrections are in the issue. No further consultation is needed unless the text deviates from the issue.
- Keep the examples to placeholder tokens (`pdg_example…`) and `example.com` hosts (hub convention).
- Write `#283` wherever a decision touches the token or client reuse, rather than deciding it.
- Docs-only change: no `make tests` target covers it. Check the links by hand (relative paths and anchors such as `django.md#backend`, plus any new section anchors you add).
