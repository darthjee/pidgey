# Product Owner Plan: Enhance the Python client specs: Python version support

Issue: [274-enhance-the-python-client-specs-python-version-support.md](../../issues/274-enhance-the-python-client-specs-python-version-support.md)

## Overview

Write the decisions of #274 into `docs/agents/specs/python-client/packaging.md` (section
*Python versions*), in the shape of the *Node.js version* section of `docs/agents/clients.md`,
then clean the references to #274 elsewhere in the Python client specs. No code, CI, Docker or
agent file changes.

## Context

Decisions (all from the issue's *Solution*):

- **Floor:** `requires-python = ">=3.11"` (matches Majora's `python = "^3.11"`; Poetry would
  refuse a `>=3.12` library against it). 3.10 is end of life (October 2026).
- **No upper bound** (no `<4`, no cap); trove classifiers list the tested versions only.
- **House version:** 3.12, from `darthjee/python:0.2.0` / `darthjee/circleci_python:0.2.0`
  (3.12.16); it follows those images and is never below the floor. Majora also runs 3.12
  (`darthjee/django` images) with Django 5.2.
- **CI matrix:** floor (`cimg/python:3.11`), house (3.12) and newest stable minor
  (`cimg/python:3.15` today); coinciding versions collapse into one job; each runs the full
  Python checks; integration and coverage upload on the house version only. Differs from Node
  on purpose (yearly removals between Python minors; both Django lines exercised).
- **Floor raise:** at the latest at the floor's end of life (3.11: October 2027), to the next
  minor, provided the house images run it or newer; breaking. Moving the house or newest
  tested version is not breaking.
- **Feature table** for the floor, and the 3.12-only features that are not usable.
- **Rejected:** `>=3.12`, `>=3.10`, `<4` / a cap, one job per minor, floor + current only.
- **Constraints handed on (not decided here):** #277 (extra allows Django 5.2 LTS), #278 /
  #281 (images, jobs), #280 (lint / type-check target = floor), #282 (floor raise is breaking).

## Steps

- [01 — Write the Python versions section](product-owner/01-write-python-versions-section.md)
- [02 — Update the hub](product-owner/02-update-the-hub.md)
- [03 — Point the sibling specs to the decision](product-owner/03-point-sibling-specs-to-the-decision.md)

## Notes

- Do not touch any other sub-issue's **Pending decision** marker (#275 to #284); constraints
  are added as plain sentences or links next to them, never as decisions.
- Keep the spec voice: future tense is avoided, "the client"/"the library", links to
  `clients.md` anchors for the Node model. Wrap lines at about 100 columns like the
  surrounding text.
- Dates are absolute (October 2026, October 2027). Image tags and versions are the ones checked
  on 2026-12-02; say so where the section names `cimg/python:3.15` as "newest today".
