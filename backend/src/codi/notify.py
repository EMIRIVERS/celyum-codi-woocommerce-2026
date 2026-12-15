"""Aviso firmado al plugin: HMAC-SHA256 sobre timestamp.nonce.cuerpo, con reintentos."""
import hashlib
import hmac
import json
import secrets

import requests

from .merchants import get_secrets

NOTIFY_PATH = "/wp-json/pey-codi/v1/notify"


def sign_notification(secret: str, timestamp, nonce: str, body) -> str:
    raw = body if isinstance(body, bytes) else body.encode()
    return hmac.new(secret.encode(), f"{timestamp}.{nonce}.".encode() + raw, hashlib.sha256).hexdigest()


def send(ctx, merchant: dict, payment: dict) -> bool:
    """Intenta avisar al plugin (hasta notify_attempts veces). Guarda el resultado; nunca lanza."""
    secret = get_secrets(ctx, merchant)["notify_secret"]
    payload = json.dumps({
        "event": "payment.paid", "paymentId": payment["paymentId"], "orderId": payment["orderId"],
        "status": "PAID", "amount": payment["amount"], "method": payment["method"],
        "transactionId": payment.get("transactionId", ""), "numRef": payment.get("numRef", ""),
        "paidAt": int(payment.get("paidAt", 0)), "notificationId": secrets.token_hex(8),
    }, separators=(",", ":")).encode()
    url = merchant.get("notifyUrl") or merchant["siteUrl"] + NOTIFY_PATH
    delay, attempts_done = ctx.settings.notify_backoff, 0
    ok = False
    for attempt in range(ctx.settings.notify_attempts):
        ts, nonce = str(ctx.now()), secrets.token_hex(12)
        headers = {"Content-Type": "application/json", "X-Pey-Timestamp": ts, "X-Pey-Nonce": nonce,
                   "X-Pey-Signature": sign_notification(secret, ts, nonce, payload)}
        attempts_done += 1
        try:
            r = requests.post(url, data=payload, headers=headers, timeout=5, allow_redirects=False)
            ok = 200 <= r.status_code < 300
        except requests.RequestException:
            ok = False
        if ok:
            break
        if attempt < ctx.settings.notify_attempts - 1:
            ctx.sleep(delay)
            delay *= 2
    ctx.repo.set_notify(payment["paymentId"], "sent" if ok else "failed", attempts_done)
    return ok
