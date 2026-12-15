"""Auditoría de seguridad: acceso cruzado, límites de tasa, alta de comercios y secretos."""
import json

import boto3
import pytest
import responses

from codi import context, merchants
from codi.handlers import merchants as h_merchants, payments as h_payments, webhook as h_webhook
from conftest import PEY, SITE, WEBHOOK_SECRET, qr_event, sign
from test_handlers import call, ev

OTHER_SITE = "https://otra.example.com"


@pytest.fixture(autouse=True)
def _inject(ctx):
    context.set_context(ctx)
    yield
    context.set_context(None)


def _auth(m):
    return {"authorization": f"Bearer {m['merchantToken']}"}


def _second_merchant(ctx):
    m = merchants.register(ctx, site_url=OTHER_SITE, pey_api_key="otra_api_key_ejemplo", name="Otra")
    merchants.set_webhook_secret(ctx, m["merchantId"], WEBHOOK_SECRET)
    return m


def _qr(m, order="1", amount="10.00"):
    responses.post(f"{PEY}/codi/qr", json={"id": "qr_" + order, "qrString": "x", "qrImage": "i"}, status=201)
    mid = m["merchantId"]
    return call(h_payments, ev("POST", f"/merchants/{mid}/payments",
                               {"orderId": order, "amount": amount, "method": "qr"}, _auth(m), {"merchantId": mid}))


# --- acceso cruzado entre tiendas

@responses.activate
def test_token_of_one_store_cannot_use_the_path_of_another(ctx, merchant):
    other = _second_merchant(ctx)
    s, pay = _qr(merchant)
    assert s == 201
    mid_b = merchant["merchantId"]
    # el token de A en la ruta de B: 401 al crear, consultar y probar conexión
    assert call(h_payments, ev("POST", f"/merchants/{mid_b}/payments", {"orderId": "9", "amount": "5.00", "method": "qr"},
                               _auth(other), {"merchantId": mid_b}))[0] == 401
    assert call(h_payments, ev("GET", f"/merchants/{mid_b}/payments/{pay['paymentId']}", None, _auth(other),
                               {"merchantId": mid_b, "paymentId": pay["paymentId"]}))[0] == 401
    assert call(h_merchants, ev("GET", f"/merchants/{mid_b}", None, _auth(other), {"merchantId": mid_b}))[0] == 401
    assert call(h_merchants, ev("PUT", f"/merchants/{mid_b}/webhook-secret", {"webhookSecret": WEBHOOK_SECRET},
                                _auth(other), {"merchantId": mid_b}))[0] == 401


@responses.activate
def test_payment_id_of_another_store_is_404_on_my_own_path(ctx, merchant):
    other = _second_merchant(ctx)
    s, pay = _qr(merchant)
    mid_a = other["merchantId"]
    s, _ = call(h_payments, ev("GET", f"/merchants/{mid_a}/payments/{pay['paymentId']}", None, _auth(other),
                               {"merchantId": mid_a, "paymentId": pay["paymentId"]}))
    assert s == 404


@responses.activate
def test_webhook_signed_with_another_stores_secret_is_rejected(ctx, merchant):
    other = _second_merchant(ctx)
    other_secret = "whsec_" + __import__("base64").b64encode(b"otro-secreto-de-pruebas-32-bytes!").decode()
    merchants.set_webhook_secret(ctx, other["merchantId"], other_secret)
    s, pay = _qr(merchant)
    body = qr_event({**pay, "orderId": "1"})
    mid = merchant["merchantId"]
    s, _ = call(h_webhook, ev("POST", f"/webhooks/pey/{mid}", body,
                              {k.upper(): v for k, v in sign(body, secret=other_secret).items()}, {"merchantId": mid}))
    assert s == 401
    assert ctx.repo.get_payment(pay["paymentId"])["status"] == "PENDING"


# --- límite de tasa

@responses.activate
def test_create_payment_is_rate_limited_per_store(ctx, merchant):
    ctx.settings.create_limit_per_minute = 3
    codes = [_qr(merchant, order=str(i))[0] for i in range(5)]
    assert codes == [201, 201, 201, 429, 429]
    ctx.now.t += 61  # ventana nueva
    assert _qr(merchant, order="99")[0] == 201


