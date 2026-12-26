## Description

Follow-up of the Python client epic #271, as decided in #342 ("creating it is a follow-up sub-issue of #271 once the Python client exists, as the Node.js guide followed its epic"). Spun off from #346.

Write the consumer guide for the `pidgey-client` PyPI package at `docs/guides/pidgey-python/`, modelled on `docs/guides/pidgey-nodejs/`.

- Owner: `python` (per #342 and #346; `architect` routes it).
- Depends on: #346 (the `python` agent, which owns the guide) and #351 (the Django email backend). Both are closed, as are #363 (shared client cache) and #315 (integration selector), so the guide can be written against the code as it is.

## Expected

- `docs/guides/pidgey-python/` exists, covering installation, `PidgeyClient` options, `send`, `PidgeyError` and error mapping, the retry policy and Idempotency-Key, and the Django `EmailBackend` (`[django]` extra).
- Same structure as the Node.js guide where it applies; the Python-specific differences follow the [deviations table](docs/agents/specs/python-client/library.md#deviations-from-the-node-client).
- Linked from `docs/README.md` (dispatch `product-owner`, who owns that file).
- No real token or host: examples use `pdg_example...` and `example.com`.

## Solution

### Guide pages

| Page | Content |
| --- | --- |
| `README.md` | Hub: table of contents, prerequisites, installation (with the `[django]` extra), quick start, quick reference of options and exports, typing (`py.typed`), limitations. |
| `authentication.md` | The `token` option, how it is protected (`repr()`, redaction, no pickle or copy), cleartext rule, TLS and private certificate authorities, no redirects, no proxies. |
| `sending.md` | `send`, every option, `integration`, the result, `timeout` / `total_timeout`, how long a call can take, `close()` and the context manager, threads and `fork()`. |
| `django.md` | New page, with no Node.js counterpart: installation, `EMAIL_BACKEND` and `MAILERS`, the `PIDGEY_*` settings and keyword overrides, integration selection, shared client, switching from `smtp.EmailBackend`, refusals, `fail_silently`, logging, partial delivery and timing. |
| `idempotency.md` | Which key is sent, `idempotency_key`, replayed answers. The Django backend accepts no caller key, so resending a message there can deliver it again. |
| `errors.md` | `PidgeyError` fields, client-local codes, redirects, `possibly_sent`, retries. |
| `limits-and-compatibility.md` | Versioning, server compatibility (`integration` needs Pidgey 0.7.0), supported Python and Django versions, forward compatibility. |

Each page follows the Node.js page shape: minimum version (`pidgey-client` `0.1.0`, Python 3.11 or later), prerequisites, quick start, sections, quick reference, limitations.

### Differences from the Node.js guide

No abort section (no `AbortSignal`; `total_timeout` bounds the call), no TypeScript section (a short typing note instead), and no "identifying your application" section: the library has no `application` option and sends only `pidgey-client-python/<version>`.

### Source of truth

The code in `clients/python/src/pidgey_client/` wins over the specs and the README. The guide links to as-built docs and other guides, never to `docs/agents/specs/`, which #286 removes.

### Related files, same change set

- `clients/python/README.md` (`python`): shorten it to installation, one example and an absolute GitHub link to the guide, as #295 did for the Node.js README. Everything removed must be in the guide. It is the PyPI long description.
- `docs/README.md` (`product-owner`): one row per new page, and the introduction names the Python library too.
- `docs/guides/pidgey-api/README.md` (`product-owner`): name the Python guide next to the Node.js one.
- `docs/agents/clients/python.md` (`product-owner`): point to the guide for usage.
- `AGENTS.md` (documentation table) and `docs/agents/folder-structure.md` (`architect`): register the guide.
- `.claude/agents/python.md` (`architect`): drop the "once it exists" / "create it only when an issue asks" wording.

## Scope

Out of scope: any change to the library's behaviour, options or version; the Node.js guide; publishing a release; folding the specs (#286).

## Release state

The guide documents `0.1.0`. When this issue was enhanced, PyPI and TestPyPI held only the yanked `0.0.0` placeholder and no `pidgey-client-python-v0.1.0` tag existed, although #355 is closed. This does not block writing the guide, but `pip install pidgey-client` works only after the release is published.

## Testing

- Check every option, default, code and message rule against the code and its tests.
- Run the Python and Django examples against a local server (the integration or test setup, never a real host), and take expected outputs from those runs.
- Check that every relative link and anchor resolves, and that `make clients-python-checks` still passes after the README change (the sdist and wheel include the README).

## Security

Examples read the token from the environment or Django settings, never a literal. State that `base_url` and `integration` must not come from untrusted input.
