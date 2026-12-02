# Write the Python versions section

In `docs/agents/specs/python-client/packaging.md`, section `## Python versions`, keep the
introductory paragraph (the Node model and what this section owns) and replace the line
`**Pending decision** (#274): ...` with the decision, mirroring `docs/agents/clients.md`
*Node.js version*:

1. Lead sentence: the package declares `requires-python = ">=3.11"`, and its README says
   "Python 3.11 or later".
2. Bullets:
   - **No upper bound** (no `<4`, no cap): with Poetry, a cap on a library propagates to every
     consumer. The trove classifiers list only the tested versions.
   - **Why 3.11:** Majora declares `python = "^3.11"`; a `>=3.12` library would make Poetry
     refuse the dependency until Majora changes its constraint. 3.10 is end of life
     (October 2026).
   - **Feature table** (`| Feature | Since |`): `X | Y` unions and `match` (3.10);
     `dataclass(slots=True, kw_only=True)` (3.10); `typing.Self`, `ExceptionGroup`,
     `BaseException.add_note` (3.11). Then one sentence: not usable while the floor is 3.11 —
     the `type` statement and PEP 695 generic syntax, `typing.override`, PEP 701 f-strings,
     `itertools.batched` (all 3.12). The linter and type checker target the floor (link to
     [development.md](development.md#lint-and-types), #280).
   - **Images (house version):** 3.12, from `darthjee/python:0.2.0` (development) and
     `darthjee/circleci_python:0.2.0` (CI), both 3.12.16; Majora's `darthjee/django` images
     run 3.12 too. The house version follows those images when they move and is never below
     the floor. Image and service choices stay with #278 / #281.
   - **CI matrix:** floor (`cimg/python:3.11`), house (3.12) and newest stable minor
     (`cimg/python:3.15` as of 2026-12-02); coinciding versions collapse into one job. Each
     runs the full Python checks; integration tests and the coverage upload run on the house
     version only. Why it differs from Node: Python minors remove deprecated APIs every year,
     and the floor and newest jobs exercise both Django lines (5.2 LTS on 3.11, 6.x on 3.15).
     **Rejected:** one job per supported minor; floor + current only.
   - **Raising the floor:** at the latest when the floor reaches end of life (3.11: October
     2027), the floor moves to the next minor, provided the house images run it or newer. A
     floor raise is breaking (versioning rules in [Releases](#releases), #282). Moving the
     house version or the newest tested minor is not breaking.
   - **Rejected:** `>=3.12` (Majora's Poetry constraint, above); `>=3.10` (end of life).
3. Add `- **Python 3.11 or later**, no upper bound ([Python versions](#python-versions)).` to
   the `## Decided` list at the top of the file.

## Files to Change
- `docs/agents/specs/python-client/packaging.md` — `## Decided` bullet; `## Python versions`
  marker replaced by the decision.
