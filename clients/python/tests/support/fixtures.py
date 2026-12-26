"""Response bodies shared by the client tests and checked by the contract test."""

from typing import Any

# A placeholder, not a real token.
TOKEN = "pdg_example0123456789"

MESSAGE = {"to": "user@example.com", "subject": "Hello", "text": "Hi!"}

SUCCESS: dict[str, Any] = {
    "status": "sent",
    "smtp": {"code": 250, "message": "OK: queued as 12345"},
}

TIMESTAMP = "2026-10-25T12:00:00.000Z"


def envelope(status: int, code: str, message: str, **extra: Any) -> dict[str, Any]:
    """The error envelope of the API."""
    return {
        "error": {"code": code, "message": message, **extra},
        "statusCode": status,
        "timestamp": TIMESTAMP,
    }


# (status, code, possibly_sent): the error rows of the classification table.
ERROR_CASES: list[tuple[int, str, bool]] = [
    (400, "BAD_REQUEST", False),
    (400, "VALIDATION_FAILED", False),
    (401, "UNAUTHORIZED", False),
    (403, "FORBIDDEN", False),
    (409, "NO_SMTP_CONNECTION", False),
    (409, "IDEMPOTENCY_KEY_IN_USE", True),
    (413, "HTTP_413", False),
    (415, "HTTP_415", False),
    (422, "IDEMPOTENCY_KEY_REUSED", False),
    (422, "UNKNOWN_INTEGRATION", False),
    (500, "INTERNAL_ERROR", True),
    (502, "SMTP_REJECTED", False),
    (502, "SMTP_PROTOCOL_ERROR", True),
    (503, "SMTP_TEMPORARY_FAILURE", False),
    (504, "SMTP_TIMEOUT", True),
    (504, "SMTP_SOMETHING_NEW", True),
    (503, "SMTP_SOMETHING_NEW", False),
    (409, "A_CODE_ADDED_LATER", False),
]
