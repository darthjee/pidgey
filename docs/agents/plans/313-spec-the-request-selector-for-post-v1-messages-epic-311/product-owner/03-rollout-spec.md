# Update the rollout spec
Update `specs/integrations/rollout.md` now that #313 is decided.

- **Backward compatibility:** say the selector is the optional `integration` body field and the S5 client change is a minor release of `pidgey-client` and `pidgey-cli` (the CLI requires the new library), with the changelogs stating the minimum server version.
- **Slices table and text:** S5 no longer waits on #313; remove "once #313 is closed", but keep that the implementation sub-issues are created with `/arcanum-split-issue 311`. State whether the decision reshapes S3 or S5: it does not reshape S3 (resolution already has the selector filter); S5 owns the validation, the `422` code, the fingerprint change, the OpenAPI document and both clients.
- **S5 section:** replace the generic text with the concrete scope (backend validation and `UNKNOWN_INTEGRATION`, fingerprint, `source/openapi/v1.json` and regenerated types, `pidgey-client` field and `MESSAGE_FIELDS`, `pidgey-cli --integration`, docs, infra for the client checks), and the lines "backend, nodejs, cli, infra" owners stay.
- **Migration sequence:** change "None expected; depends on #313" to "None".
- **Rollback:** add that after a rollback to a server without the selector the field is ignored and a retry with the same key answers `422 IDEMPOTENCY_KEY_REUSED`.

## Files to Change
- `docs/agents/specs/integrations/rollout.md` — as above.
