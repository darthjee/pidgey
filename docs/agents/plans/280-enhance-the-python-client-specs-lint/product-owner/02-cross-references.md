# Update the cross-references in the other spec files and the hub

Point every other #280 reference at the decision written in step 01.

1. **`library.md > OpenAPI document`**:
   - In the "Generated types" bullet, add the two generator flags to the invocation:
     `--formatters ruff-check ruff-format`, which formats with the project's ruff
     configuration, and `--disable-timestamp`, which keeps the up-to-date check byte-stable.
     Link to [development.md > Lint and types](development.md#lint-and-types).
   - In **Rejected**, change "No types at all: the package ships `py.typed` if #280 says so" so
     it states that the package ships `py.typed` (decided by #280), keeping the link.
2. **`packaging.md > Constraints handed on`**: replace the "**Locked development tools** (#280)"
   question with the answer: `ruff`, `mypy` and `django-stubs`, pinned exactly in the
   development group (decided by #280), with the link. Leave line ~165 (the floor sentence) as is.
3. **`testing.md`**:
   - Around line 72, change "The linter, formatter and type checker stay with #280" to point to
     the decision ("are decided by #280 in [development.md > Lint and types](…)"). Keep the
     #281 part.
   - In `### Build smoke check`, step 2 (expected-file lists): add that the lists include
     `pidgey_client/py.typed`, so a missing marker fails the check.
4. **Hub `docs/agents/specs/python-client.md`**:
   - Remove the `#280` row from the pending-decisions table.
   - In the constraints paragraph (~line 104), which lists constraints handed to open
     sub-issues, move the generator and `jsonschema` item out of the open list. Restate it as
     decided, in the same way the paragraph already phrases the #279 and #277 items: the type
     generator, `jsonschema`, ruff, mypy and `django-stubs` are development dependencies,
     decided by #280. Keep the link to `development.md#lint-and-types`.

## Files to Change

- `docs/agents/specs/python-client/library.md`: generator flags, the `py.typed` rejected bullet.
- `docs/agents/specs/python-client/packaging.md`: the "Locked development tools" item.
- `docs/agents/specs/python-client/testing.md`: the #280 pointer, and `py.typed` in the
  expected-file lists.
- `docs/agents/specs/python-client.md`: the #280 row and constraint pointer.
