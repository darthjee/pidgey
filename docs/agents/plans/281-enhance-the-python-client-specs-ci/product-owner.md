# Product-owner Plan: Enhance the Python client specs: CI

Main plan: [plan.md](plan.md)

## Overview

Record #281's decisions (approved in the issue, section **Solution > Decisions**) in the Python client specs. `product-owner` owns the edit and consults `infra` only if a CircleCI detail in the issue turns out to be wrong against `.circleci/config.yml`. The issue file is the source of the content: copy its decisions and rejected alternatives, rewritten in the specs' style (short decision blocks, `**Decision:**` then `**Rejected:**`, relative links).

## Context

- The marker lives at the end of `testing.md` (`## CI`), after the matrix and Django-matrix paragraphs that are already decided (packaging.md, django.md).
- The hub `docs/agents/specs/python-client.md` lists #281 in its pending table (`| #281 | Which CircleCI jobs ... |`).
- Several spec files say the CI jobs or images are "left to" / "stay with" #281. Once decided, they should link to `testing.md#ci` as a decision, not as pending.
- Facts checked on 2026-12-03 and recorded in the issue: `darthjee/circleci_django:0.2.0` (Python 3.12.16, Poetry 2.5.1, no Django), `cimg/python:3.11.18` and `cimg/python:3.15.2` (Poetry 2.5.1), all with git and the `circleci` user.

## Steps

- [01 — Write the CI decision in testing.md](product-owner/01-testing-ci-section.md)
- [02 — Update the cross-references in the other spec files](product-owner/02-cross-references.md)
- [03 — Verify](product-owner/03-verify.md)

## CI Checks

- Docs only: no CircleCI job covers `docs/agents/specs/`. `make tests` is not affected, and no local command applies beyond the checks in step 03.

## Notes

- Keep the decisions as the issue states them: the three images by exact tag, the Django/django-stubs split by Python marker, integration inside `clients_integration`, `coverage lcov` and the upload from the house job only, and `clients_python_checks` in `coverage_final`, `clients_integration` and `release_checks`.
- The implementation of these decisions (`.circleci/config.yml`, `python_checks.sh`, `pyproject.toml`) belongs to the epic's implementation work, not to this issue.
- Do not touch the markers of #282, #283 or #284.
