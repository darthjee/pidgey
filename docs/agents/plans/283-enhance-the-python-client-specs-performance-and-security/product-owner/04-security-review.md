# Security review

Have the `security` agent review the full spec diff of steps 01–03 (token handling, the pool and
fork safety, the body cap, Django debug reports, the client cache). Apply each finding, or record
it under the relevant **Rejected** list with the reason. List the review and its findings in the PR
description. Finally run `grep -rn "#283" docs/agents/specs` and confirm no open "#283's" or
**Pending decision** (#283) remains.

## Files to Change
- Any of the spec files above, per the review's findings.
