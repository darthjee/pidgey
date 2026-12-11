# Deployment docs for both modes

Rewrite the docs that say no npm token exists, so they describe both flows and how to choose.

- `docs/agents/deployment/pipeline.md`: the intro ("no npm token is stored anywhere"), the
  Publish script section (remove the `NPM_TOKEN` refusal; steps 6–7 per mode; hints), the ID
  token section (OIDC mode only), Dry run (no credential in either mode), the `pidgey-npm`
  context paragraph (it may hold `NPM_TOKEN`; its restrictions now also guard the token), and
  the release script tests paragraph.
- `docs/agents/deployment/variables.md` (npm context): `NPM_TOKEN` is optional, only in the
  `pidgey-npm` context, never a project variable; present and non-empty selects token mode.
  Recommend a granular access token, read-write on `pidgey-client` and `pidgey-cli` only,
  "bypass 2FA" on, shortest practical expiry.
- `docs/agents/deployment/operations.md`: add "Set up token publishing" (create the token,
  store it in `pidgey-npm`, publishing-access setting "Require two-factor authentication or a
  granular access token with bypass 2FA enabled"; switching flows = add/remove the variable,
  then revoke the token when leaving token mode). In "Set up trusted publishing", replace the
  steps that forbid `NPM_TOKEN` with "remove `NPM_TOKEN` from the context to use OIDC", and say
  "disallow tokens" is only for OIDC-only publishing. Failure table: replace the `NPM_TOKEN is set`
  row with the token-mode auth failure row. Note that token mode can publish the first
  `pidgey-cli` version.
- `docs/agents/deployment/known-gaps.md`: add an entry for token mode (a long-lived secret that
  can publish any version of both packages until revoked or expired; OIDC mode has none), and
  update "npm publishing from CI not exercised yet" to mention both modes.

## Files to Change
- `docs/agents/deployment/pipeline.md`
- `docs/agents/deployment/variables.md`
- `docs/agents/deployment/operations.md`
- `docs/agents/deployment/known-gaps.md`
