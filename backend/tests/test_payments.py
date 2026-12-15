import json
from decimal import Decimal

import pytest
import responses

from codi import payments
from conftest import PEY

BASE = {"orderId": "101", "amount": "150.00", "concept": "Pedido 101 en Tienda con un nombre larguisimo",
        "successUrl": "https://tienda.example.com/gracias", "backUrl": "https://tienda.example.com/carrito"}


def body_of(call):
    return json.loads(call.request.body)


@responses.activate
def test_create_qr_calls_pey_and_stores_pending(ctx, merchant):
    responses.post(f"{PEY}/codi/qr", json={"id": "qr123", "qrString": "000201...", "qrImage": "iVBOR"}, status=201)
    m = ctx.repo.get_merchant(merchant["merchantId"])
    p = payments.create(ctx, m, {**BASE, "method": "qr"})
    sent = body_of(responses.calls[0])
    assert sent["amount"] == 150.0 and sent["generateImage"] is True
    assert len(sent["concept"]) <= 40 and sent["expiration"] >= 360
    assert sent["numRef"].isdigit() and 1 <= len(sent["numRef"]) <= 7
    assert sent["metadata"]["paymentId"] == p["paymentId"] and sent["metadata"]["orderId"] == "101"
    assert responses.calls[0].request.headers["Authorization"] == "Bearer pey_test_api_key_ejemplo"
    assert p["status"] == "PENDING" and p["qrImage"] == "iVBOR" and p["codiQrId"] == "qr123"
    assert p["expiresAt"] == ctx.now() + ctx.settings.default_expiration
    assert ctx.repo.get_payment(p["paymentId"])["openKey"] == "PENDING"


@responses.activate
def test_create_push_sends_phone_and_stores_transaction(ctx, merchant):
    responses.post(f"{PEY}/codi/pn", json={"transactionId": "01TX", "codiId": "123"}, status=200)
    m = ctx.repo.get_merchant(merchant["merchantId"])
    p = payments.create(ctx, m, {**BASE, "method": "push", "phoneNumber": "5512345678"})
    assert body_of(responses.calls[0])["phoneNumber"] == "5512345678"
    assert ctx.repo.get_payment(p["paymentId"])["transactionId"] == "01TX"


def test_push_requires_valid_phone(ctx, merchant):
    m = ctx.repo.get_merchant(merchant["merchantId"])
    with pytest.raises(ValueError):
        payments.create(ctx, m, {**BASE, "method": "push", "phoneNumber": "123"})


@responses.activate
def test_create_link_uses_client_reference(ctx, merchant):
    responses.post(f"{PEY}/payment-link/create", json={"id": "01LINK", "url": "https://pay.pey.mx/x"})
    m = ctx.repo.get_merchant(merchant["merchantId"])
    p = payments.create(ctx, m, {**BASE, "method": "link"})
    sent = body_of(responses.calls[0])
    assert sent["clientReferenceId"] == p["paymentId"] and sent["successUrl"].startswith("https://")
    assert p["paymentUrl"] == "https://pay.pey.mx/x"


@responses.activate
def test_pey_error_is_surfaced_and_nothing_is_stored(ctx, merchant):
    responses.post(f"{PEY}/codi/qr", json={"error": {"type": "INVALID_AMOUNT", "message": "mal"}}, status=400)
    m = ctx.repo.get_merchant(merchant["merchantId"])
    with pytest.raises(payments.PeyUnavailable):
        payments.create(ctx, m, {**BASE, "method": "qr"})
    assert ctx.repo.payments.scan()["Items"] == []


def test_effective_status_expires_pending(ctx):
    item = {"status": "PENDING", "expiresAt": 100}
    assert payments.effective_status(item, 99) == "PENDING"
    assert payments.effective_status(item, 101) == "EXPIRED"
    assert payments.effective_status({"status": "PAID", "expiresAt": 100}, 500) == "PAID"
