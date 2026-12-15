from decimal import Decimal

import pytest

from codi import money


def test_parse_amount_accepts_two_decimals():
    assert money.parse_amount("150.00") == Decimal("150.00")
    assert money.parse_amount(0.01) == Decimal("0.01")


@pytest.mark.parametrize("bad", ["0", "-1", "1.005", "abc", None, "1000000.01", True])
def test_parse_amount_rejects_invalid(bad):
    with pytest.raises(ValueError):
        money.parse_amount(bad)


def test_from_pey_float_has_no_binary_noise():
    assert money.from_pey(0.1 + 0.2) == Decimal("0.30")
    assert money.from_pey(150) == Decimal("150.00")


def test_to_str_two_decimals():
    assert money.to_str(Decimal("5")) == "5.00"
