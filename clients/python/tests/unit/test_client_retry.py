"""The retry loop of ``send``; the decision table itself is in ``test_retry.py``."""

import json
import time
from typing import Any

import pytest

from pidgey_client import PidgeyClient, PidgeyError, _client
from pidgey_client._transport import CONNECT, _Failure
from tests.support.fixtures import MESSAGE, SUCCESS, TOKEN, envelope
from tests.support.server import drop, respond


def make(url: str, **options: Any) -> PidgeyClient:
    return PidgeyClient(token=TOKEN, base_url=url, **options)


def failure(client: PidgeyClient) -> PidgeyError:
    with pytest.raises(PidgeyError) as caught:
        client.send(**MESSAGE)
    return caught.value


def refusal(status: int, code: str, message: str = "boom"):
    return respond(status, envelope(status, code, message))


TEMPORARY = refusal(503, "SMTP_TEMPORARY_FAILURE")


def test_every_attempt_sends_the_same_body_and_key(server, sleeps):
    server.expect(TEMPORARY, respond(200, SUCCESS), respond(200, SUCCESS))
    client = make(server.base_url)

    assert client.send(**MESSAGE) == {**SUCCESS, "replayed": False}
    client.send(**MESSAGE)

    first, retried, later = server.requests
    assert retried.body == first.body
    assert retried.headers["Idempotency-Key"] == first.headers["Idempotency-Key"]
    assert later.headers["Idempotency-Key"] != first.headers["Idempotency-Key"]
    assert sleeps == [0.5]


def test_every_attempt_sends_the_same_integration(server, sleeps):
    server.expect(TEMPORARY, respond(200, SUCCESS))

    make(server.base_url).send(**MESSAGE, integration="billing")

    first, retried = server.requests
    assert json.loads(first.body) == {**MESSAGE, "integration": "billing"}
    assert retried.body == first.body


@pytest.mark.parametrize("options", [{}, {"retry_ambiguous": True}], ids=["default", "ambiguous"])
def test_an_unknown_integration_is_not_retried(server, sleeps, options):
    server.expect(refusal(422, "UNKNOWN_INTEGRATION"))
    client = make(server.base_url, **options)

    with pytest.raises(PidgeyError) as caught:
        client.send(**MESSAGE, integration="billing")

    assert (caught.value.code, caught.value.possibly_sent) == ("UNKNOWN_INTEGRATION", False)
    assert len(server.requests) == 1
    assert sleeps == []


def test_the_last_error_is_raised_when_the_retries_run_out(server, sleeps):
    server.expect(TEMPORARY, TEMPORARY, refusal(502, "SMTP_CONNECTION_FAILED", "last"))

    error = failure(make(server.base_url))

    assert (error.code, error.message, error.possibly_sent) == (
        "SMTP_CONNECTION_FAILED",
        "last",
        False,
    )
    assert len(server.requests) == 3
    assert sleeps == [0.5, 1.0]


def test_the_backoff_is_capped(server, sleeps):
    server.expect(*[TEMPORARY] * 6)

    failure(make(server.base_url, max_retries=5, retry_delay=3))

    assert sleeps == [3, 6, 8, 8, 8]


@pytest.mark.parametrize(
    ("answer", "options"),
    [
        (refusal(502, "SMTP_REJECTED"), {}),
        (refusal(504, "SMTP_TIMEOUT"), {}),
        (drop(), {}),
        (TEMPORARY, {"max_retries": 0}),
    ],
    ids=["permanent", "ambiguous envelope", "ambiguous drop", "no retries"],
)
def test_one_attempt(server, sleeps, answer, options):
    server.expect(answer)

    failure(make(server.base_url, **options))

    assert len(server.requests) == 1
    assert sleeps == []


def test_possibly_sent_if_any_attempt_was_ambiguous(server, sleeps):
    server.expect(drop(), TEMPORARY)

    error = failure(make(server.base_url, max_retries=1, retry_ambiguous=True))

    assert (error.code, error.status_code) == ("SMTP_TEMPORARY_FAILURE", 503)
    assert error.possibly_sent is True
    assert error.__cause__ is None


def test_a_key_still_in_use_is_not_retried_again(server, sleeps):
    server.expect(drop(), refusal(409, "IDEMPOTENCY_KEY_IN_USE"))

    error = failure(make(server.base_url, retry_ambiguous=True))

    assert (error.code, error.possibly_sent) == ("IDEMPOTENCY_KEY_IN_USE", True)
    assert len(server.requests) == 2


def test_a_retry_that_gets_the_stored_answer_is_replayed(server, sleeps):
    server.expect(drop(), respond(200, SUCCESS, {"Idempotent-Replayed": "true"}))

    result = make(server.base_url, retry_ambiguous=True).send(**MESSAGE)

    assert result["replayed"] is True


def test_the_cause_is_that_of_the_last_attempt(server, sleeps):
    server.expect(drop(), respond(200, "{broken"))

    error = failure(make(server.base_url, retry_ambiguous=True))

    assert error.code == "INVALID_RESPONSE"
    assert isinstance(error.__cause__, ValueError)
    assert error.__context__ is None


def test_a_refused_connection_is_retried(refused_port, sleeps):
    error = failure(make(f"http://127.0.0.1:{refused_port}"))

    assert (error.code, error.possibly_sent) == ("NETWORK_ERROR", False)
    assert isinstance(error.__cause__, ConnectionRefusedError)
    assert sleeps == [0.5, 1.0]


def test_an_interrupt_during_the_backoff_propagates(server, monkeypatch):
    def interrupted(seconds):
        raise KeyboardInterrupt

    monkeypatch.setattr(time, "sleep", interrupted)
    server.expect(TEMPORARY)

    with pytest.raises(KeyboardInterrupt):
        make(server.base_url).send(**MESSAGE)


@pytest.mark.parametrize(
    ("total_timeout", "waits"),
    [(0.5, []), (1.0, [0.5]), (25, [0.5, 1.0])],
    ids=["first wait does not fit", "second wait does not fit", "everything fits"],
)
def test_no_wait_starts_that_total_timeout_cannot_cover(server, fake_clock, total_timeout, waits):
    server.expect(*[TEMPORARY] * (len(waits) + 1))

    error = failure(make(server.base_url, total_timeout=total_timeout))

    assert error.code == "SMTP_TEMPORARY_FAILURE"
    assert fake_clock.sleeps == waits
    assert len(server.requests) == len(waits) + 1


def test_no_attempt_starts_after_a_wait_that_overran(server, fake_clock, monkeypatch):
    monkeypatch.setattr(time, "sleep", lambda seconds: fake_clock.advance(seconds + 10))
    server.expect(TEMPORARY)

    error = failure(make(server.base_url, total_timeout=5))

    assert error.code == "SMTP_TEMPORARY_FAILURE"
    assert len(server.requests) == 1


def test_each_attempt_has_its_own_deadline_within_total_timeout(fake_clock, monkeypatch):
    allowed = []

    def slow_refusal(pool, context, secret, request, deadline):
        allowed.append(deadline - fake_clock.now)
        fake_clock.advance(25)
        return _Failure(CONNECT, ConnectionRefusedError())

    monkeypatch.setattr(_client, "attempt", slow_refusal)

    failure(make("http://127.0.0.1", timeout=30, total_timeout=40))

    assert allowed == [30, 14.5]
    assert fake_clock.sleeps == [0.5]
