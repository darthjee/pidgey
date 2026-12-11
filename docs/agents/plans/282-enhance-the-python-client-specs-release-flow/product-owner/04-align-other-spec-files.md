# Align the other spec files
Turn the remaining "(#282)" forward references into decided links, in the "(decided by #282, [packaging.md > Releases](packaging.md#releases))" style. Change no meaning beyond that:

- `development.md` L184: when the floor moves (#282).
- `django.md` L268: "#282's versioning rules apply".
- `testing.md`:
  - L244: the file lists guard the release.
  - L271-272: `twine check` belongs to the release.
  - L343-345: the release and publish jobs, images and contexts. Name the three jobs and the two contexts. For images, follow the Notes in [product-owner.md](../product-owner.md).
  - L485-487: `release_checks` gates the PyPI release. Say that `python_release_build` requires `*release_checks`.

`library.md` and `errors-and-retry.md` have no relevant mentions and stay unchanged.

## Files to Change
- `docs/agents/specs/python-client/development.md`: link the floor-move reference to Releases.
- `docs/agents/specs/python-client/django.md`: link the versioning-rules reference to Releases.
- `docs/agents/specs/python-client/testing.md`: update the release references at L244, L271-272, L343-345 and L485-487.
