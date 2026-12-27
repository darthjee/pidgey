import pytest

from tests.support.user_agent import assert_recognized_user_agent

PRODUCT = "pidgey-client-python"


@pytest.mark.parametrize(
    "version",
    ["0.1.0", "0.2.0rc1", "0.2.0.post1", "0.2.0.dev1", "0.2.0+local", "1.0." + "0" * 28],
    ids=["release", "rc", "post", "dev", "local", "32 characters"],
)
def test_accepted(version):
    assert_recognized_user_agent(f"{PRODUCT}/{version}")


@pytest.mark.parametrize(
    "value",
    [
        f"{PRODUCT}/1.0",
        f"{PRODUCT}/1!1.0.0",
        f"{PRODUCT}/1.0." + "0" * 29,
        f"{PRODUCT}/0.1.\u0660",
        "pidgey-client-node/0.1.0",
        f"{PRODUCT}/0.1.0 other/1.0.0",
        None,
    ],
    ids=[
        "two numbers",
        "epoch",
        "33 characters",
        "non-ASCII digit",
        "other product",
        "second product",
        "None",
    ],
)
def test_rejected(value):
    with pytest.raises(AssertionError):
        assert_recognized_user_agent(value)
