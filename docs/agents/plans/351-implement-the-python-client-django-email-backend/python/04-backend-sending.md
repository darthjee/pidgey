# The backend: sending, fail_silently and logging

Write `EmailBackend` on top of steps 02 and 03.

- `src/pidgey_client/django/_backend.py`, class `EmailBackend(BaseEmailBackend)`:
  - `__init__(self, fail_silently=False, *, base_url=None, timeout=None, total_timeout=None, max_retries=None, retry_delay=None, retry_ambiguous=None, allow_insecure_http=None)` calls `super().__init__(fail_silently=fail_silently)`, then builds `self._client = _client_for(...)`. There is no `token` and no `**kwargs`.
  - `open()` returns `False`; `close()` does nothing.
  - `send_messages(email_messages)`:
    - An empty list or `None` returns `0`.
    - Otherwise, `plan_batch` runs first, and `UnsupportedMessageError` propagates whatever `fail_silently` is.
    - Then each message's sends run in order with `self._client.send(...)`, using the library's default `Idempotency-Key` and retries.
    - `fail_silently=False`: the first `PidgeyError` propagates unchanged and nothing after it is attempted.
    - `fail_silently=True`: each failed request is logged and sending goes on.
    - The return value is the number of messages whose every send succeeded; a message with no recipients is skipped and not counted.
    - **Stopgap:** a `finally` calls `self._client.close()` (marked with a comment pointing at #363).
  - `__repr__` shows no option values.
  - Logger `logging.getLogger("pidgey_client.django")`. One `WARNING` per failed request with `code`, `status_code`, `possibly_sent`, the message index and the recipient index. Never an address, the subject, the body or the token. Successes are not logged.
- `django/__init__.py` re-exports `EmailBackend` and `UnsupportedMessageError`.
- Tests in `tests/unit/django/test_backend.py`, through the real `send_mail`, `EmailMessage.send()` and `get_connection()` against the `server` fixture:
  - the request bodies (`server.requests`) for one and several recipients, in fan-out order;
  - the return count with full success, a partial failure (`fail_silently=True`), an empty list, `None`, and a message with no recipients;
  - `fail_silently=False` stops at the first failure: the scripted server sees no later request, and the raised `PidgeyError` is the library's, unchanged;
  - `fail_silently=True` goes on, and `caplog` holds one `WARNING` per failure with the fields above and no address or subject;
  - a refused message in a batch sends nothing, also with `fail_silently=True`;
  - `with get_connection() as conn:` sending twice works (the client stays usable after the stopgap `close()`);
  - `repr(backend)` holds neither the token nor the URL.

Relies on: [django.md > Sending](../../../specs/python-client/django.md#sending), [django.md > Security and performance](../../../specs/python-client/django.md#security-and-performance) (logging only), [django.md > Testing](../../../specs/python-client/django.md#testing).

## Files to Change
- `clients/python/src/pidgey_client/django/_backend.py` — new: `EmailBackend`.
- `clients/python/src/pidgey_client/django/__init__.py` — re-exports.
- `clients/python/tests/unit/django/test_backend.py` — new.
