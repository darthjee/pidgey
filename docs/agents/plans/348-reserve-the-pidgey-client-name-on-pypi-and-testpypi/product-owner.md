# Plan: Reserve the pidgey-client name on PyPI and TestPyPI

Issue: [348-reserve-the-pidgey-client-name-on-pypi-and-testpypi.md](../../issues/348-reserve-the-pidgey-client-name-on-pypi-and-testpypi.md)

## Overview

The reservation itself (build, the two uploads, the yank, deleting the tokens, the ownership
check) is a **maintainer step**. Agents hold no PyPI credential, so no agent runs it. The only
agent work is the docs-only change in the issue's "Recording completion" section: once the
maintainer has done the reservation, `product-owner` checks it is live using the issue's
credential-free verification commands, then replaces the stale "Not done" line in
`packaging.md`.

## Context

- Spec: [packaging.md > Name reservation](../../specs/python-client/packaging.md#name-reservation),
  line 125: "Not done as of 2026-12-03. It is the first prerequisite of the first-release
  checklist. Its date is recorded when it is done, in the change that does it or later in the
  as-built docs (#286)."
- Row 9 (the release pipeline) and the
  [First release](../../specs/python-client/packaging.md#first-release-010) checklist both rely
  on this prerequisite. A stale "pending" line would mislead them.
- As of 2026-12-12, both indexes return 404 for `pidgey-client`: the reservation is not done yet.

## Implementation Steps

### Step 1 — Gate: confirm the reservation is live

The maintainer runs the issue's runbook by hand. This step is **not dispatched**: it only checks
the outcome. Run the issue's verification commands (no credential needed):

```bash
curl -s https://pypi.org/pypi/pidgey-client/0.0.0/json | python3 -c 'import json,sys; print(json.load(sys.stdin)["urls"][0]["yanked"])'   # True
curl -s -o /dev/null -w "%{http_code}\n" https://test.pypi.org/pypi/pidgey-client/0.0.0/json                                             # 200
python3 -m pip download --no-deps -d "$(mktemp -d)" pidgey-client                                                                       # No matching distribution found
```

Take the reservation date from the maintainer's closing comment on #348. If none was left, use
the PyPI `upload_time` of `0.0.0`, read from the same JSON (`urls[0].upload_time`).

**If any check fails** (404 on PyPI, or `0.0.0` not yanked), stop: the maintainer step is not
done. Do not edit any doc, and report the task as blocked on the maintainer. Never mark the
reservation done without proof that it is live.

### Step 2 — Record completion in packaging.md

In `docs/agents/specs/python-client/packaging.md`, under `### Name reservation`:

- Replace the heading line `**Pending maintainer step** (not done yet).` with
  `**Maintainer step** (done on <date>, #348).`
- Replace "Not done as of 2026-12-03." with "Done on <date> (#348): `0.0.0` uploaded to TestPyPI
  and PyPI, and yanked on PyPI."
- Keep the rest of that paragraph (first prerequisite of the first-release checklist, as-built
  docs in #286).

In [First release](../../specs/python-client/packaging.md#first-release-010), step 1
("Prerequisite: the name reservation placeholder is done."), add "(done on <date>, #348)".

Make no other doc changes. The as-built `deployment/operations.md` is #286's job.

## Files to Change

- `docs/agents/specs/python-client/packaging.md` — mark the name reservation done, with its date
  and #348, in "Name reservation" and in "First release" step 1.

## CI Checks

- Docs only: no code jobs apply. Markdown links in the edited lines must still resolve.

## Notes

- Agents must not attempt any upload, token, or PyPI web UI action: none is possible without the
  maintainer's credentials, and the issue keeps them out of scope.
- If `auto-fix-issue` runs before the maintainer has done the reservation, Step 1's gate blocks
  the run on purpose. That is the expected outcome, not a defect.
- If the name was taken by someone else (PyPI returns 200 but the maintainer is not the owner),
  stop and follow the issue's edge case: open a new issue to reopen the distribution-name decision
  (#285).
