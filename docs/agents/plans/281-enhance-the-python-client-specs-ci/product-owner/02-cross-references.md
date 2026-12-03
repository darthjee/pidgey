# Update the cross-references in the other spec files

Turn every "pending on #281" reference outside `testing.md` into a link to the decision, and record the two changes that #281 makes to earlier decisions.

- **Hub** `docs/agents/specs/python-client.md`: remove the `#281` row from the `## Pending decisions` table. If the "Parity with the Node client is decided" paragraph should list #281's constraints next to the others, add one short sentence: the Django split by Python version in the development group, and `coverage lcov` in `python_checks.sh`, linking `python-client/testing.md#ci`.
- **packaging.md**:
  - line ~130 ("Their CI jobs are in [testing.md](testing.md#ci) (#281)"): keep the link, now pointing at a decision ("decided by #281").
  - line ~171 ("The CI image choices stay with [testing.md](testing.md#ci) (#281)"): the CI images are decided there (`darthjee/circleci_django:0.2.0` for the house version).
  - `### Development dependencies and lock`, **Test tools** bullet: note that `django` (and `django-stubs`) are declared with a Python-version split, linking `testing.md#ci`.
- **development.md**:
  - line ~49 ("The CI images are left to #281 ..."): the house CI image is `darthjee/circleci_django:0.2.0`, decided in `testing.md#ci`.
  - line ~118 ("by CI (#281)"): CI job `clients_python_checks` ([testing.md](testing.md#ci)).
  - `### Makefile targets and scripts`, stage 4 of `python_checks.sh`: add `coverage lcov -o coverage/lcov.info` after `coverage report`, for the Codacy upload ([testing.md](testing.md#ci)).
- **django.md**:
  - line ~58 and line ~227 ("the CI jobs are/stay #281's"): the CI jobs are decided in `testing.md#ci`.
  - line ~247 ("**Django matrix** (constraint for #281)"): keep the constraint, and add how it is met: Django split by Python version in the development group ([testing.md](testing.md#ci)).

## Files to Change

- `docs/agents/specs/python-client.md` — #281 row removed from the pending table, plus an optional constraint sentence.
- `docs/agents/specs/python-client/packaging.md` — two references to the decision, and the Django split in the Test tools bullet.
- `docs/agents/specs/python-client/development.md` — CI image and job references, and `coverage lcov` in `python_checks.sh`.
- `docs/agents/specs/python-client/django.md` — three references to the decision.
