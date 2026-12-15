"""Conciliación de respaldo: consulta a pey los cobros pendientes y reintenta avisos fallidos."""
import logging

from . import money, notify
from .merchants import get_secrets
from .pey import PeyError
from .webhooks import apply_payment

log = logging.getLogger(__name__)


def check_payment(ctx, merchant: dict, payment: dict) -> str:
    """Pregunta a pey si el cobro ya se pagó (por si el webhook no llegó). Devuelve el resultado."""
    ctx.repo.touch_checked(payment["paymentId"], ctx.now())
    pey = ctx.pey(get_secrets(ctx, merchant)["api_key"])
    result = "pending"
    if payment["method"] == "qr":
        paid = [t for t in reversed(pey.get_qr_transactions(payment["codiQrId"])) if t.get("status") == "PAID"]
        for t in paid:
            r = _apply(ctx, merchant, payment, t)
            result = r if result in ("pending", "amount_mismatch") else result
    elif payment["method"] == "push":
        t = pey.get_transaction(payment["transactionId"])
        if t.get("status") == "PAID":
            result = _apply(ctx, merchant, payment, t)
    else:
        link = pey.get_payment_link(payment["paymentLinkId"])
        txs = link.get("transactions") or []
        if link.get("status") == "PAID" and float(link.get("remainingAmount", 1)) == 0 and txs:
            total = sum((money.from_pey((t.get("amountBreakdown") or {}).get("base", t["amount"])) for t in txs),
                        money.from_pey(0))
            result = apply_payment(ctx, merchant, payment, amount=total, tx_id=str(txs[-1]["transactionId"]),
                                   num_ref=None, paid_at=int(txs[-1].get("datePaid", ctx.now())))
    return result


def _apply(ctx, merchant, payment, t):
    base = (t.get("amountBreakdown") or {}).get("base", t["amount"])
    return apply_payment(ctx, merchant, payment, amount=money.from_pey(base), tx_id=str(t["id"]),
                         num_ref=None, paid_at=int(t.get("datePaid", ctx.now())))


def run(ctx) -> dict:
    summary = {"checked": 0, "paid": 0, "expired": 0, "notified": 0, "errors": 0}
    for item in ctx.repo.list_open("PENDING"):
        merchant = ctx.repo.get_merchant(item["merchantId"])
        if not merchant:
            continue
        summary["checked"] += 1
        try:
            if check_payment(ctx, merchant, item) == "paid":
                summary["paid"] += 1
                continue
        except PeyError as exc:
            summary["errors"] += 1
            log.warning("conciliación de %s falló: %s", item["paymentId"], exc)
            continue
        if ctx.now() > int(item["expiresAt"]) and ctx.repo.mark_expired(item["paymentId"]):
            summary["expired"] += 1
    for item in ctx.repo.list_open("NOTIFY"):
        if int(item.get("notifyAttempts", 0)) >= ctx.settings.notify_max_total_attempts:
            continue
        merchant = ctx.repo.get_merchant(item["merchantId"])
        if merchant and notify.send(ctx, merchant, item):
            summary["notified"] += 1
    return summary
