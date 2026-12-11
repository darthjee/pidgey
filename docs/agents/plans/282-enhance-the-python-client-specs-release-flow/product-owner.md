# Product Owner Plan: Enhance the Python client specs: release flow

Main plan: [plan.md](plan.md)

## Overview
All decisions are already made in the issue's `## Solution`. Copy them into the spec, following the local convention (`**Decision:**`, then `**Rejected:**` with a reason for each item). Resolve every #282 forward reference in the python-client spec, and fix the two lines that the decisions contradict. Consult `infra` on CI wording (job names, the `*release_checks` anchor, executor image). Do not decide anything the issue leaves open; see Notes.

## Context
- `packaging.md` has one marker, `**Pending decision** (#282)`, at the end of `## Releases` (L381-389, the last section). Its `## Decided` list (L11-30) holds only "Published on PyPI" (L16) and "Dry run on TestPyPI" (L17) for releases.
- Contradictions to fix:
  - `packaging.md` L93-94 says #282 "can configure a trusted publisher". The issue rejects Trusted Publishing.
  - `packaging.md` L115-116 says #282 marks the name reservation done, with its date. The issue says the step is still pending as of 2026-12-03, and the date is recorded in this PR or in #286.
- Hub `python-client.md`:
  - L42-43 says "The mechanism is pending".
  - L100-108 is the intro that lists the decided sub-issues.
  - L112 is the #282 row of the pending table (L110-115).
- Facts checked against the repo, all consistent with the issue:
  - The tag filters in `.circleci/config.yml`: L408-425.
  - `RELEASE_TAG_PATTERN` in `clients/scripts/release_lib.sh:13`.
  - The changelog format in `clients/nodejs/CHANGELOG.md` L1-8.

## Steps

- [01 — Write packaging.md > Releases](product-owner/01-write-releases-section.md)
- [02 — Align the rest of packaging.md](product-owner/02-align-packaging.md)
- [03 — Update the hub](product-owner/03-update-hub.md)
- [04 — Align the other spec files](product-owner/04-align-other-spec-files.md)

## CI Checks
- None. These are Markdown files under `docs/agents/`, and no CI job lints them. Check the links by hand: every relative link and `#anchor` you add or change must resolve.

## Notes
- **Executor image (gap in the issue):**
  - `testing.md` L343-345 hands "the PyPI release and publish jobs, their images and contexts" to #282.
  - `testing.md` L385-387 keeps "the digest pin … for the release executor, where byte-identical packing matters".
  - The issue names no image for `python_release_build` and the publish jobs.
  - Do not invent one. Ask `infra` whether an existing decision in `testing.md` or `clients.md` already settles it (for example, a release executor rule that also covers Python).
  - If one does, state it with a link to that decision.
  - If none does, add one narrow `**Pending decision** (#282 follow-up)` on the image and digest pin under Releases. Report it in the hand-back so the architect can raise it with the user.
- **Check-job wording:** the issue says `python_release_build` "requires the Python check jobs (#281) and `clients_integration`". Write this as `requires: *release_checks`, the existing anchor (`.circleci/config.yml:428`). Per `testing.md` L485-487, it includes `clients_python_checks`, so the wording matches `testing.md`.
- **Entry script:** where the issue says "the Python checks entry script (#278)", name it: `clients/scripts/python_checks.sh` ([development.md](../../specs/python-client/development.md#makefile-targets-and-scripts)).
- Leave the untracked issue draft `docs/agents/issues/282-…md` as is. Issue files are not tracked in this repo.
- Do not touch `docs/agents/deployment/` or `docs/agents/clients.md`. The issue lists their updates as later as-built work (the implementation, or #286).
