"""The public client: ``send``, and the classification of its failures."""

from __future__ import annotations

import http.client
import json
import ssl
import sys
import time
import uuid
from functools import partial
from types import TracebackType
from typing import Any, NoReturn, Self

from ._errors import (
    CLIENT_CONFIGURATION,
    INVALID_RESPONSE,
    NETWORK_ERROR,
    PidgeyError,
    _clear_chain,
)
from ._options import (
    build_body,
    check_bool,
    check_idempotency_key,
    check_retries,
    check_seconds,
    parse_base_url,
)
from ._pool import _Pool
from ._retry import backoff_delay, should_retry
from ._secret import _Secret
from ._transport import CONNECT, _Failure, _Request, _Response, attempt
from ._types_v1 import SendMessageResponse

_MAX_BODY_BYTES = 4 * 1024
# Longer waits than a socket accepts; no caller can tell the difference.
_LONGEST_WAIT = 1e9


class SendResult(SendMessageResponse):
    """The success body, unchanged, plus whether the server replayed a stored answer."""

    replayed: bool


# The result, or the error to raise with the exception that caused it.
_Outcome = tuple[SendResult | None, PidgeyError | None, Exception | None]


class PidgeyClient:
    """Sends email through ``POST /v1/messages`` of a Pidgey server.

    Safe to share across threads and to keep across a ``fork()``. ``close()``, or
    leaving a ``with`` block, closes the kept connections; the client stays usable.
    """

    def __init__(
        self,
        *,
        token: str,
        base_url: str,
        allow_insecure_http: bool = False,
        max_retries: int = 2,
        retry_delay: float = 0.5,
        retry_ambiguous: bool = False,
        timeout: float = 30.0,
        total_timeout: float | None = None,
    ) -> None:
        secret = _Secret(token)
        del token  # no later frame holds the raw value under a name
        if not secret.is_valid():
            raise PidgeyError(
                code=CLIENT_CONFIGURATION,
                message="token must be at least 16 visible ASCII characters",
            )
        url = parse_base_url(base_url, allow_insecure_http)
        check_retries(max_retries)
        check_seconds("retry_delay", retry_delay, allow_zero=True)
        check_bool("retry_ambiguous", retry_ambiguous)
        check_seconds("timeout", timeout)
        if total_timeout is not None:
            check_seconds("total_timeout", total_timeout)
            total_timeout = min(total_timeout, _LONGEST_WAIT)

        self._secret = secret
        self._base_url = url.url
        self._path = f"{url.path}/v1/messages"
        self._max_retries = max_retries
        self._retry_delay = retry_delay
        self._retry_ambiguous = retry_ambiguous
        self._timeout = min(timeout, _LONGEST_WAIT)
        self._total_timeout = total_timeout
        self._context: ssl.SSLContext | None = None
        if url.scheme == "https":
            self._context = ssl.create_default_context()
            factory = partial(
                http.client.HTTPSConnection, url.host, url.port, context=self._context
            )
            self._pool = _Pool(factory)
        else:
            self._pool = _Pool(partial(http.client.HTTPConnection, url.host, url.port))

    def send(
        self,
        *,
        to: str,
        subject: str,
        text: str | None = None,
        html: str | None = None,
        integration: str | None = None,
        idempotency_key: str | None = None,
    ) -> SendResult:
        """Sends one message and returns the success body plus ``replayed``.

        ``integration`` is the slug of one of the token's linked integrations to send
        through; ``None`` leaves the choice to the server, which needs Pidgey 0.7.0 or
        later to honour it. Only its type is checked here.

        A failure that is safe to repeat is retried up to ``max_retries`` times, with the
        same body and ``Idempotency-Key``. Raises ``PidgeyError`` for every failure: the
        last one, with ``possibly_sent`` set if any attempt may have delivered.
        """
        body = build_body(to=to, subject=subject, text=text, html=html, integration=integration)
        if idempotency_key is None:
            idempotency_key = str(uuid.uuid4())
        else:
            check_idempotency_key(idempotency_key)
        request = _Request(self._path, body, idempotency_key)
        overall = None
        if self._total_timeout is not None:
            overall = time.monotonic() + self._total_timeout
        retries = 0
        any_ambiguous = False
        while True:
            deadline = time.monotonic() + self._timeout
            if overall is not None:
                deadline = min(deadline, overall)
            result, error, cause = self._attempt(request, deadline)
            if result is not None:
                return result
            assert error is not None  # noqa: S101 - narrows the type for mypy
            any_ambiguous = any_ambiguous or error.possibly_sent
            if retries >= self._max_retries or not should_retry(error, self._retry_ambiguous):
                break
            retries += 1
            if not _back_off(backoff_delay(self._retry_delay, retries), overall):
                break
        error.possibly_sent = any_ambiguous
        # Outside any ``except`` block, so the error has no ``__context__`` of this library.
        raise error from cause

    def close(self) -> None:
        """Closes the kept connections. The next ``send`` opens a new one."""
        self._pool.close()

    def __enter__(self) -> Self:
        return self

    def __exit__(
        self,
        exc_type: type[BaseException] | None,
        exc_value: BaseException | None,
        traceback: TracebackType | None,
    ) -> None:
        self.close()

    def __repr__(self) -> str:
        return f"PidgeyClient(base_url={self._base_url!r})"

    def __reduce__(self) -> NoReturn:
        raise TypeError("PidgeyClient cannot be pickled or copied")

    def _attempt(self, request: _Request, deadline: float) -> _Outcome:
        """One attempt, classified. Its frames are gone when the error is raised."""
        handled = sys.exception()  # the caller's own, if ``send`` runs in an ``except``
        outcome = attempt(self._pool, self._context, self._secret, request, deadline)
        classified: _Outcome
        if isinstance(outcome, _Failure):
            classified = None, _transport_error(outcome), outcome.error
        else:
            classified = _response_outcome(outcome, self._secret)
        result, error, cause = classified
        if cause is not None:
            _clear_chain(cause, keep=handled, redact=self._secret.redact)
        return result, error, cause


