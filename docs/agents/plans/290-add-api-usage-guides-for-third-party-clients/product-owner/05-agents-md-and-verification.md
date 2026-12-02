# AGENTS.md and verification

Register the guides and run the issue's manual verification.

1. `AGENTS.md`:
   - "Documentation entry point" sentence: the area docs under `docs/agents/` stay the entry point for work on the codebase; `docs/guides/` (indexed by `docs/README.md`) is the entry point for consumers of Pidgey.
   - Rule 2: when a change alters behaviour or a decision, update the affected docs in `docs/agents/` in the same change set, and, when it alters the public `/v1` surface or the token-acquisition path, the affected files of `docs/guides/pidgey-api/` too.
   - One new row in the `Documentation` table: `| [Pidgey API guide](docs/guides/pidgey-api/README.md) | Consumer-facing guide for third-party client authors: tokens, sending, idempotency, errors, retries, limits. |`.
   - No change to `docs/agents/specs.md`.
2. Verification (issue "Testing" items 1, 2, 6), recorded in the PR description:
   - Every relative link and anchor in the seven files and `docs/README.md` resolves (check with a short script over the Markdown, not by eye).
   - Walk `docs/agents/api/endpoints/sending.md` and `docs/agents/email/failures.md`; every field, header, status and code is in the guides or listed as deliberately excluded with a reason.
   - `docs/README.md` lists all seven files; the `AGENTS.md` row links to an existing path.
   - `grep` the tree for `docs/agents`, `github.com/`, `http://` (other than `localhost`/`127.0.0.1`) and any `pdg_` value other than the `pdg_example…` placeholder: all must be absent.
   - List which examples came from a captured run and which are contract shapes.

## Files to Change
- `AGENTS.md` — entry-point sentence, rule 2, Documentation row.
