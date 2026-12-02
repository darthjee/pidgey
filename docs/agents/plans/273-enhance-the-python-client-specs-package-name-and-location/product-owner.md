# Product Owner Plan: Enhance the Python client specs: package name and location

Issue: [273-enhance-the-python-client-specs-package-name-and-location.md](../../issues/273-enhance-the-python-client-specs-package-name-and-location.md)

## Overview
Replace the `#273` **Pending decision** marker in `docs/agents/specs/python-client/packaging.md` with the decisions of the issue, and remove the `#273` row from the hub's pending table. No code, CI or agent change, and nothing is published by this change.

## Context
- The hub `docs/agents/specs/python-client.md` lists every open question in a *Pending decisions* table; each sub-issue replaces its own markers. `#273` owns one marker, in `packaging.md` > *Location and names*.
- PyPI availability was checked on 2026-12-02: `pidgey` is taken (an unrelated galaxy-dynamics library, `1.0.4`); `pidgey-client` is free on PyPI and TestPyPI in every normalized spelling.
- The Node precedent is in `docs/agents/clients.md` (folders, names, the dropped `0.0.0` placeholders, the `pidgey-client-vX.Y.Z` tags); keep its style: a decision, its reasons, then **Rejected:** with reasons.
- The hub's convention: one owning marker per question; other files link to it rather than repeating it. So the constraints handed to #277, #278, #281, #282 and #284 are written as one-line notes linking to their markers, without deciding them.

## Implementation Steps

### Step 1 — Write the decisions in `packaging.md`
In `docs/agents/specs/python-client/packaging.md`, section *Location and names*, keep the introductory paragraph (update it to state the availability check and its date) and replace the `**Pending decision** (#273): …` line with:

1. **Location** — in this repository, `clients/python/`, with the reasons (`make tests`, the `integration_app` stack and `clients_integration` job against the branch's own code, `clients/scripts/`, the specs/agents process; per-package tags already give an independent release cycle; consumers use PyPI). Folder named after the runtime like `clients/nodejs/`; owner left to [#284](../python-client.md#ownership); inner layout left to [#275](#dependencies) and [#278](development.md#development-environment). **Rejected:** a separate repository (#271's research notes), with the reason (duplicated CI/checks/release scripts; integration would need a published Pidgey image, the same reason the Docker-executor integration was rejected in `clients.md`).
2. **Names** — distribution `pidgey-client` (same as the npm library), import package `pidgey_client`; note PyPI name normalization (`pidgey-client` = `pidgey_client` = `pidgey.client`). **Rejected:** `pidgey` as distribution (taken); `pidgey` as import name (collides with the unrelated library's import package in one environment); `pidgey-python`, `pypidgey` (redundant language); `pidgey-mail` (diverges from npm).
3. **Name reservation** — a placeholder `pidgey-client 0.0.0` uploaded by hand to TestPyPI then PyPI: an empty distribution (metadata and a README saying the real client is coming) built from a throwaway local copy, never committed under `clients/python/`; uploaded with an account-wide API token created for this upload only (a project-scoped token needs an existing project) and deleted right after; no token stored in CircleCI or committed; `0.0.0` yanked on PyPI right after so `pip install pidgey-client` never resolves to it; the first real release supersedes it, and #282 can then configure a trusted publisher on the existing project. Explain why it differs from npm (the first PyPI release waits on #274–#283; a pending publisher does not stop anyone registering the name). **Rejected:** claiming the name with the first release; a pending trusted publisher only.
   - Add the procedure as a **pending maintainer step** (a short numbered list: build the placeholder in a temporary directory with `python -m build`; `twine upload --repository testpypi dist/*`; `twine upload dist/*`; yank `0.0.0` on PyPI's web UI; delete the token; confirm both projects are owned by the maintainer's 2FA account). State that this change performs no upload, and that #282 marks the step done, with its date, when it writes [Releases](#releases).
4. **Constraints for other sub-issues** — one line each, linking to the owning marker: the Python release tag must not reuse the npm `pidgey-client-vX.Y.Z` pattern ([Releases](#releases), #282); the Django backend module lives under `pidgey_client` ([django.md](django.md#backend), #277); how `python` joins `clients/scripts/checks.sh` ([development.md](development.md#development-environment), #278; [testing.md](testing.md#ci), #281).
5. **Security** — PyPI and TestPyPI projects owned by the maintainer's account (2FA enforced by PyPI), co-owners added explicitly; no defensive registration of typo variants (normalization covers `-`/`_`/`.`/case; PyPI policy discourages squatting).

Keep the *Decided* list at the top of the file unchanged, except adding one bullet each for the location and the names if that reads better than leaving them only in the section. Placeholder tokens and `example.com` hosts only in any example.

### Step 2 — Update the hub
In `docs/agents/specs/python-client.md`:
- remove the `#273` row of the *Pending decisions* table;
- in the *Files* table, keep the `packaging.md` row's description accurate (it already lists location, names and reservation);
- wherever the hub mentions where the package lives or what it is called, use `clients/python/` and `pidgey-client` / `pidgey_client` (today it says neither; add nothing beyond what is needed).
Check every file under `docs/agents/specs/python-client/` for a package path or name, and align any to `clients/python/`, `pidgey-client`, `pidgey_client` (none exist as of the plan; the check guards against drift).

## Files to Change
- `docs/agents/specs/python-client/packaging.md` — replace the `#273` marker in *Location and names* with the decisions, the rejected alternatives, the pending maintainer step and the constraints for other sub-issues.
- `docs/agents/specs/python-client.md` — remove the `#273` row of the pending table.

## Notes
- Verification by review: `grep -rn '(#273)' docs/agents/specs/` returns nothing; every relative link added resolves (anchors `#releases`, `#dependencies`, `django.md#backend`, `development.md#development-environment`, `testing.md#ci`, `../python-client.md#ownership`).
- Do not decide anything owned by another marker (tag pattern, build backend, layout, agent, checks): link to it.
- `docs/agents/clients.md` is **not** edited here; it absorbs the spec in #286.
- No CI job checks docs; no test command applies.