def _back_off(delay: float, overall: float | None) -> bool:
    """Waits before a retry; ``False`` if ``total_timeout`` leaves no room for it.

    A wait as long as the time left is refused: the attempt after it would have none.
    """
    if overall is not None and overall - time.monotonic() <= delay:
        return False
    time.sleep(delay)
    return overall is None or overall > time.monotonic()


def _transport_error(failure: _Failure) -> PidgeyError:
    """The phase rule: only a failure before the first write proves nothing was sent."""
    if failure.phase == CONNECT:
        return PidgeyError(
            code=NETWORK_ERROR, message="Could not connect to the API; nothing was sent."
        )
    error = failure.error
    # A line too long, or too many header lines (a plain ``HTTPException``).
    if isinstance(error, http.client.LineTooLong) or type(error) is http.client.HTTPException:
        return PidgeyError(
            code=INVALID_RESPONSE,
            message="The API answered headers over the limits of the HTTP client.",
            possibly_sent=True,
        )
    return PidgeyError(
        code=NETWORK_ERROR,
        message="The request to the API failed; the message may have been sent.",
        possibly_sent=True,
    )


def _is_server_error(status: int) -> bool:
    return 500 <= status < 600


def _is_success(status: int) -> bool:
    return 200 <= status < 300


def _cut(text: str) -> tuple[str, bool]:
    """At most 4 KiB of UTF-8, without splitting a character."""
    data = text.encode("utf-8")
    if len(data) <= _MAX_BODY_BYTES:
        return text, False
    return data[:_MAX_BODY_BYTES].decode("utf-8", errors="ignore"), True


def _parse(text: str) -> tuple[Any, Exception | None]:
    try:
        return json.loads(text), None
    except (ValueError, RecursionError) as error:
        return None, error


def _is_ambiguous(code: str, status: int) -> bool:
    return (
        status == 500
        or code in ("SMTP_TIMEOUT", "SMTP_PROTOCOL_ERROR", "IDEMPOTENCY_KEY_IN_USE")
        or (code.startswith("SMTP_") and status == 504)
    )


def _response_outcome(response: _Response, secret: _Secret) -> _Outcome:
    status = response.status
    if response.over_cap:
        error = PidgeyError(
            code=INVALID_RESPONSE,
            message="The API answered a response body over the 64 KiB limit.",
            possibly_sent=_is_success(status) or _is_server_error(status),
            status_code=status,
        )
        return None, error, None
    # Redacted before the parse and the cut, so no field can hold the token.
    text = secret.redact(response.body.decode("utf-8-sig", errors="replace"))
    data, cause = _parse(text)
    if _is_success(status) and isinstance(data, dict):
        replayed = response.headers.get("Idempotent-Replayed") == "true"
        result: SendResult = {**data, "replayed": replayed}  # type: ignore[typeddict-item]
        return result, None, None

    body, truncated = _cut(text)
    fields: dict[str, Any] = {"status_code": status, "body": body, "body_truncated": truncated}
    envelope = data.get("error") if isinstance(data, dict) else None
    if _is_success(status):
        fields["code"] = INVALID_RESPONSE
        fields["message"] = (
            "The API answered a success status with a body that is not a JSON object."
        )
        fields["possibly_sent"] = True
    elif 300 <= status < 400:
        fields["code"] = INVALID_RESPONSE
        fields["message"] = "The API answered a redirect, which is not followed."
        cause = None
    elif (
        isinstance(envelope, dict)
        and isinstance(envelope.get("code"), str)
        and isinstance(envelope.get("message"), str)
    ):
        if type(data.get("statusCode")) is int:
            fields["status_code"] = data["statusCode"]
        fields["code"] = envelope["code"]
        fields["message"] = envelope["message"]
        fields["details"] = envelope.get("details")
        fields["smtp"] = envelope.get("smtp")
        fields["possibly_sent"] = _is_ambiguous(envelope["code"], status)
        cause = None
    else:
        fields["code"] = INVALID_RESPONSE
        fields["message"] = "The API answered a response that is not a Pidgey error."
        fields["possibly_sent"] = _is_server_error(status)
    return None, PidgeyError(**fields), cause
