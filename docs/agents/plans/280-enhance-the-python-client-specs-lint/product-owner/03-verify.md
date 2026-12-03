# Verify markers and links

Check the result by hand. CI has no docs check.

1. `grep -rn "#280" docs/agents/specs/` shows no pending marker or "pending" wording for #280.
   Only "decided by #280"-style references remain.
2. `grep -rn "Pending decision" docs/agents/specs/python-client*` still lists #281, #282, #283
   and #284, unchanged.
3. Every relative link and anchor added or changed resolves:
   - `development.md#lint-and-types`;
   - `library.md#openapi-document`;
   - `testing.md#build-smoke-check`;
   - any new subsection anchors in `development.md`.
4. The TOML blocks in `development.md` match the issue's Solution exactly (rules, ignores, mypy
   overrides).
5. `make tests` is unaffected (docs only); no file outside `docs/agents/specs/` is changed.

## Files to Change

- None (verification only).
