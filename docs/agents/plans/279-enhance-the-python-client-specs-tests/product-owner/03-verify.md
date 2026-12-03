# Verify markers and links

Check the result before handing it over:

- `grep -rn "#279" docs/agents/specs/` shows no `**Pending decision** (#279)` marker and no
  "pending, #279" wording; remaining mentions only attribute a decision ("decided by #279").
- The hub's pending table has no #279 row; the #280–#284 rows and markers are untouched, and
  `testing.md > CI` still holds the #281 marker.
- Every relative link and anchor added or changed resolves: check each `(...md#anchor)` against
  the headings of the target file (GitHub slug rules: lowercase, spaces to `-`, punctuation
  dropped).
- Every decision subsection in `testing.md` has its `**Rejected:**` list with reasons.
- No real token, host or Majora value in examples (`pdg_example…`, `example.com`, `127.0.0.1`
  only).

## Files to Change

- None beyond fixes to the files of steps 01 and 02 found by these checks.