@responses.activate
def test_rate_limit_of_one_store_does_not_block_another(ctx, merchant):
    other = _second_merchant(ctx)
    ctx.settings.create_limit_per_minute = 1
    assert _qr(merchant)[0] == 201 and _qr(merchant, order="2")[0] == 429
    assert _qr(other, order="3")[0] == 201


@responses.activate
def test_status_polling_is_rate_limited_per_payment(ctx, merchant):
    ctx.settings.status_limit_per_minute = 4
    s, pay = _qr(merchant)
    mid, pid = merchant["merchantId"], pay["paymentId"]
    responses.get(f"{PEY}/transaction/codi/qr/qr_1", json={"items": []})
    codes = [call(h_payments, ev("GET", f"/merchants/{mid}/payments/{pid}", None, _auth(merchant),
                                  {"merchantId": mid, "paymentId": pid}))[0] for _ in range(6)]
    assert codes == [200, 200, 200, 200, 429, 429]


@responses.activate
def test_rate_limited_response_has_retry_after(ctx, merchant):
    ctx.settings.create_limit_per_minute = 1
    _qr(merchant)
    mid = merchant["merchantId"]
    r = h_payments.handler(ev("POST", f"/merchants/{mid}/payments", {"orderId": "2", "amount": "5.00", "method": "qr"},
                              _auth(merchant), {"merchantId": mid}), None)
    assert r["statusCode"] == 429 and r["headers"]["retry-after"] == "60"


# --- alta de comercios

@pytest.mark.parametrize("url", [
    "https://localhost", "https://127.0.0.1", "https://10.0.0.5/x", "https://169.254.169.254",
    "https://[::1]", "https://tienda.local", "https://intranet", "https://usuario@tienda.example.com",
])
def test_site_url_rejects_internal_hosts(ctx, url):
    with pytest.raises(ValueError):
        merchants.register(ctx, site_url=url, pey_api_key="k")


def test_registration_code_comes_from_secrets_manager(ctx):
    sm = boto3.client("secretsmanager")
    arn = sm.create_secret(Name="codigo-de-alta", SecretString="codigo-guardado")["ARN"]
    ctx.settings.registration_code_secret = arn
    with pytest.raises(PermissionError):
        merchants.register(ctx, site_url=SITE, pey_api_key="k", registration_code="mal")
    with pytest.raises(PermissionError):
        merchants.register(ctx, site_url=SITE, pey_api_key="k")
    assert merchants.register(ctx, site_url=SITE, pey_api_key="k", registration_code="codigo-guardado")


def test_registration_fails_closed_if_secret_cannot_be_read(ctx):
    ctx.settings.registration_code_secret = "arn:aws:secretsmanager:us-east-1:123456789012:secret:no-existe-AbCdEf"
    with pytest.raises(Exception):
        merchants.register(ctx, site_url=SITE, pey_api_key="k")
    assert not ctx.repo.merchants.scan()["Items"]


def test_webhook_url_is_complete_on_a_cold_instance(ctx, merchant):
    ctx.settings.public_base_url = ""  # instancia nueva: nadie ha hecho POST /merchants todavía
    mid = merchant["merchantId"]
    s, out = call(h_merchants, ev("GET", f"/merchants/{mid}", None, _auth(merchant), {"merchantId": mid}))
    assert s == 200 and out["webhookUrl"] == f"https://api.example.com/webhooks/pey/{mid}"


def test_errors_do_not_leak_internals(ctx, merchant, monkeypatch):
    def boom(*a, **k):
        raise RuntimeError("clave-super-secreta en la traza")
    monkeypatch.setattr("codi.payments.create", boom)
    mid = merchant["merchantId"]
    r = h_payments.handler(ev("POST", f"/merchants/{mid}/payments", {"orderId": "1"}, _auth(merchant),
                              {"merchantId": mid}), None)
    assert r["statusCode"] == 500 and "secreta" not in r["body"]
