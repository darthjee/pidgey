# Point the sibling specs to the decision

Replace the "follows #274 / not decided here" wording with links to the decided section, and
record the constraints handed on, without touching the other sub-issues' markers:

- `development.md > Development environment`: "The image runs the house Python version, 3.12,
  and the floor is 3.11 ([packaging.md](packaging.md#python-versions))." The #278 marker stays.
- `development.md > Lint and types`: one sentence above the #280 marker: the linter and type
  checker target the floor, Python 3.11 ([packaging.md](packaging.md#python-versions)).
- `testing.md > CI`: "The matrix is the floor (3.11), the house version (3.12) and the newest
  stable minor, with integration and coverage on the house version
  ([packaging.md](packaging.md#python-versions))." The #281 marker stays.
- `django.md`: one sentence above the #277 marker: the supported Django range must include
  Django 5.2 LTS, the only line that runs on the 3.11 floor
  ([packaging.md](packaging.md#python-versions)).
- `packaging.md > Releases`: one sentence above the #282 marker: a floor raise is a breaking
  change ([Python versions](#python-versions)).

Then `grep -n "#274" docs/agents/specs/` must return no "pending"/"not decided" wording.

## Files to Change
- `docs/agents/specs/python-client/development.md` — environment and lint constraints.
- `docs/agents/specs/python-client/testing.md` — CI matrix reference.
- `docs/agents/specs/python-client/django.md` — Django 5.2 LTS constraint.
- `docs/agents/specs/python-client/packaging.md` — breaking floor raise note under Releases.
