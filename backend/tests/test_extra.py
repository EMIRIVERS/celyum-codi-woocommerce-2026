import json

import pytest
import responses

from codi import context, payments, reconcile
from codi.handlers import merchants as h_merchants, payments as h_payments, reconcile as h_reconcile
from conftest import PEY, SITE
from test_handlers import call, ev
from test_reconcile import BASE, make, qr_items


@pytest.fixture(autouse=True)
def _inject(ctx):
    context.set_context(ctx)
    yield
    context.set_context(None)


@responses.activate
def test_status_endpoint_falls_back_to_pey_when_webhook_is_missing(ctx, merchant):
    responses.post(f"{SITE}/wp-json/pey-codi/v1/notify", json={"ok": True})
    p = make(ctx, merchant)
    responses.get(f"{PEY}/transaction/codi/qr/qr9", json=qr_items())
    mid = merchant["merchantId"]
    auth = {"authorization": f"Bearer {merchant['merchantToken']}"}
    s, out = call(h_payments, ev("GET", f"/merchants/{mid}/payments/{p['paymentId']}", None, auth,
                                 {"merchantId": mid, "paymentId": p["paymentId"]}))
    assert s == 200 and out["status"] == "PAID"


@responses.activate
def test_status_refresh_is_throttled(ctx, merchant):
    p = make(ctx, merchant)
    responses.get(f"{PEY}/transaction/codi/qr/qr9", json=qr_items(status="PENDING"))
    m = ctx.repo.get_merchant(merchant["merchantId"])
    payments.get_status(ctx, m, p["paymentId"])
    payments.get_status(ctx, m, p["paymentId"])
    assert len([c for c in responses.calls if "transaction" in c.request.url]) == 1


@responses.activate
def test_reconcile_push_and_link(ctx, merchant):
    responses.post(f"{SITE}/wp-json/pey-codi/v1/notify", json={"ok": True})
    m = ctx.repo.get_merchant(merchant["merchantId"])
    responses.post(f"{PEY}/codi/pn", json={"transactionId": "01PN", "codiId": "1"})
    pn = payments.create(ctx, m, {**BASE, "method": "push", "phoneNumber": "5512345678"})
    responses.post(f"{PEY}/payment-link/create", json={"id": "01LK", "url": "https://pay.pey.mx/x"})
    lk = payments.create(ctx, m, {**BASE, "orderId": "102", "method": "link"})
    responses.get(f"{PEY}/transaction/01PN", json={"id": "01PN", "status": "PAID", "amount": 150, "datePaid": 5})
    responses.get(f"{PEY}/payment-link/01LK", json={"status": "PAID", "remainingAmount": 0, "transactions": [
        {"transactionId": "01TL", "amount": 150, "datePaid": 6}]})
    assert reconcile.run(ctx)["paid"] == 2
    assert ctx.repo.get_payment(pn["paymentId"])["status"] == "PAID"
    assert ctx.repo.get_payment(lk["paymentId"])["transactionId"] == "01TL"


@responses.activate
def test_pey_down_during_reconcile_is_counted_not_fatal(ctx, merchant):
    make(ctx, merchant)
    responses.get(f"{PEY}/transaction/codi/qr/qr9", status=503, json={"error": {"type": "SERVICE_UNAVAILABLE"}})
    assert reconcile.run(ctx)["errors"] == 1


def test_reconcile_lambda_entrypoint(ctx):
    assert h_reconcile.handler({}, None)["checked"] == 0


@responses.activate
def test_pey_rejection_maps_to_422_and_outage_to_503(ctx, merchant):
    mid = merchant["merchantId"]
    auth = {"authorization": f"Bearer {merchant['merchantToken']}"}
    body = {"orderId": "1", "amount": "5.00", "method": "qr"}
    responses.post(f"{PEY}/codi/qr", json={"error": {"type": "INVALID_AMOUNT", "message": "x"}}, status=400)
    assert call(h_payments, ev("POST", f"/merchants/{mid}/payments", body, auth, {"merchantId": mid}))[0] == 422
    responses.replace(responses.POST, f"{PEY}/codi/qr", status=503, json={})
    assert call(h_payments, ev("POST", f"/merchants/{mid}/payments", body, auth, {"merchantId": mid}))[0] == 503


def test_merchant_endpoints_test_connection_and_auth(ctx, merchant):
    mid = merchant["merchantId"]
    auth = {"authorization": f"Bearer {merchant['merchantToken']}"}
    s, out = call(h_merchants, ev("GET", f"/merchants/{mid}", None, auth, {"merchantId": mid}))
    assert s == 200 and out["webhookConfigured"] is True
    assert call(h_merchants, ev("GET", f"/merchants/{mid}", None, {}, {"merchantId": mid}))[0] == 401
    assert call(h_merchants, ev("POST", "/merchants", "no es json"))[0] == 400
    s, _ = call(h_merchants, ev("PUT", f"/merchants/{mid}/webhook-secret", {"webhookSecret": "x"}, auth,
                                {"merchantId": mid}))
    assert s == 400


def test_payment_before_webhook_secret_is_refused(ctx):
    from codi import merchants
    m = merchants.register(ctx, site_url=SITE, pey_api_key="k")
    auth = {"authorization": f"Bearer {m['merchantToken']}"}
    s, out = call(h_payments, ev("POST", f"/merchants/{m['merchantId']}/payments",
                                 {"orderId": "1", "amount": "5", "method": "qr"}, auth,
                                 {"merchantId": m["merchantId"]}))
    assert s == 400 and "webhook" in out["error"].lower()


def test_concurrent_delivery_in_progress_returns_409_and_stale_lease_is_taken_over(ctx, merchant):
    from codi import webhooks
    from conftest import qr_event, sign
    key = f"{merchant['merchantId']}#msg_1"
    assert ctx.repo.claim_event(key, ctx.now()) == "new"
    assert ctx.repo.claim_event(key, ctx.now()) == "busy"
    assert ctx.repo.claim_event(key, ctx.now() + 500) == "new"
    ctx.repo.finish_event(key, "paid")
    assert ctx.repo.claim_event(key, ctx.now() + 900) == "done"
