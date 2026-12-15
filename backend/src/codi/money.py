"""Dinero siempre en Decimal con 2 decimales; nunca float."""
from decimal import Decimal, InvalidOperation

MAX_AMOUNT = Decimal("1000000.00")  # tope del API de push de pey
CENT = Decimal("0.01")


def parse_amount(value) -> Decimal:
    """Valida el monto que llega del plugin (cadena o número). Rechaza 0, negativos y >2 decimales."""
    if value is None or isinstance(value, bool):
        raise ValueError("Monto inválido")
    try:
        d = Decimal(str(value))
    except InvalidOperation:
        raise ValueError("Monto inválido") from None
    if not d.is_finite() or d <= 0 or d > MAX_AMOUNT or d != d.quantize(CENT):
        raise ValueError("Monto inválido: debe ser mayor a 0, con a lo más 2 decimales")
    return d.quantize(CENT)


def from_pey(value) -> Decimal:
    """Convierte el número JSON de pey a Decimal de centavos (sin ruido binario)."""
    return Decimal(str(round(float(value), 2))).quantize(CENT)


def to_str(d: Decimal) -> str:
    return str(d.quantize(CENT))
