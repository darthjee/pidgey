import pickle

import pytest

from pidgey_client import PidgeyError
from pidgey_client._errors import _clear_chain


def test_defaults():
    error = PidgeyError(code="NETWORK_ERROR", message="boom")

    assert (error.code, error.message, error.possibly_sent) == ("NETWORK_ERROR", "boom", False)
    assert (error.status_code, error.details, error.smtp) == (None, None, None)
    assert (error.body, error.body_truncated) == (None, False)


def test_str_and_repr_leave_the_body_out():
    error = PidgeyError(code="A_CODE_ADDED_LATER", message="boom", body="secret body")

    assert str(error) == "boom"
    assert repr(error) == "PidgeyError(code='A_CODE_ADDED_LATER', message='boom')"


@pytest.mark.parametrize("protocol", range(pickle.HIGHEST_PROTOCOL + 1))
def test_pickle_round_trip(protocol):
    error = PidgeyError(
        code="SMTP_REJECTED",
        message="boom",
        possibly_sent=True,
        status_code=502,
        details=["a"],
        smtp={"code": 550, "message": "no"},
        body="{}",
        body_truncated=True,
    )
    error.add_note("added by the caller")

    copy = pickle.loads(pickle.dumps(error, protocol))  # noqa: S301 - our own bytes

    assert type(copy) is PidgeyError
    assert vars(copy) == vars(error)
    assert (str(copy), copy.args) == ("boom", ("boom",))


def _raised(error: Exception) -> Exception:
    try:
        raise error
    except Exception as caught:
        return caught


def test_clear_chain_walks_causes_and_contexts_once():
    top = _raised(ValueError("secret", 1))
    cause = _raised(KeyError("secret"))
    context = _raised(OSError("other"))
    top.__cause__ = cause
    top.__context__ = context
    cause.__context__ = top  # a cycle

    _clear_chain(top, redact=lambda text: text.replace("secret", "[redacted]"))

    assert [e.__traceback__ for e in (top, cause, context)] == [None, None, None]
    assert top.args == ("[redacted]", 1)
    assert cause.args == ("[redacted]",)


def test_clear_chain_leaves_the_exception_the_caller_handles_alone():
    handled = _raised(KeyError("mine"))
    error = _raised(ValueError("boom"))
    error.__context__ = handled

    _clear_chain(error, keep=handled)

    assert error.__traceback__ is None
    assert handled.__traceback__ is not None
