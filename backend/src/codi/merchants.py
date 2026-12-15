"""Alta de comercios y credenciales. Los secretos se guardan cifrados con KMS."""
import hashlib
import ipaddress
import hmac
import secrets
import re

from . import crypto

_FIELDS = {"api_key": "apiKeyEnc", "webhook_secret": "webhookSecretEnc", "notify_secret": "notifySecretEnc"}


def _hash(token: str) -> str:
    return hashlib.sha256(token.encode()).hexdigest()


def _enc(ctx, merchant_id: str, field: str, value: str) -> str:
    return crypto.encrypt(ctx.kms, ctx.settings.kms_key_id, value, {"merchantId": merchant_id, "field": field})


def webhook_url(ctx, merchant_id: str) -> str:
    return f"{ctx.settings.public_base_url}/webhooks/pey/{merchant_id}"


def _check_site_url(site_url: str) -> None:
    """https con nombre de dominio público: el backend le envía avisos, así que no puede apuntar a la red interna."""
    m = re.fullmatch(r"https://([A-Za-z0-9.-]+)(:\d+)?(/[^\s?#]*)?", site_url or "")
    host = m.group(1).lower() if m else ""
    if not m or "." not in host.strip(".") or host.endswith((".local", ".internal", ".localhost", ".lan")):
        raise ValueError("siteUrl debe ser una URL https válida")
    try:
        ipaddress.ip_address(host)
    except ValueError:
        return
    raise ValueError("siteUrl debe usar un nombre de dominio, no una dirección IP")


def register(ctx, site_url: str, pey_api_key: str, name: str = "", registration_code: str = None) -> dict:
    required = ctx.registration_code()
    if required and not hmac.compare_digest((registration_code or "").encode(), required.encode()):
        raise PermissionError("Código de alta inválido")
    _check_site_url(site_url)
    if not pey_api_key or len(pey_api_key) > 500:
        raise ValueError("peyApiKey requerida")
    merchant_id = "mer_" + secrets.token_hex(8)
    token = secrets.token_urlsafe(32)
    notify_secret = secrets.token_urlsafe(32)
    ctx.repo.put_merchant({
        "merchantId": merchant_id, "name": name[:100], "siteUrl": site_url.rstrip("/"),
        "tokenHash": _hash(token), "createdAt": ctx.now(),
        "apiKeyEnc": _enc(ctx, merchant_id, "api_key", pey_api_key),
        "notifySecretEnc": _enc(ctx, merchant_id, "notify_secret", notify_secret),
    })
    return {"merchantId": merchant_id, "merchantToken": token, "notifySecret": notify_secret,
            "webhookUrl": webhook_url(ctx, merchant_id)}


def authenticate(ctx, merchant_id: str, token: str):
    m = ctx.repo.get_merchant(merchant_id) if merchant_id else None
    if not m or not token:
        return None
    return m if hmac.compare_digest(m["tokenHash"], _hash(token)) else None


def set_webhook_secret(ctx, merchant_id: str, secret: str) -> None:
    if not isinstance(secret, str) or not secret.startswith("whsec_") or len(secret) < 12 or len(secret) > 200:
        raise ValueError("El secreto debe tener el formato whsec_... que muestra el portal de pey")
    ctx.repo.set_merchant_field(merchant_id, "webhookSecretEnc", _enc(ctx, merchant_id, "webhook_secret", secret))


def get_secrets(ctx, merchant: dict) -> dict:
    out = {}
    for name, attr in _FIELDS.items():
        if attr in merchant:
            out[name] = crypto.decrypt(ctx.kms, merchant[attr],
                                       {"merchantId": merchant["merchantId"], "field": name})
    return out
