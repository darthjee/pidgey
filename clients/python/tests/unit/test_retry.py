import pytest

from pidgey_client import PidgeyError
from pidgey_client._retry import backoff_delay, should_retry


@pytest.mark.parametrize(
    ("code", "status", "possibly_sent", "retry_ambiguous", "retried"),
    [
        ("INVALID_RESPONSE", 500, True, True, False),
        ("INVALID_RESPONSE", 404, False, False, False),
        ("CLIENT_CONFIGURATION", None, False, True, False),
        ("SMTP_PROTOCOL_ERROR", 502, True, True, False),
        ("IDEMPOTENCY_KEY_IN_USE", 409, True, True, False),
        ("IDEMPOTENCY_KEY_REUSED", 422, False, True, False),
        ("UNKNOWN_INTEGRATION", 503, False, True, False),
        ("NETWORK_ERROR", None, False, False, True),
        ("NETWORK_ERROR", None, True, False, False),
        ("NETWORK_ERROR", None, True, True, True),
        ("SMTP_CONNECTION_FAILED", 502, False, False, True),
        ("SMTP_TEMPORARY_FAILURE", 503, False, False, True),
        ("SMTP_TIMEOUT", 503, False, False, True),
        ("SMTP_TIMEOUT", 504, True, False, False),
        ("SMTP_TIMEOUT", 504, True, True, True),
        ("SMTP_SOMETHING_NEW", 502, False, True, False),
        ("SMTP_SOMETHING_NEW", 503, False, False, True),
        ("SMTP_SOMETHING_NEW", 504, True, False, False),
        ("SMTP_SOMETHING_NEW", 504, True, True, True),
        ("SMTP_REJECTED", 503, False, True, False),
        ("SMTP_AUTH_FAILED", 502, False, True, False),
        ("SMTP_TLS_FAILED", 502, False, True, False),
        ("VALIDATION_FAILED", 400, False, True, False),
        ("INTERNAL_ERROR", 500, True, True, False),
    ],
)
def test_should_retry(code, status, possibly_sent, retry_ambiguous, retried):
    error = PidgeyError(code=code, message="boom", status_code=status, possibly_sent=possibly_sent)

    assert should_retry(error, retry_ambiguous) is retried


@pytest.mark.parametrize(
    ("retry_delay", "delays"),
    [
        (0.5, [0.5, 1.0, 2.0, 4.0, 8.0, 8.0]),
        (10, [8.0, 8.0, 8.0, 8.0, 8.0, 8.0]),
        (0, [0.0, 0.0, 0.0, 0.0, 0.0, 0.0]),
    ],
)
def test_backoff_delay(retry_delay, delays):
    assert [backoff_delay(retry_delay, retry) for retry in range(1, 7)] == delays


@pytest.mark.parametrize("retry_delay", [0.5, 1e308, 10**400])
def test_backoff_delay_never_overflows(retry_delay):
    assert backoff_delay(retry_delay, 5000) == 8.0
