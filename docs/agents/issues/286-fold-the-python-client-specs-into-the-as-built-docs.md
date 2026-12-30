# Fold the Python client specs into the as-built docs

## Context

Final sub-issue of epic #271 ("Create and publish a Python client for Pidgey"): fold the Python
client specs into the as-built docs and remove them, as #229 did for the Node client.

`docs/agents/specs/python-client.md` and `docs/agents/specs/python-client/` are temporary:
`docs/agents/specs.md` says a spec is removed once the as-built docs of its area cover it. Without
this step, two sources describe the Python client and drift apart.

Every implementation sub-issue of #271 is closed. State on 2026-12-30: the first release of the
Python client has not reached the indexes. The release PR of #355 is merged, but no
`pidgey-client-python-v*` tag exists on `origin` and PyPI and TestPyPI serve only the `0.0.0`
name placeholder. The as-built docs must say so, and keep what is needed to publish `0.1.0`.

- Parent epic: #271.
- Owner: `architect` (coordinates; each file is edited by its owner).
- Docs only.

## What needs to be done

Compare each spec file with the code and the as-built docs, move what is missing into the
as-built docs, then delete the specs.

- The as-built docs describe the Python client as built: `docs/agents/clients/python.md`
  (including the Django backend), indexed from `docs/agents/clients.md`, whose folder table,
  stack, checks, testing, CI and releases sections cover Python, and whose "Other languages"
  non-goal is updated.
- `docs/agents/deployment/` covers the PyPI release chain, if not already done.
- The spec files are deleted and their row removed from the `## Specs` table of
  `docs/agents/specs.md`.
- Every reference to the removed spec files (docs, `.claude/agents/`, changelog, comments in
  configuration files) is repointed to the as-built docs or removed.
- Nothing in the specs that is still true is lost; anything no longer true is not copied.

## Acceptance criteria

- [ ] `docs/agents/clients/python.md` and `docs/agents/clients.md` cover the Python client and its
      Django backend as built, including the release state above.
- [ ] `docs/agents/deployment/` covers the PyPI release chain.
- [ ] `docs/agents/specs/python-client.md` and `docs/agents/specs/python-client/` are deleted, and
      their row is removed from `docs/agents/specs.md`.
- [ ] No file in the repository (outside closed issue files) references the removed spec files.
- [ ] No still-true content of the specs is lost.
