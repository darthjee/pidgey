"""The lazy import of ``pidgey_client.django``; no configured Django is needed."""

import importlib
import subprocess
import sys

import pytest

_BACKEND = "pidgey_client.django"


def test_import_without_django_hints_at_the_extra(monkeypatch):
    for name in list(sys.modules):
        if name == _BACKEND or name.startswith(f"{_BACKEND}."):
            monkeypatch.delitem(sys.modules, name)
    monkeypatch.setitem(sys.modules, "django", None)

    with pytest.raises(ImportError) as raised:
        importlib.import_module(_BACKEND)

    assert 'install "pidgey-client[django]"' in str(raised.value)
    assert isinstance(raised.value.__cause__, ImportError)


def test_the_library_does_not_import_the_backend():
    code = (
        "import sys, pidgey_client; "
        "assert 'pidgey_client.django' not in sys.modules; "
        "assert 'django' not in sys.modules"
    )

    subprocess.run([sys.executable, "-c", code], check=True)  # noqa: S603 - fixed code
