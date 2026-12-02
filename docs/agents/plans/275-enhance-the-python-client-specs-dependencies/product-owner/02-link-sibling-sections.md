# Link the sibling spec sections

Add a short context sentence (no decision, no marker change) to each sibling section the
#275 decisions constrain, linking to the owning text in `packaging.md`:

- `library.md > Decided` (the "Synchronous API" bullet): the HTTP layer is `http.client`
  ([packaging.md](packaging.md#http-layer)).
- `library.md > Timeouts and redirects`: `http.client` never follows redirects and supports a
  per-attempt deadline through per-phase socket timeouts; the values stay pending (#276).
- `library.md > Performance and security`: an `HTTPSConnection` is not thread-safe; how it is
  shared stays pending (#283).
- `errors-and-retry.md > Failure classification`: the phases of `http.client` (connect vs.
  request/response) give the sent/not-sent boundary; the rule stays pending (#276).
- `django.md > Decided` (the extra bullet) and `django.md > Backend`: the distribution declares
  exactly one extra, for Django, with a floor-only range ([packaging.md](packaging.md#extras)).
- `development.md > Development environment`: the image must provide a pinned Poetry 2;
  `darthjee/python:0.2.0` ships pipenv ([packaging.md](packaging.md#development-dependencies-and-lock)).
- `testing.md > Tests`: the transport cases required by the HTTP layer choice and the
  zero-dependency smoke check ([packaging.md](packaging.md#constraints-handed-on)).

Use the anchors exactly as GitHub generates them from the headings written in step 01.

## Files to Change
- `docs/agents/specs/python-client/library.md` — context links in Decided, Timeouts and
  redirects, Performance and security.
- `docs/agents/specs/python-client/errors-and-retry.md` — context link in Failure classification.
- `docs/agents/specs/python-client/django.md` — context link on the extra.
- `docs/agents/specs/python-client/development.md` — Poetry constraint on the image.
- `docs/agents/specs/python-client/testing.md` — required transport cases and smoke check.
