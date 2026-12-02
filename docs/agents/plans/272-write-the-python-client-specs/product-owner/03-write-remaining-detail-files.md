# Write the Django, packaging, development and testing files

`docs/agents/specs/python-client/django.md`:
- Decided: an optional Django email backend, a `django.core.mail.backends.base.BaseEmailBackend` subclass shipped with the library as an optional extra; Django is imported only by that module, so the core client never needs Django; a Django project switches with settings only.
- `**Pending decision** (#277)`: extra name and module path; settings read and defaults; mapping of Django messages the v1 API cannot carry (several recipients, `cc`/`bcc`, custom `from_email`, `reply_to`, extra headers, attachments); `send_messages` return value, `fail_silently` and partial failures; supported Django versions; how it is tested.
- `**Pending decision** (#283)` only if a Django-specific security point exists (token in settings); otherwise link to the `library.md` marker.

`docs/agents/specs/python-client/packaging.md`:
- Decided: published on PyPI, dry run on TestPyPI.
- `**Pending decision** (#273)`: location (`clients/python/` vs. own repository), distribution and import names, name reservation.
- `**Pending decision** (#274)`: `requires-python` floor, upper bound, tested versions, raising policy.
- `**Pending decision** (#275)`: runtime dependencies (HTTP layer) and extras, build backend, dependency/lock tool; must not block a later async API.
- `**Pending decision** (#282)`: publish mechanism (Trusted Publishing from CircleCI or GitHub Actions, or a scoped token), trigger, release scripts and their tests, versioning and breaking-change rules, changelog, first release.

`docs/agents/specs/python-client/development.md`:
- `**Pending decision** (#278)`: docker image, docker-compose service, Makefile targets run by `make tests` (the Python version links to #274's marker).
- `**Pending decision** (#280)`: linter, formatter, type checker, `py.typed`.

`docs/agents/specs/python-client/testing.md`:
- Decided: tests never call a real external service; checks run through `make tests`, like `make clients-checks`.
- `**Pending decision** (#279)`: framework, real local server vs. mocked HTTP, coverage tool and threshold, build smoke check (sdist/wheel install and import), integration tests against a real Pidgey.
- `**Pending decision** (#281)`: CircleCI jobs, version matrix (links to #274), coverage upload.

## Files to Change
- `docs/agents/specs/python-client/django.md` — new.
- `docs/agents/specs/python-client/packaging.md` — new.
- `docs/agents/specs/python-client/development.md` — new.
- `docs/agents/specs/python-client/testing.md` — new.
