"""Creación y consulta de cobros contra el API de pey (con la API key del propio comercio)."""
import re
import secrets
from decimal import Decimal

from . import money
from .merchants import get_secrets
from .pey import PeyError

METHODS = ("push", "qr", "link")
LINK_VALIDITY = 24 * 3600


class PeyUnavailable(Exception):
    """pey rechazó la solicitud o no respondió."""

    def __init__(self, status: int, pey_type: str, message: str):
        super().__init__(message)
        self.status, self.pey_type = status, pey_type


class RateLimited(Exception):
    """Demasiadas peticiones en la ventana vigente."""

    def __init__(self, retry_after: int = 60):
        super().__init__("Demasiadas solicitudes; espera un momento")
        self.retry_after = retry_after


def effective_status(item: dict, now: int) -> str:
    if item["status"] == "PENDING" and now > item["expiresAt"]:
        return "EXPIRED"
    return item["status"]


def _https(url, field):
    if not isinstance(url, str) or not url.startswith("https://") or len(url) > 2000:
        raise ValueError(f"{field} debe ser una URL https")
    return url


def public_view(item: dict, now: int) -> dict:
    status = effective_status(item, now)
    out = {k: item[k] for k in ("paymentId", "orderId", "method", "numRef", "expiresAt") if k in item}
    out.update(status=status, amount=item["amount"])
    for k in ("qrImage", "qrString", "paymentUrl", "codiQrId"):
        if item.get(k):
            out[k] = item[k]
    if status == "PAID":
        out.update(transactionId=item.get("transactionId"), paidAt=item.get("paidAt"),
                   paidNumRef=item.get("paidNumRef"))
    return out


def create(ctx, merchant: dict, data: dict) -> dict:
    if ctx.repo.hit("create#" + merchant["merchantId"], ctx.now()) > ctx.settings.create_limit_per_minute:
        raise RateLimited()
    method = data.get("method")
    if method not in METHODS:
        raise ValueError("method debe ser push, qr o link")
    order_id = str(data.get("orderId") or "").strip()
    if not order_id or len(order_id) > 64:
        raise ValueError("orderId requerido")
    amount = money.parse_amount(data.get("amount"))
    concept = (str(data.get("concept") or f"Pedido {order_id}").strip() or f"Pedido {order_id}")[:40]
    expiration = int(data.get("expiration") or ctx.settings.default_expiration)
    expiration = max(360, min(expiration, 86400))
    phone = str(data.get("phoneNumber") or "")
    if method == "push" and not re.fullmatch(r"[0-9]{10}", phone):
        raise ValueError("phoneNumber debe tener 10 dígitos")
    if method == "link":
        success, back = _https(data.get("successUrl"), "successUrl"), _https(data.get("backUrl"), "backUrl")

    payment_id = "pay_" + secrets.token_hex(12)
    num_ref = str(secrets.randbelow(9_999_999) + 1)
    meta = {"paymentId": payment_id, "orderId": order_id}
    now = ctx.now()
    item = {"paymentId": payment_id, "merchantId": merchant["merchantId"], "orderId": order_id,
            "method": method, "amount": money.to_str(amount), "concept": concept, "numRef": num_ref,
            "status": "PENDING", "openKey": "PENDING", "createdAt": now,
            "expiresAt": now + (LINK_VALIDITY if method == "link" else expiration)}
    pey = ctx.pey(get_secrets(ctx, merchant)["api_key"])
    try:
        if method == "qr":
            r = pey.create_qr({"amount": float(amount), "concept": concept, "expiration": expiration,
                               "numRef": num_ref, "generateImage": True, "metadata": meta})
            item.update(codiQrId=r["id"], qrString=r.get("qrString", ""), qrImage=r.get("qrImage") or "")
        elif method == "push":
            r = pey.create_push({"amount": float(amount), "phoneNumber": phone, "concept": concept,
                                 "expiration": expiration, "numRef": num_ref, "metadata": meta})
            item.update(transactionId=r["transactionId"])
        else:
            r = pey.create_payment_link({"amount": float(amount), "successUrl": success, "backUrl": back,
                                         "clientReferenceId": payment_id, "metadata": meta})
            item.update(paymentLinkId=r["id"], paymentUrl=r["url"])
    except PeyError as exc:
        raise PeyUnavailable(exc.status, exc.pey_type, exc.message or "pey no respondió") from exc
    ctx.repo.put_payment({k: v for k, v in item.items() if v != ""})
    return public_view(item, now)


def get_status(ctx, merchant: dict, payment_id: str):
    """Estado del cobro; si sigue pendiente consulta a pey como respaldo (máx. cada 30 s)."""
    from . import reconcile

    item = ctx.repo.get_payment(payment_id)
    if not item or item["merchantId"] != merchant["merchantId"]:
        return None
    now = ctx.now()
    if ctx.repo.hit("status#" + payment_id, now) > ctx.settings.status_limit_per_minute:
        raise RateLimited()
    if (effective_status(item, now) == "PENDING"
            and now - int(item.get("lastCheckedAt", 0)) >= ctx.settings.refresh_interval):
        try:
            reconcile.check_payment(ctx, merchant, item)
        except PeyError:
            pass  # el respaldo es oportunista; el estado guardado sigue siendo válido
        item = ctx.repo.get_payment(payment_id)
    return public_view(item, now)
