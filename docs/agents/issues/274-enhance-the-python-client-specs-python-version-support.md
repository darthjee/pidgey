# Issue: Enhance the Python client specs: Python version support

## Description

Enhancement sub-issue of epic #271: decide **the Python version support** for the Python client and record the decision in its specs.

- Parent epic: #271 ("Create and publish a Python client for Pidgey").
- Depends on: the *Write the Python client specs* sub-issue of #271 (done in #272).
- Docs only: edits the spec files under `docs/agents/specs/python-client/` and replaces only this sub-issue's **Pending decision** marker in `packaging.md > Python versions`, plus its row in the hub `docs/agents/specs/python-client.md`. No code, CI or agent change.
- Owner: `product-owner`.

## Problem

The minimum Python version, the tested versions and how the floor moves are undecided. Majora (the first consumer) declares `python = "^3.11"` but runs Python 3.12 (its `darthjee/django` images are built on 3.12.16) with Django 5.2.17. The house images `darthjee/python:0.2.0` / `darthjee/circleci_python:0.2.0` run 3.12.16. The Node clients have an explicit policy (`docs/agents/clients.md`, *Node.js version*): a floor, no upper bound, a floor + current CI matrix, and a floor raise at end of life.

## Expected Behavior

- `packaging.md > Python versions` replaces the #274 **Pending decision** marker with the decisions below, in the shape of the Node.js version section of `docs/agents/clients.md`: floor, upper bound, images, CI matrix, floor raise, feature table, rejected alternatives with reasons.
- The hub `docs/agents/specs/python-client.md` no longer lists #274 under *Pending decisions*.
- `development.md` and `testing.md` stop saying the Python version is "not decided here" / "follows #274" as an open item, and point to the decided section instead. Their own markers (#278, #279, #280, #281) stay untouched.
- The constraints handed to #277, #278, #280, #281 and #282 are recorded next to their markers as links (not decisions).
- Every language feature and stdlib API the client may rely on exists on the floor.

## Solution

Context found while enhancing: Majora declares `python = "^3.11"` but runs Python 3.12 (its `darthjee/django` / `darthjee/circleci_django` images are built on 3.12.16) with Django 5.2.17. The house images `darthjee/python:0.2.0` and `darthjee/circleci_python:0.2.0` run 3.12.16. Python 3.15 is released (3.15.2); Django 6.1 supports 3.12–3.15, Django 5.2 LTS supports 3.10+.

### Floor

`requires-python = ">=3.11"`.

- Why 3.11: it matches Majora's declared `^3.11`, so Poetry resolves the dependency with no change in Majora. 3.10 is end of life (October 2026).
- **Rejected:** `>=3.12` (matches every house image, but Poetry refuses to resolve it against Majora's `^3.11` until Majora bumps its constraint); `>=3.10` (end of life).

### Upper bound

None: no `<4`, no cap. With Poetry, an upper cap on a library propagates to every consumer. The trove classifiers list only the tested versions.

**Rejected:** `<4`; a cap at the newest tested minor.

### Development and CI images

The development and "current" CI version is the house version, **3.12**, from `darthjee/python:0.2.0` / `darthjee/circleci_python:0.2.0` (exact image choice and compose service stay with #278 / #281). It follows those images when they move, as the Node clients follow `darthjee/node`. The house version is never below the floor.

### Test matrix

Three versions: the **floor** (`cimg/python:3.11`), the **house** version (3.12), and the **newest stable minor** (`cimg/python:3.15` today). Versions that coincide collapse into one job. Each job runs the full Python checks. Integration tests and the coverage upload run on the house version only (details in #281).

- Why it differs from Node (floor + current only): Python minors remove deprecated APIs every year, and the floor and newest jobs also exercise both Django lines (5.2 LTS on the floor, 6.x on the newest).
- **Rejected:** one job per supported minor (cost, little extra signal); floor + current only (newer minors, which most consumers run, untested).

### Raising the floor

At the latest when the floor reaches end of life (3.11: October 2027), the floor moves to the next minor, provided the house images run it or newer. A floor raise is breaking (rules in #282). Bumping the house version or the newest tested minor is not breaking.

### Language features and stdlib on the floor

The specs carry a table like Node's API table.

| Feature | Since |
| --- | --- |
| `X \| Y` union types, `match` | 3.10 |
| `dataclass(slots=True, kw_only=True)` | 3.10 |
| `typing.Self`, `ExceptionGroup`, `BaseException.add_note` | 3.11 |

Not usable while the floor is 3.11: the `type` statement and PEP 695 generic syntax, `typing.override`, PEP 701 f-strings, `itertools.batched` (all 3.12). Constraint handed to #280: the linter and type checker target the floor (e.g. `py311`).

### Constraints handed to other sub-issues

- #277 (Django): the extra must allow Django 5.2 LTS, the only line supporting the floor; 6.x on 3.12+.
- #278 / #281: images and jobs per the sections above.
- #280: lint / type-check target version = floor.
- #282: a floor raise is a breaking change under the versioning rules.

### Scope

Docs only: replaces the #274 marker in `packaging.md > Python versions`, removes the #274 row from the hub, and adjusts the #274 references in `development.md` and `testing.md`. Nothing is released yet, so no backward-compatibility concern.
