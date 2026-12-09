# Update the docs index and check consistency
- `docs/agents/specs.md`: change the `integrations` row so it no longer says the selector is owned by #313 (it is decided; implementation is slice S5).
- Search `docs/agents/` for remaining `#313` and `Pending decision` mentions about the selector or the key scope (`grep -rn "313" docs/agents/specs docs/agents/specs.md`) and resolve each one; the Python client spec needs no change (#315).
- Check that every relative link and anchor touched still resolves (`#request-selector`, `#no-candidate-failure`, `#idempotency-key`).
- Re-read the sending spec end to end for contradictions with the decisions (status codes, messages, field name).

## Files to Change
- `docs/agents/specs.md` — the `integrations` row.
