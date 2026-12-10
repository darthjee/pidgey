# Product-owner Plan: Integrations S4b: integration screens

Main plan: [plan.md](plan.md)

## Shared contracts

Document what the frontend builds: the route → page key table, the navigation, the client methods and the redirect targets in [plan.md](plan.md#shared-contracts), and the wording rule. Re-read the frontend diff before finalizing, so the docs describe what was actually built.

## Implementation Steps

### Step 1 — Fold the frontend spec into the frontend docs

- `docs/agents/frontend/screens.md`:
  - update the route table and the **Organization** dropdown;
  - replace the "SMTP connections screens" section with an integrations section (list, create, detail, delete) that holds the connections subsection (nested list and create, per-integration activation and wording, edit at `#/smtp-connections/:id/edit`, redirects to the integration);
  - remove the "#321 pending" note.
- `docs/agents/frontend/layout.md`:
  - the full `IntegrationsClient`;
  - `SmtpConnectionsClient`'s nested `list` and `create` (drop the "removed by #320" caveat);
  - `resources/integrations/`.
- `docs/agents/frontend/testing.md`: the new integration fixtures, the `integrationId` on the SMTP connection fixtures, and an integrations definition of done.

### Step 2 — Close out the slice in the spec and the other as-built docs

- `docs/agents/specs/integrations/frontend.md`: mark the screens built (#321), and record the route decision in place of the "Pending decision".
- `docs/agents/specs/integrations/rollout.md`: S4b built.
- Sweep the docs the fold-in map names (`overview/terminology.md`, `organizations/scope.md`, `organizations/entities.md`, `frontend/api-compatibility.md`) for any frontend text that still names the organization-wide connection list or "the organization's active connection", and reword it per integration.

## Files to Change
- `docs/agents/frontend/screens.md`, `docs/agents/frontend/layout.md`, `docs/agents/frontend/testing.md` — the fold-in.
- `docs/agents/specs/integrations/frontend.md`, `docs/agents/specs/integrations/rollout.md` — status and decision.
- `docs/agents/overview/terminology.md`, `docs/agents/organizations/scope.md`, `docs/agents/organizations/entities.md`, `docs/agents/frontend/api-compatibility.md` — wording, only where needed.

## Notes
- Do not delete `specs/integrations*`: that happens once every slice (through S6) is merged.
- Docs only; no code.
