# Issue: Enhance the Python client specs: package name and location

## Description

Enhancement sub-issue of epic #271: decide **the package location, its PyPI distribution name, its import name and how the name is reserved** for the Python client, and record the decisions in its specs.

- Parent epic: #271 ("Create and publish a Python client for Pidgey").
- Depends on: the *Write the Python client specs* sub-issue of #271 (merged: `docs/agents/specs/python-client.md` and `docs/agents/specs/python-client/` exist).
- Docs only: edits `docs/agents/specs/python-client/packaging.md` (the owning **Pending decision** marker, section *Location and names*) and removes the `#273` row of the pending table in the hub `docs/agents/specs/python-client.md`. No code, CI or agent change.
- Owner: `product-owner`.

## Problem

Where the Python client lives and what it is called is undecided. Epic #271's research notes recommend a repository of its own; `docs/agents/clients.md` says other-language clients live in their own folder under `clients/`. The PyPI distribution name and the import name are open, and the name should be reserved early.

**PyPI availability (checked 2026-12-02):** `pidgey` is taken on PyPI and TestPyPI by an unrelated library (galaxy dynamics, `1.0.4`). `pidgey-client` is free on both, in every spelling PyPI normalizes to it (`pidgey-client`, `pidgey_client`, `pidgey.client`), and so are `pidgeyclient`, `pidgey-python`, `pypidgey` and `pidgey-mail`.

## Expected Behavior

- `packaging.md` > *Location and names* replaces the `#273` marker with the decisions below (location, distribution name, import name, name reservation), each with its reasons and its rejected alternatives, as `docs/agents/clients.md` records them for the Node clients.
- The hub `docs/agents/specs/python-client.md` no longer lists `#273` in its pending table.
- The constraints this issue hands to other sub-issues are written as links to their owning markers, without deciding them (one owning marker per question, as the hub's conventions require).
- Every path to the package in the spec files is `clients/python/`.
- The placeholder upload is written as a pending maintainer step with its commands; the PR itself publishes nothing.
- Verified by review: no `Pending decision** (#273)` remains under `docs/agents/specs/`.

## Solution

### Location

**Decision:** in this repository, in `clients/python/`.

- Reuses what the Node clients have: `make tests` as the single check command, the `integration_app` stack and the `clients_integration` job (integration against a real Pidgey built from the same branch), `clients/scripts/`, and the specs/agents process under `docs/agents/`.
- An independent release cycle does not need a separate repository: each package is already released on its own, by its own tag.
- Consumers (Majora first) depend on it through PyPI, so where the source lives does not affect them.
- The folder is named after the runtime, like `clients/nodejs/`. The owning agent is decided by #284; the layout inside the folder (`src/` layout, `pyproject.toml`) by #275 and #278.

**Rejected:** a separate repository (the recommendation of #271's research notes): it duplicates CI, checks and release scripts, and its integration tests would need a published Pidgey image instead of the branch's own code, the reason the Docker-executor integration setup was rejected for the Node clients.

### Distribution and import names

**Decision:** distribution `pidgey-client` (the same name as the npm library), import package `pidgey_client`.

- One name across npm and PyPI for the same role; `pip install pidgey-client` → `import pidgey_client` is predictable.

**Rejected:**

- `pidgey` as the distribution name: taken on PyPI.
- `pidgey` as the import name (with another distribution name): it collides with the unrelated `pidgey` library's import package when both are installed.
- `pidgey-python`, `pypidgey`: the language in the name is redundant on PyPI. `pidgey-mail`: diverges from the npm name.

### Name reservation

**Decision:** reserve the name now with a placeholder `pidgey-client 0.0.0`, uploaded by hand to **TestPyPI and PyPI**.

- An empty distribution (metadata and a README saying the real client is coming), built from a throwaway local copy, never committed under `clients/python/`.
- Uploaded by the maintainer with a short-lived API token created for this upload only and deleted right after. No token is stored in CircleCI or committed.
- `0.0.0` is **yanked** on PyPI right after the upload, so `pip install pidgey-client` never resolves to it. The first real release (mechanism from #282) supersedes it.
- With the project existing, #282 can configure a trusted publisher on it directly (no pending publisher).
- The spec records the steps (build, upload to TestPyPI then PyPI, yank, delete the token) as a **pending maintainer step**: this issue's PR does not perform the upload (agents hold no PyPI credential). The maintainer uploads when ready, and #282 marks the step as done (with the date) when it writes the release section, so #286 can fold it into the as-built docs.

**Why it differs from npm:** the npm `0.0.0` placeholders were dropped because `0.1.0` was published by hand soon after. Here the first PyPI release waits on several sub-issues (#274–#283), and a PyPI pending publisher does not stop someone else from registering the name: only an upload reserves it.

**Rejected:** claiming the name with the first release (the name stays open for the whole epic); a pending trusted publisher only (it does not reserve the name).

### Constraints handed to other sub-issues

- **Release tag (#282):** the npm library is released by `pidgey-client-vX.Y.Z` tags, so the Python package must not reuse that pattern although its distribution name is the same.
- **Django backend module path (#277):** under `pidgey_client` (e.g. `pidgey_client.django`).
- **Checks (#278, #281):** `clients/scripts/checks.sh` loops over `nodejs cli`; how `python` joins the checks is decided there.

### Security

- The PyPI and TestPyPI projects are owned by the maintainer's account (PyPI enforces 2FA); any co-owner is added explicitly.
- No defensive registration of typo variants: PyPI normalization already covers `-`, `_`, `.` and case, and PyPI policy discourages squatting.

### Backward compatibility

Nothing is published yet.

## Benefits

- Unblocks the sub-issues that need a path or a name (#275, #277, #278, #282, #284).
- Once the placeholder is uploaded, nobody else can take the name `pidgey-client` while the epic is in progress.
