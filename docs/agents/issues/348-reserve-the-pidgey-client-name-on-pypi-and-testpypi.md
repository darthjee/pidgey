# Issue: Reserve the pidgey-client name on PyPI and TestPyPI

## Description

Row 3 of the Python client breakdown (epic #271, decided in #285). **Maintainer step.** Agents hold no PyPI credential, so this row is not dispatched to an agent.

- Owner: maintainer.
- Depends on: none. Must be done before row 9 (release pipeline).
- Spec: [packaging.md > Name reservation](docs/agents/specs/python-client/packaging.md#name-reservation).

## Problem

The first real PyPI release of the Python client waits on several sub-issues of epic #271 (#274 to #283). Until then, the `pidgey-client` name is open on PyPI and TestPyPI. A pending trusted publisher does not stop anyone else from registering it: only an upload does. The release pipeline (row 9) also needs the project to exist, so that project-scoped API tokens can be created before `0.1.0`.

As of 2026-12-12, `https://pypi.org/pypi/pidgey-client/json` and `https://test.pypi.org/pypi/pidgey-client/json` both return 404: the name is still free.

## Expected Behavior

- `pidgey-client 0.0.0` placeholder uploaded to TestPyPI and PyPI, built outside the repository.
- `0.0.0` yanked on PyPI, so `pip install pidgey-client` never resolves to it.
- The account-wide token used for the upload is deleted.
- Both projects confirmed as owned by the maintainer's 2FA account.

### Verification

Done when all of these hold:

```bash
# PyPI: 0.0.0 exists and is yanked (prints "True")
curl -s https://pypi.org/pypi/pidgey-client/0.0.0/json | python3 -c 'import json,sys; print(json.load(sys.stdin)["urls"][0]["yanked"])'
# TestPyPI: 0.0.0 exists (prints 200)
curl -s -o /dev/null -w "%{http_code}\n" https://test.pypi.org/pypi/pidgey-client/0.0.0/json
# An unpinned install resolves to nothing ("No matching distribution found")
python3 -m pip download --no-deps -d "$(mktemp -d)" pidgey-client
```

- On both `https://pypi.org/manage/project/pidgey-client/collaboration/` and
  `https://test.pypi.org/manage/project/pidgey-client/collaboration/`, the maintainer's account is
  the only owner.
- No API token is left on either account other than ones that already existed.

## Solution

The maintainer follows the runbook below by hand. Agents hold no PyPI credential, so no agent runs the upload. The only agent work is the docs-only PR in [Recording completion](#recording-completion).

### Scope

**In scope (maintainer, by hand):** build the placeholder outside the repository, upload it to
TestPyPI and PyPI, yank it on PyPI, delete the upload tokens, and confirm ownership on both
indexes. Then a small docs-only PR (an agent can write it; see [Recording completion](#recording-completion)).

**Out of scope:**

- The project-scoped TestPyPI and PyPI tokens and the `pidgey-testpypi` / `pidgey-pypi` CircleCI
  contexts. They are step 2 of the
  [first-release checklist](docs/agents/specs/python-client/packaging.md#first-release-010), done
  just before `0.1.0`, not here.
- Anything under `clients/python/`. The placeholder is never committed.
- Typo-variant names (rejected in the spec, [Security](docs/agents/specs/python-client/packaging.md#security)).
- Yanking on TestPyPI. The spec yanks on PyPI only, and TestPyPI is a rehearsal index.

### Alternatives

Settled in [packaging.md > Name reservation](docs/agents/specs/python-client/packaging.md#name-reservation).
Only an upload reserves a PyPI name. Two options were rejected: a pending trusted publisher, and
claiming the name with `0.1.0`. Nothing new here.

### Placeholder contents

Checked locally on 2026-12-12: `python -m build` produces
`pidgey_client-0.0.0-py3-none-any.whl` (metadata only, no module) and
`pidgey_client-0.0.0.tar.gz`, and `twine check` passes on both.

- **Build backend: `setuptools` with `packages = []`.** It builds an empty wheel with no extra
  configuration. `poetry-core` (the real package's backend) fails when the `pidgey_client`
  package it looks for is missing. The placeholder is throwaway, so its backend does not need to
  match the real one.
- **Both an sdist and a wheel**, so either install path sees the yanked `0.0.0`.
- Metadata matches what the real package will declare: MIT license, `requires-python = ">=3.11"`,
  and the repository URLs. The only classifier is `Development Status :: 1 - Planning`. No
  dependencies.

`pyproject.toml`:

```toml
[build-system]
requires = ["setuptools>=69"]
build-backend = "setuptools.build_meta"

[project]
name = "pidgey-client"
version = "0.0.0"
description = "Python client for the Pidgey email API (name reservation placeholder; not usable yet)."
readme = "README.md"
license = "MIT"
requires-python = ">=3.11"
classifiers = ["Development Status :: 1 - Planning"]

[project.urls]
Homepage = "https://github.com/darthjee/pidgey"
Repository = "https://github.com/darthjee/pidgey"

[tool.setuptools]
packages = []
```

`README.md`:

```markdown
# pidgey-client

Placeholder that reserves the `pidgey-client` name. It contains no code.

The real Python client for the Pidgey email API is coming as `0.1.0`:
https://github.com/darthjee/pidgey
```

### Runbook

The spec's 6 steps as a sequence of commands to copy and paste:

```bash
# 0. The name must still be free on both indexes: both must print 404.
for h in pypi.org test.pypi.org; do curl -s -o /dev/null -w "$h %{http_code}\n" "https://$h/pypi/pidgey-client/json"; done

# 1. Build in a throwaway directory, outside the repository.
D="$(mktemp -d)" && cd "$D"
#    write pyproject.toml and README.md from "Placeholder contents" above
python3 -m venv .venv && .venv/bin/pip install -q build twine
.venv/bin/python -m build
.venv/bin/twine check dist/*

# 2. TestPyPI: create an account-wide token at https://test.pypi.org/manage/account/token/
.venv/bin/twine upload --repository testpypi --username __token__ dist/*   # paste the token at the prompt

# 3. PyPI: create an account-wide token at https://pypi.org/manage/account/token/
.venv/bin/twine upload --username __token__ dist/*                         # paste the token at the prompt
```

4. Yank `0.0.0` on PyPI: https://pypi.org/manage/project/pidgey-client/release/0.0.0/ →
   Yank, reason "Name reservation placeholder, not a real release."
5. Delete both tokens, on TestPyPI and on PyPI (account settings → API tokens).
6. Check ownership and run the [verification](#verification), then `rm -rf "$D"`.

The same `dist/` files are uploaded to both indexes and are never rebuilt between uploads.

### Edge cases

- **Name taken before step 0 or between uploads** (an index returns 200 or rejects the upload
  with "name already taken"): stop. Do not fall back to a variant name. Open a new issue to
  reopen the distribution-name decision
  ([Distribution and import names](docs/agents/specs/python-client/packaging.md#distribution-and-import-names), #285),
  which blocks the rest of epic #271.
- **TestPyPI succeeded, PyPI failed** (network, 2FA, or token problem): retry step 3 with the same
  `dist/` files. If it is retried later with a rebuilt placeholder, TestPyPI must not be uploaded
  again, because an index never accepts the same filename twice, even after deletion.
- **Upload succeeded but the yank was forgotten:** the [verification](#verification) catches it.
  Yank before closing the issue.
- **A token leaks or the session ends before step 5:** delete the token as soon as possible. It is
  account-wide, so it can upload to any project on the account.

### Backward compatibility

None: nothing depends on `pidgey-client` on PyPI yet. Under PEP 440, `0.0.0` sorts below `0.1.0`.
Under PEP 592, a yanked release is only picked when pinned exactly (`==0.0.0`), so `0.1.0`
supersedes it with nothing to clean up.

### Security

- **Two tokens.** TestPyPI and PyPI are separate accounts, each with its own account-wide token.
  Each token is created right before its upload and deleted right after (step 5). Neither is
  stored in CircleCI, in a file, or in an environment variable.
- **The token goes only into twine's password prompt** (`--username __token__`). Not on the
  command line (shell history), not in `~/.pypirc`, and not in `TWINE_PASSWORD`.
- **Ownership:** both projects are owned by the maintainer's account, with 2FA, which PyPI
  enforces. **No co-owner** is added now. Per the spec, any co-owner is added explicitly later.
- The placeholder holds no code, so installing it runs nothing.

### Recording completion

- The maintainer closes this issue with a comment giving the date of the upload.
- Then a **docs-only PR**, written by an agent and checked against the
  [verification](#verification) commands (they need no credential), replaces "Not done as of
  2026-12-03" in
  [packaging.md > Name reservation](docs/agents/specs/python-client/packaging.md#name-reservation)
  with "Done on <date> (#348)". This keeps row 9 (the release pipeline) and the first-release
  checklist from reading a stale "pending" line. #286 later copies the fact into the as-built
  `deployment/operations.md`.

## Benefits

- The `pidgey-client` name is held on both indexes for the whole epic, not only from `0.1.0` onwards.
- Project-scoped tokens become possible, so CI can publish `0.1.0` instead of the maintainer doing it by hand ([First release](docs/agents/specs/python-client/packaging.md#first-release-010)).
- A yanked `0.0.0` with no code holds the name without putting anyone who installs it at risk.
