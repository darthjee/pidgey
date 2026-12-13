"""The retry policy of ``send``: which failures are retried and how long to wait.

It mirrors ``retry.js`` of the Node.js client, so both clients decide alike.
"""

from __future__ import annotations

from ._errors import CLIENT_CONFIGURATION, INVALID_RESPONSE, NETWORK_ERROR, PidgeyError

# Longest wait between two attempts, in seconds.
MAX_BACKOFF = 8.0

# Codes that are never retried, whatever the options.
NEVER_RETRIED = frozenset(
    {
        INVALID_RESPONSE,
        CLIENT_CONFIGURATION,
        "SMTP_PROTOCOL_ERROR",
        "IDEMPOTENCY_KEY_IN_USE",
        "IDEMPOTENCY_KEY_REUSED",
        "UNKNOWN_INTEGRATION",
    }
)

# Codes retried whenever the attempt was not ambiguous.
TRANSIENT = frozenset({NETWORK_ERROR, "SMTP_CONNECTION_FAILED", "SMTP_TEMPORARY_FAILURE"})

# ``SMTP_*`` codes the policy knows by name; they are never treated as unknown.
KNOWN_SMTP = frozenset(
    {
        "SMTP_CONNECTION_FAILED",
        "SMTP_TEMPORARY_FAILURE",
        "SMTP_TIMEOUT",
        "SMTP_REJECTED",
        "SMTP_AUTH_FAILED",
        "SMTP_TLS_FAILED",
        "SMTP_PROTOCOL_ERROR",
    }
)


def backoff_delay(retry_delay: float, retry: int) -> float:
    """Seconds to wait before the ``retry``-th retry (1-based), with no jitter.

    The cap applies to the first wait too. The delay and the exponent are bounded before
    the product, so no accepted option can raise ``OverflowError``.
    """
    return min(min(retry_delay, MAX_BACKOFF) * 2.0 ** min(retry - 1, 64), MAX_BACKOFF)


def should_retry(error: PidgeyError, retry_ambiguous: bool) -> bool:
    """Whether a failed attempt is retried, from ``code``, ``status_code`` and ``possibly_sent``.

    The order matters: a never-retried code stays so even with ``retry_ambiguous``, and an
    attempt that may have delivered the message is otherwise retried only with it.
    """
    if error.code in NEVER_RETRIED:
        return False
    if error.possibly_sent and not retry_ambiguous:
        return False
    if error.code in TRANSIENT or error.code == "SMTP_TIMEOUT":
        return True
    # A code added to ``/v1`` later: on these statuses the SMTP side was unavailable.
    unknown_smtp = error.code.startswith("SMTP_") and error.code not in KNOWN_SMTP
    return unknown_smtp and error.status_code in (503, 504)
