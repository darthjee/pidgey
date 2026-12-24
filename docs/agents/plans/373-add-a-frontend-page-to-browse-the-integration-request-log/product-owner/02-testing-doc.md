# testing.md: definition of done and fixtures

Update [testing.md](../../frontend/testing.md).

- **API response fixtures**: add a bullet listing the two new `requestLogs/` fixtures
  (`list.json`, `emptyList.json`), copied from
  [request-logs.md](../../api/endpoints/pidgey-admin/request-logs.md)'s example responses, next
  to the existing Integrations/API tokens fixture bullets — same "hand-maintained copy, synced
  when the API doc example changes" rule.
- **New `## Request log definition of done` subsection**, modeled on the existing Integrations
  and SMTP connections ones: on top of the general [definition of
  done](../../contributing.md#definition-of-done-for-prs), done when:
  - its Jasmine specs use the shared fixtures;
  - [api-compatibility.md](../../frontend/api-compatibility.md) is accurate for the new
    endpoint/client row;
  - a manual end-to-end check in `make dev-up` passes: send a couple of test emails through an
    integration (one that succeeds, one that fails), open the Request log page, confirm both
    rows appear with the right status, filter by that integration, and page through the
    results (if there are enough entries to span a page).

## Files to Change

- `docs/agents/frontend/testing.md` — new fixture bullet, new "Request log definition of done"
  subsection.
