# pidgey-client

The Python client for the `/v1` email-delivery API of [Pidgey](https://github.com/darthjee/pidgey),
with a Django email backend and no runtime dependencies.

Requires Python 3.11 or later.

```bash
pip install pidgey-client
```

For the Django email backend (Django 5.2 or later):

```bash
pip install "pidgey-client[django]"
```

## Usage

The token is read from the `PIDGEY_TOKEN` environment variable.

```python
import os

from pidgey_client import PidgeyClient

with PidgeyClient(
    token=os.environ["PIDGEY_TOKEN"], base_url="https://pidgey.example.com"
) as client:
    result = client.send(to="user@example.com", subject="Hello", text="Hi!")

print(result)
# {'status': 'sent', 'smtp': {'code': 250, 'message': '2.0.0 Ok: queued as 6MvEW4tgldfqX9rvBhEOnU'}, 'replayed': False}
```

A failed `send` raises a `PidgeyError`.

## Guide

Options, authentication, sending, the Django backend, idempotency, errors and retries, and limits
are covered by the
[usage guide](https://github.com/darthjee/pidgey/blob/main/docs/guides/pidgey-python/README.md).

## Repository

<https://github.com/darthjee/pidgey> (the package lives in `clients/python/`).
