# Docs

Fold the S2 parts of `specs/integrations/frontend.md` into the as-built docs:

- `docs/agents/frontend/screens.md`, API tokens screens:
  - the integrations multi-select, with preselection of a single integration, the "cannot send now" marker, the empty state and the immutability note;
  - the token list's integrations column;
  - the new revoke wording.
- `docs/agents/frontend/testing.md`: list the new fixtures.
- `docs/agents/frontend/api-compatibility.md`: note that token create now requires `integrationIds`, and that `GET /integrations.json` is consumed.
- `docs/agents/specs/integrations/frontend.md`: replace the preselection **Pending decision** with the decision (preselect exactly one, nothing otherwise), and mark the token create and token list parts as built.

## Files to Change
- `docs/agents/frontend/screens.md`
- `docs/agents/frontend/testing.md`
- `docs/agents/frontend/api-compatibility.md`
- `docs/agents/specs/integrations/frontend.md`
