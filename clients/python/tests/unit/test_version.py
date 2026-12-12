import tomllib
from pathlib import Path

import pidgey_client

PYPROJECT = Path(__file__).resolve().parents[2] / "pyproject.toml"


def test_version_matches_pyproject():
    project = tomllib.loads(PYPROJECT.read_text(encoding="utf-8"))["project"]

    assert isinstance(pidgey_client.__version__, str)
    assert pidgey_client.__version__ == project["version"]


def test_public_exports():
    assert pidgey_client.__all__ == ["PidgeyClient", "PidgeyError", "__version__"]
