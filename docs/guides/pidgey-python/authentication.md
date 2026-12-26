# Authentication

**Minimum version:** `pidgey-client` `0.1.0` on Python 3.11 or later.

The library authenticates with an API token that you give to its constructor.
This page covers the client side of that credential: how it is sent, how it is protected and which transport it travels on.
Obtaining and revoking a token is described in [authentication of the API guide](../pidgey-api/authentication.md).

## Prerequisites

| Requirement | Detail |
| --- | --- |
| The package installed | See [Installation](./README.md#installation). |
| An API token with scope `send` | The examples read it from `os.environ["PIDGEY_TOKEN"]`. |
| A reachable Pidgey over HTTPS | The examples use `https://pidgey.example.com`; replace it with your own host. |

## Quick Start

Build the client with the token from the environment. Printing the client does not print the token:

```python
import os

from pidgey_client import PidgeyClient

client = PidgeyClient(token=os.environ["PIDGEY_TOKEN"], base_url="https://pidgey.example.com")

print(client)
```

Expected output:

```text
PidgeyClient(base_url='https://pidgey.example.com')
```

## The token option

| Property | Behaviour |
| --- | --- |
| Presence | `token` is required. |
| Accepted values | A `str` of at least 16 visible ASCII characters (no space, no control character). Surrounding whitespace is stripped first, so a trailing newline of a secret file does no harm. Anything else raises `PidgeyError` with code `CLIENT_CONFIGURATION`. |
| On the wire | Sent as `Authorization: Bearer <token>` on every attempt, and nowhere else. |
| `repr()` | The `repr()` of the client shows `base_url` only. |
| Errors | The token is in no message of a `PidgeyError`. |
| Redaction | A response that echoes the token has it replaced by `[redacted]` before the library keeps any of its text. |
| Pickle and copy | A client cannot be pickled or copied: `pickle.dumps`, `copy.copy` and `copy.deepcopy` raise `TypeError`. |

Constructing the client makes no request. Whether the token is accepted is known only from the answer to a `send`.

Because a client cannot be pickled, do not pass one to another process or to a task queue: build it in the process that sends. A client built before a `fork()` keeps working in the child, see [Threads and fork](./sending.md#threads-and-fork).

A bad token raises when the client is built:

```python
from pidgey_client import PidgeyClient, PidgeyError

try:
    PidgeyClient(token="pdg_example", base_url="https://pidgey.example.com")
except PidgeyError as error:
    print(error.code)
    print(error.message)
```

Expected output:

```text
CLIENT_CONFIGURATION
token must be at least 16 visible ASCII characters
```

**Do not:** keep a copy of the token in an object that your application logs.

## Cleartext transport

An `http://` address sends the token in clear text. The constructor therefore checks the host of `base_url`:

| `base_url` | Needs |
| --- | --- |
| `https://`, any host | Nothing. |
| `http://` on a loopback host: `localhost`, any `127.0.0.0/8` address or `[::1]` | Nothing. |
| `http://` on any other host, a LAN address included | `allow_insecure_http=True`. Without it the constructor raises `CLIENT_CONFIGURATION`. |

The check reads the host as written: no name is resolved, so a name of your own that points at your machine is not a loopback host. Redirects cannot downgrade the connection, because they are [never followed](./errors.md#redirects).

Without the opt-in:

```python
import os

from pidgey_client import PidgeyClient, PidgeyError

try:
    PidgeyClient(token=os.environ["PIDGEY_TOKEN"], base_url="http://pidgey.example.com")
except PidgeyError as error:
    print(error.code)
    print(error.message)
```

Expected output:

```text
CLIENT_CONFIGURATION
an http base_url on a non-loopback host sends the token in clear text; use https or set allow_insecure_http=True
```

The fix is to use `https://`. If the network between your code and Pidgey is one you accept sending the token over in clear text, opt in:

```python
import os

from pidgey_client import PidgeyClient

client = PidgeyClient(
    token=os.environ["PIDGEY_TOKEN"],
    base_url="http://pidgey.example.com",
    allow_insecure_http=True,
)

print(client)
```

Expected output:

```text
PidgeyClient(base_url='http://pidgey.example.com')
```

**Do not:** set `allow_insecure_http=True` for a Pidgey reached over a public network.

## TLS

TLS certificates and host names are always verified; there is no option to turn the check off.

The client uses the default certificates of Python's `ssl` module, loaded when the client is built. For a Pidgey whose certificate is signed by a private certificate authority, set the `SSL_CERT_FILE` environment variable (a file of PEM certificates) or `SSL_CERT_DIR` (a directory of them) before creating the client:

```bash
SSL_CERT_FILE=/etc/pidgey/private-ca.pem python send.py
```

## Redirects and proxies

- Redirects are not followed, so the token is never sent to an address other than the one of `base_url`. A redirect raises `INVALID_RESPONSE`, see [Redirects](./errors.md#redirects).
- Proxies are not supported: the client connects to the host of `base_url` directly, and `HTTP_PROXY` and `HTTPS_PROXY` are ignored.

## Where the token goes

The token is sent to whatever `base_url` resolves to.

**Do not:** build `base_url` from untrusted input, such as a request parameter.

## Quick reference

| Topic | Rule |
| --- | --- |
| Source of the token | The environment or a secret store (`os.environ["PIDGEY_TOKEN"]`). |
| Header | `Authorization: Bearer <token>`. |
| Printing the client | The token is not shown. |
| `https://` | Verified; `SSL_CERT_FILE` or `SSL_CERT_DIR` for a private authority. |
| `http://` outside loopback | Needs `allow_insecure_http=True`. |

## Limitations

- The library takes a token; it does not log in, create, list or revoke tokens.
- One client holds one token. Build one client per token.
- The token cannot be changed on a built client; build a new one to rotate it.
- The library reads no environment variable for the token: you pass it.
- Proxies and client certificates are not supported.

[← Back to the index](./README.md)
