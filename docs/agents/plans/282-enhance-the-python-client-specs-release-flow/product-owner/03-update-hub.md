# Update the hub
Update `docs/agents/specs/python-client.md`:

- **L42-43:** replace "The mechanism is pending" with a short summary and a link to [packaging.md > Releases](python-client/packaging.md#releases): CircleCI with project-scoped tokens, the tag `pidgey-client-python-vX.Y.Z`, and TestPyPI on every release.
- **L100-108 (the intro that lists the decided sub-issues):** add a one-line #282 entry in the same style as the others.
- **L112:** delete the #282 row from the `## Pending decisions` table, leaving #283 and #284. If the step-01 Notes forced a narrow follow-up Pending decision on the executor image, add a row for that one instead, worded narrowly.

## Files to Change
- `docs/agents/specs/python-client.md`: update the summary bullet and the intro, and remove the #282 pending row.
