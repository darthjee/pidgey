# Update the cross-references

Turn the remaining #277 pointers in the sibling specs into statements of the decisions, linking to `django.md`.

- `docs/agents/specs/python-client/packaging.md`:
  - **Location** (around line 125): state that the Django backend's module path is `pidgey_client.django` (class `EmailBackend`), instead of "e.g. ... (#277)".
  - **`### Extras`:** state that the extra is named `django` and declares `django>=5.2`, a floor only with no cap, instead of "are #277's".
  - **Constraints handed on** list: remove the "Django extra (#277)" item, or mark it decided with a link.
  - **Build smoke check:** add a link to the "without Django" checks in `django.md` (install the wheel without the extra, assert `django` is not imported, assert the `ImportError` hint).
- `docs/agents/specs/python-client/library.md` (around line 198): replace "The Django backend (#277) may expose it as a setting" with "The Django backend exposes it as `PIDGEY_TOTAL_TIMEOUT` ([django.md](django.md#backend))".
- `docs/agents/specs/python-client/testing.md`:
  - The intro: replace "the Django backend's own tests are pending in django.md" with a link to the Django backend's required test cases.
  - `## Tests`: add those cases to the required-case list (or link to them) so #279 sees them.
  - `## CI`: add the Django matrix constraint (Django 5.2 on Python 3.11, the newest Django on the newest Python) for #281.

## Files to Change
- `docs/agents/specs/python-client/packaging.md` — the extra's name, the module path and the floor, as decided.
- `docs/agents/specs/python-client/library.md` — `total_timeout` exposed as `PIDGEY_TOTAL_TIMEOUT`.
- `docs/agents/specs/python-client/testing.md` — the Django backend test cases and the Django matrix constraint.
