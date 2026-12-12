import copy
import pickle

import pytest

from pidgey_client._secret import _Secret

AWKWARD = 'pdg_"a\\b/c+d%e_0123456789'
FORMS = [
    AWKWARD,
    'pdg_\\"a\\\\b/c+d%e_0123456789',
    'pdg_\\"a\\\\b\\/c+d%e_0123456789',
    "pdg_%22a%5Cb%2Fc%2Bd%25e_0123456789",
    "pdg_%22a%5cb%2fc%2bd%25e_0123456789",
]


@pytest.mark.parametrize("form", FORMS)
def test_every_form_is_redacted(form):
    assert _Secret(f"  {AWKWARD}\n").redact(f"a {form} b") == "a [redacted] b"


@pytest.mark.parametrize("token", ["x" * 15, "x" * 16 + " y", "é" * 16, "\ud800" * 16, None, 7])
def test_invalid_tokens(token):
    secret = _Secret(token)

    assert not secret.is_valid()
    assert secret.redact("text") == "text"


def test_is_shown_as_redacted():
    secret = _Secret("x" * 16)

    assert secret.is_valid()
    assert secret.value() == "x" * 16
    assert (repr(secret), str(secret)) == ("[redacted]", "[redacted]")


@pytest.mark.parametrize("protocol", range(pickle.HIGHEST_PROTOCOL + 1))
def test_cannot_be_pickled(protocol):
    with pytest.raises(TypeError):
        pickle.dumps(_Secret("x" * 16), protocol)


@pytest.mark.parametrize(
    "duplicate",
    [copy.copy, copy.deepcopy, lambda s: s.__reduce__(), lambda s: s.__copy__()],
    ids=["copy", "deepcopy", "reduce", "copy method"],
)
def test_cannot_be_copied(duplicate):
    with pytest.raises(TypeError):
        duplicate(_Secret("x" * 16))
