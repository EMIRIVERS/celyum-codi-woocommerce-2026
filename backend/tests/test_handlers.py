"""Pruebas de extremo a extremo por la capa HTTP (eventos de API Gateway HTTP v2)."""
import base64
import json

import pytest
import responses

from codi import context
from codi.handlers import merchants as h_merchants, payments as h_payments, webhook as h_webhook
from conftest import PEY, SITE, WEBHOOK_SECRET, qr_event, sign


@pytest.fixture(autouse=True)
def _inject(ctx):
    context.set_context(ctx)
    yield
    context.set_context(None)


def ev(method, path, body=None, headers=None, params=None, b64=False):
    raw = json.dumps(body) if isinstance(body, (dict, list)) else (body or "")
    if b64:
        raw = base64.b64encode(raw.encode()).decode()
    return {"requestContext": {"http": {"method": method}, "domainName": "api.example.com"},
            "rawPath": path, "headers": headers or {}, "body": raw, "isBase64Encoded": b64,
            "pathParameters": params or {}, "queryStringParameters": {}}


def call(h, e):
    r = h.handler(e, None)
    return r["statusCode"], json.loads(r["body"])


@responses.activate
def test_full_flow_over_http(ctx):
    s, reg = call(h_merchants, ev("POST", "/merchants", {"siteUrl": SITE, "peyApiKey": "pey_api_key_ejemplo"}))
    assert s == 201
    mid, auth = reg["merchantId"], {"authorization": f"Bearer {reg['merchantToken']}"}
    s, _ = call(h_merchants, ev("PUT", f"/merchants/{mid}/webhook-secret", {"webhookSecret": WEBHOOK_SECRET},
                                auth, {"merchantId": mid}))
    assert s == 200

    responses.post(f"{PEY}/codi/qr", json={"id": "qr1", "qrString": "x", "qrImage": "i"}, status=201)
    s, pay = call(h_payments, ev("POST", f"/merchants/{mid}/payments",
                                 {"orderId": "7", "amount": "20.00", "method": "qr", "concept": "Pedido 7",
                                  "successUrl": SITE + "/g", "backUrl": SITE + "/c"}, auth, {"merchantId": mid}))
    assert s == 201 and pay["status"] == "PENDING"

    responses.post(f"{SITE}/wp-json/pey-codi/v1/notify", json={"ok": True})
    body = qr_event({**pay, "orderId": "7", "amount": "20.00"})
    s, out = call(h_webhook, ev("POST", f"/webhooks/pey/{mid}", body, {k.upper(): v for k, v in sign(body).items()},
                                {"merchantId": mid}, b64=True))
    assert (s, out["result"]) == (200, "paid")

    s, st = call(h_payments, ev("GET", f"/merchants/{mid}/payments/{pay['paymentId']}", None, auth,
                                {"merchantId": mid, "paymentId": pay["paymentId"]}))
    assert s == 200 and st["status"] == "PAID"


def test_payments_require_auth(ctx, merchant):
    mid = merchant["merchantId"]
    s, _ = call(h_payments, ev("POST", f"/merchants/{mid}/payments", {}, {}, {"merchantId": mid}))
    assert s == 401
    s, _ = call(h_payments, ev("POST", f"/merchants/{mid}/payments", {},
                               {"authorization": "Bearer mal"}, {"merchantId": mid}))
    assert s == 401


def test_validation_errors_are_400(ctx, merchant):
    mid = merchant["merchantId"]
    auth = {"authorization": f"Bearer {merchant['merchantToken']}"}
    s, out = call(h_payments, ev("POST", f"/merchants/{mid}/payments", {"amount": "-3", "orderId": "1",
                                  "method": "qr"}, auth, {"merchantId": mid}))
    assert s == 400 and "error" in out


def test_status_of_other_merchants_payment_is_404(ctx, merchant):
    mid = merchant["merchantId"]
    auth = {"authorization": f"Bearer {merchant['merchantToken']}"}
    s, _ = call(h_payments, ev("GET", f"/merchants/{mid}/payments/nada", None, auth,
                               {"merchantId": mid, "paymentId": "nada"}))
    assert s == 404
