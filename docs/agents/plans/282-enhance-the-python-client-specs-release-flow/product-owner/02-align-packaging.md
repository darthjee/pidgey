# Align the rest of packaging.md
Bring the rest of `docs/agents/specs/python-client/packaging.md` in line with the new Releases section:

- **`## Decided` (L11-30):**
  - Add bold one-line bullets with anchor links into Releases: the publishing method (CircleCI with project-scoped tokens, in restricted contexts), the release tag, TestPyPI on every release, the Python release scripts, the changelog, `0.x` versioning, and yank-never-delete.
  - Keep the L16 and L17 bullets, extending them where that helps.
- **Name reservation:**
  - L93-94: replace "#282 can configure a trusted publisher on it directly (no pending publisher)" with a statement that, once the project exists, project-scoped tokens can be created before the first real release ([Releases](#releases)).
  - L104 and L115-116: keep the **Pending maintainer step (not done yet)** heading. Replace L115-116 with: the step was not done as of 2026-12-03. It is the first prerequisite of the [first-release checklist](#releases). Its date is recorded when it is done, in this change or later in the as-built docs (#286).
- **Forward references:**
  - L92, L122-124 (the release tag constraint, now satisfied by `pidgey-client-python-v…`), L182 and L366-369: turn "#282" into "decided by #282, [Releases](#releases)", in the file's prevailing style.
  - Check L366-369 against the issue's breaking list and fix any difference.
- **Development dependencies and lock (L281-298):** add one sentence. `twine` sits in a separate `release` Poetry group, locked in `poetry.lock` and installed only by the publish jobs ([Releases](#releases)).

## Files to Change
- `docs/agents/specs/python-client/packaging.md`: update the Decided list, Name reservation, the forward references, and the release group sentence.
