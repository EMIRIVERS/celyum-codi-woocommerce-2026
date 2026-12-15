"""Webhook de pey: firma Standard Webhooks, deduplicación, casado y validación del pago."""
import json
import logging

from standardwebhooks import Webhook
from standardwebhooks.webhooks import WebhookVerificationError

from . import money, notify
from .merchants import get_secrets

log = logging.getLogger(__name__)
PAID_EVENTS = ("codi.qr.payment_received", "codi.pn.payment_received")


def find_payment(ctx, merchant_id: str, p: dict):
    ext = (p.get("metadata") or {}).get("externalMetadata") or {}
    for pid in (ext.get("paymentId"), p.get("clientReferenceId")):
        if pid:
            it = ctx.repo.get_payment(str(pid))
            if it and it["merchantId"] == merchant_id:
                return it
    for index, attr, key in (("byQr", "codiQrId", "codiQrId"), ("byLink", "paymentLinkId", "paymentLinkId"),
                             ("byTx", "transactionId", "transactionId")):
        if p.get(key):
            it = ctx.repo.find_by(index, attr, str(p[key]), merchant_id)
            if it:
                return it
    return None


def apply_payment(ctx, merchant: dict, payment: dict, *, amount, tx_id: str, num_ref, paid_at: int) -> str:
    """Valida y aplica un pago (webhook o conciliación). Devuelve el resultado como cadena."""
    now = ctx.now()
    if amount != money.parse_amount(payment["amount"]):
        ctx.repo.add_anomaly(payment["paymentId"], {"type": "amount_mismatch", "expected": payment["amount"],
                                                     "received": money.to_str(amount), "transactionId": tx_id, "at": now})
        log.warning("monto distinto en %s", payment["paymentId"])
        return "amount_mismatch"
    if num_ref not in (None, "") and payment.get("numRef") and str(int(num_ref)) != payment["numRef"]:
        ctx.repo.add_anomaly(payment["paymentId"], {"type": "reference_mismatch", "expected": payment["numRef"],
                                                     "received": str(num_ref), "transactionId": tx_id, "at": now})
        return "reference_mismatch"
    late = now > int(payment["expiresAt"])
    if ctx.repo.mark_paid(payment["paymentId"], tx_id, str(num_ref or payment.get("numRef", "")), paid_at, late):
        fresh = ctx.repo.get_payment(payment["paymentId"])
        notify.send(ctx, merchant, fresh)
        return "paid"
    current = ctx.repo.get_payment(payment["paymentId"])
    if current.get("transactionId") == tx_id:
        return "already_paid"
    if tx_id not in [e["transactionId"] for e in current.get("extraPayments", [])]:
        ctx.repo.add_extra_payment(payment["paymentId"], {"transactionId": tx_id, "amount": money.to_str(amount),
                                                           "paidAt": paid_at, "at": now})
    return "extra_payment"


def _handle(ctx, merchant: dict, payload: dict) -> str:
    kind = payload.get("type")
    if kind in PAID_EVENTS:
        payment = find_payment(ctx, merchant["merchantId"], payload)
        if not payment:
            log.warning("pago sin cobro asociado: %s", payload.get("transactionId"))
            return "unmatched"
        return apply_payment(ctx, merchant, payment, amount=money.from_pey(payload["amount"]),
                             tx_id=str(payload["transactionId"]), num_ref=payload.get("numRef"),
                             paid_at=int(payload.get("datePaid", ctx.now())))
    if kind == "payment_link.status_updated":
        if payload.get("status") != "PAID" or float(payload.get("remainingAmount", 1)) != 0:
            return "ignored"
        payment = find_payment(ctx, merchant["merchantId"], payload)
        if not payment:
            return "unmatched"
        txs = payload.get("transactions") or []
        if not txs:
            return "ignored"
        total = sum((money.from_pey((t.get("amountBreakdown") or {}).get("base", t["amount"])) for t in txs),
                    money.from_pey(0))
        return apply_payment(ctx, merchant, payment, amount=total, tx_id=str(txs[-1]["transactionId"]),
                             num_ref=None, paid_at=int(txs[-1].get("datePaid", ctx.now())))
    return "ignored"


def process(ctx, merchant_id: str, headers: dict, raw_body: bytes):
    """Devuelve (código HTTP, cuerpo). 401 firma inválida; 5xx para que pey reintente."""
    merchant = ctx.repo.get_merchant(merchant_id)
    if not merchant or "webhookSecretEnc" not in merchant:
        return 404, {"error": "comercio no configurado"}
    secret = get_secrets(ctx, merchant)["webhook_secret"]
    h = {k.lower(): v for k, v in headers.items()}
    wh_headers = {k: h.get(k, "") for k in ("webhook-id", "webhook-timestamp", "webhook-signature")}
    try:
        # Se verifica sobre el cuerpo crudo; el SDK valida también la ventana de 5 min del timestamp.
        Webhook(secret).verify(raw_body, wh_headers, json_parse=False)
        payload = json.loads(raw_body)
    except (WebhookVerificationError, ValueError, UnicodeDecodeError):
        return 401, {"error": "firma inválida"}

    key = f"{merchant_id}#{wh_headers['webhook-id']}"
    state = ctx.repo.claim_event(key, ctx.now())
    if state == "done":
        return 200, {"result": "duplicate"}
    if state == "busy":
        return 409, {"error": "en proceso, reintente"}
    try:
        result = _handle(ctx, merchant, payload)
    except Exception:
        log.exception("fallo procesando webhook %s", key)
        ctx.repo.release_event(key)   # libera la clave para que el reintento de pey sí se procese
        return 500, {"error": "error interno"}
    ctx.repo.finish_event(key, result)
    return 200, {"result": result}

