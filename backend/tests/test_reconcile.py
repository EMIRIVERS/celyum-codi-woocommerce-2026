import responses

from codi import payments, reconcile
from conftest import PEY, SITE

BASE = {"orderId": "101", "amount": "150.00", "concept": "Pedido", "method": "qr",
        "successUrl": "https://tienda.example.com/g", "backUrl": "https://tienda.example.com/c"}


def make(ctx, merchant):
    responses.post(f"{PEY}/codi/qr", json={"id": "qr9", "qrString": "x", "qrImage": "i"}, status=201)
    return payments.create(ctx, ctx.repo.get_merchant(merchant["merchantId"]), BASE)


def qr_items(amount=150, tx="01TXQ", status="PAID"):
    return {"items": [{"id": tx, "status": status, "amount": amount, "datePaid": 1790000050,
                       "metadata": {"externalMetadata": {}}}], "nextToken": None}


@responses.activate
def test_missed_webhook_is_recovered_from_pey(ctx, merchant):
    responses.post(f"{SITE}/wp-json/pey-codi/v1/notify", json={"ok": True})
    p = make(ctx, merchant)
    responses.get(f"{PEY}/transaction/codi/qr/qr9", json=qr_items())
    summary = reconcile.run(ctx)
    item = ctx.repo.get_payment(p["paymentId"])
    assert item["status"] == "PAID" and item["transactionId"] == "01TXQ" and summary["paid"] == 1
    assert item["notifyStatus"] == "sent"


@responses.activate
def test_wrong_amount_from_pey_is_not_paid(ctx, merchant):
    p = make(ctx, merchant)
    responses.get(f"{PEY}/transaction/codi/qr/qr9", json=qr_items(amount=10))
    reconcile.run(ctx)
    assert ctx.repo.get_payment(p["paymentId"])["status"] == "PENDING"


@responses.activate
def test_pending_transaction_stays_pending(ctx, merchant):
    p = make(ctx, merchant)
    responses.get(f"{PEY}/transaction/codi/qr/qr9", json=qr_items(status="PENDING"))
    reconcile.run(ctx)
    assert ctx.repo.get_payment(p["paymentId"])["status"] == "PENDING"


@responses.activate
def test_expired_unpaid_is_marked_expired(ctx, merchant):
    p = make(ctx, merchant)
    ctx.now.t += ctx.settings.default_expiration + 10
    responses.get(f"{PEY}/transaction/codi/qr/qr9", json={"items": [], "nextToken": None})
    reconcile.run(ctx)
    assert ctx.repo.get_payment(p["paymentId"])["status"] == "EXPIRED"


@responses.activate
def test_failed_notifications_are_retried(ctx, merchant):
    responses.post(f"{SITE}/wp-json/pey-codi/v1/notify", status=500)
    responses.post(f"{SITE}/wp-json/pey-codi/v1/notify", status=500)
    responses.post(f"{SITE}/wp-json/pey-codi/v1/notify", status=500)
    p = make(ctx, merchant)
    responses.get(f"{PEY}/transaction/codi/qr/qr9", json=qr_items())
    reconcile.run(ctx)
    assert ctx.repo.get_payment(p["paymentId"])["notifyStatus"] == "failed"
    responses.replace(responses.POST, f"{SITE}/wp-json/pey-codi/v1/notify", json={"ok": True})
    reconcile.run(ctx)
    assert ctx.repo.get_payment(p["paymentId"])["notifyStatus"] == "sent"
