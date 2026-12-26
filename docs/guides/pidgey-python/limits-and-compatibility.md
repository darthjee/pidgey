# Limits And Compatibility

**Minimum version:** `pidgey-client` `0.1.0` on Python 3.11 or later.

This page states what you can count on when you upgrade the library, the server, Python or Django.
It is written from the side of the library; the promise of the API itself is in [limits and compatibility of the API guide](../pidgey-api/limits-and-compatibility.md).

## Prerequisites

| Requirement | Detail |
| --- | --- |
| The package installed | See [Installation](./README.md#installation). |
| Python 3.11 or later | See [Python and Django](#python-and-django). |

## Quick Start

The library exports its version:

```python
from pidgey_client import __version__

print(__version__)
```

Expected output:

```text
0.1.0
```

## Versioning

The library follows semantic versioning on `0.x`: a breaking change bumps the minor (`0.1.x` to `0.2.0`), anything else bumps the patch. Its version is independent from the version of your Pidgey and from the Node.js library.

| Change | Breaking |
| --- | --- |
| Removing or renaming a public name, a keyword argument or a `PidgeyError` field | yes |
| Changing a default (timeouts, retries, ambiguous retry) | yes |
| Retrying **more** cases | yes |
| Changing an error code | yes |
| Changing a Django setting name or the documented behaviour of the backend (`fail_silently`, the message mapping) | yes |
| Raising the Python floor, or the floor of the `django` extra | yes |
| Adding a runtime dependency to the core, renaming or removing an extra | yes |
| Adding an extra, or an optional keyword argument whose default keeps the behaviour | no |

To stay within the `0.1` line, require `pidgey-client~=0.1.0`.

**Do not:** write code that breaks on a new key of a result or a new code.

## Server compatibility

| Capability | Needs |
| --- | --- |
| Sending | Any Pidgey that serves `POST /v1/messages`. |
| Choosing the sender with `integration` | Pidgey 0.7.0 or later. An older one ignores it, without an error, and sends through the token's usable integration with the lowest id. |
| Retries that cannot duplicate a message | A Pidgey that honours `Idempotency-Key`. The library always sends the header; an older Pidgey ignores it, so sending still works but a retried attempt may deliver twice. |
| An old Pidgey with the default options | Only failures that delivered nothing are retried by default, see [Retries](./errors.md#retries). |

The library never calls `GET /v1/openapi.json` at runtime, so a Pidgey without that route works.

**Do not:** turn on `retry_ambiguous` against a Pidgey you do not know to honour the header.

## Python and Django

| Item | Statement |
| --- | --- |
| Python floor | 3.11. Tested on 3.11, 3.12 and 3.15. |
| Django floor | 5.2, for the [Django backend](./django.md) only, with no upper bound declared. Tested with Django 5.2 on Python 3.11 and Django 6.1 on later Pythons. |
| Dependencies | No runtime dependency. The `django` extra is the only extra, and adds Django. |
| Concurrency | Synchronous; safe across threads and `fork()`. |

## Forward compatibility

| What the server does | What the library does |
| --- | --- |
| Adds a field to the success body | Passes the body through, so you receive it. |
| Adds an `SMTP_*` code | The code follows its status: it is retried only on `503` or `504`, and on `504` only with `retry_ambiguous=True`. |
| Adds any other code | Surfaces it as received, and does not retry it. |
| Adds a request field | Nothing: `send` takes the message fields the release knows, so a new field needs a release of the library. |

The server side of this is the additive-only guarantee of `/v1`, see [compatibility of v1](../pidgey-api/limits-and-compatibility.md#compatibility-of-v1).

## Quick reference

| Topic | Value |
| --- | --- |
| Versioning | `0.x`: breaking changes bump the minor |
| Server | Any Pidgey with `POST /v1/messages`; 0.7.0 for `integration` |
| Duplicate-free retries | Need `Idempotency-Key` support |
| Python | 3.11 or later |
| Django | 5.2 or later, optional |
| Response body read | At most 64 KiB |
| New request fields | Need a library release |

## Limitations

- The size limits and the features missing from `/v1` apply to the library too: see [message limits](../pidgey-api/limits-and-compatibility.md#message-limits).
- A response body over 64 KiB is refused with `INVALID_RESPONSE`.
- The library is meant for server-side code: never ship a token to a client device.
- Proxies are not supported.

[← Back to the index](./README.md)
