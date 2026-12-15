import json
import time

import responses

from codi import payments, webhooks
from conftest import PEY, SITE, WEBHOOK_SECRET, qr_event, sign

BASE = {"orderId": "101", "amount": "150.00", "concept": "Pedido 101", "method": "qr",
        "successUrl": "https://tienda.example.com/g", "backUrl": "https://tienda.example.com/c"}


def make_qr(ctx, merchant, qr_id="qr123", **over):
    responses.post(f"{PEY}/codi/qr", json={"id": qr_id, "qrString": "x", "qrImage": "img"}, status=201)
    m = ctx.repo.get_merchant(merchant["merchantId"])
    return payments.create(ctx, m, {**BASE, **over})


def deliver(ctx, merchant, body, **kw):
    return webhooks.process(ctx, merchant["merchantId"], sign(body, **kw), body.encode())


def notify_calls():
    return [c for c in responses.calls if c.request.url.startswith(SITE)]


def ok_notify():
    responses.post(f"{SITE}/wp-json/pey-codi/v1/notify", json={"ok": True})


@responses.activate
def test_valid_payment_marks_paid_and_notifies_plugin(ctx, merchant):
    ok_notify()
    p = make_qr(ctx, merchant)
    status, out = deliver(ctx, merchant, qr_event(p))
    assert (status, out["result"]) == (200, "paid")
    item = ctx.repo.get_payment(p["paymentId"])
    assert item["status"] == "PAID" and item["transactionId"] == "01TX0000000000000000000001"
    assert "openKey" not in item or item["openKey"] != "PENDING"
    n = notify_calls()
    assert len(n) == 1
    sent = json.loads(n[0].request.body)
    assert sent["paymentId"] == p["paymentId"] and sent["orderId"] == "101" and sent["amount"] == "150.00"
    assert sent["transactionId"] == "01TX0000000000000000000001" and sent["numRef"] == p["numRef"]
    assert ctx.repo.get_payment(p["paymentId"])["notifyStatus"] == "sent"


@responses.activate
def test_notification_is_signed_with_hmac(ctx, merchant):
    from codi import merchants, notify
    ok_notify()
    p = make_qr(ctx, merchant)
    deliver(ctx, merchant, qr_event(p))
    req = notify_calls()[0].request
    secret = merchants.get_secrets(ctx, ctx.repo.get_merchant(merchant["merchantId"]))["notify_secret"]
    expected = notify.sign_notification(secret, req.headers["X-Pey-Timestamp"], req.headers["X-Pey-Nonce"], req.body)
    assert req.headers["X-Pey-Signature"] == expected


@responses.activate
def test_duplicate_webhook_id_is_ignored(ctx, merchant):
    ok_notify()
    p = make_qr(ctx, merchant)
    body = qr_event(p)
    assert deliver(ctx, merchant, body)[1]["result"] == "paid"
    status, out = deliver(ctx, merchant, body)
    assert (status, out["result"]) == (200, "duplicate")
    assert len(notify_calls()) == 1


@responses.activate
def test_invalid_signature_is_rejected_and_changes_nothing(ctx, merchant):
    p = make_qr(ctx, merchant)
    body = qr_event(p)
    bad = sign(body, secret="whsec_" + "QUJDRA==" * 4)
    status, _ = webhooks.process(ctx, merchant["merchantId"], bad, body.encode())
    assert status == 401
    tampered = body.replace("150.0", "1.0")
    status, _ = webhooks.process(ctx, merchant["merchantId"], sign(body), tampered.encode())
    assert status == 401
    assert ctx.repo.get_payment(p["paymentId"])["status"] == "PENDING"


@responses.activate
def test_old_timestamp_is_rejected(ctx, merchant):
    p = make_qr(ctx, merchant)
    body = qr_event(p)
    status, _ = webhooks.process(ctx, merchant["merchantId"], sign(body, ts=int(time.time()) - 3600), body.encode())
    assert status == 401


@responses.activate
def test_amount_mismatch_is_not_paid(ctx, merchant):
    p = make_qr(ctx, merchant)
    status, out = deliver(ctx, merchant, qr_event(p, amount=100))
    assert (status, out["result"]) == (200, "amount_mismatch")
    item = ctx.repo.get_payment(p["paymentId"])
    assert item["status"] == "PENDING" and item["anomalies"][0]["type"] == "amount_mismatch"
    assert notify_calls() == []


@responses.activate
def test_numref_mismatch_is_not_paid(ctx, merchant):
    p = make_qr(ctx, merchant)
    other = "1" if p["numRef"] != "1" else "2"
    status, out = deliver(ctx, merchant, qr_event(p, num_ref=other))
    assert out["result"] == "reference_mismatch"
    assert ctx.repo.get_payment(p["paymentId"])["status"] == "PENDING"


@responses.activate
def test_qr_paid_twice_notifies_once_and_records_extra(ctx, merchant):
    ok_notify()
    p = make_qr(ctx, merchant)
    assert deliver(ctx, merchant, qr_event(p, tx="01TXA"), msg_id="m1")[1]["result"] == "paid"
    status, out = deliver(ctx, merchant, qr_event(p, tx="01TXB"), msg_id="m2")
    assert (status, out["result"]) == (200, "extra_payment")
    item = ctx.repo.get_payment(p["paymentId"])
    assert item["status"] == "PAID" and item["transactionId"] == "01TXA"
    assert [e["transactionId"] for e in item["extraPayments"]] == ["01TXB"]
    assert len(notify_calls()) == 1


@responses.activate
def test_payment_after_expiry_is_still_accepted_and_flagged(ctx, merchant):
    ok_notify()
    p = make_qr(ctx, merchant)
    ctx.repo.payments.update_item(Key={"paymentId": p["paymentId"]}, UpdateExpression="SET expiresAt = :e",
                                  ExpressionAttributeValues={":e": ctx.now() - 10})
    assert ctx.repo.get_payment(p["paymentId"])["status"] == "PENDING"
    assert deliver(ctx, merchant, qr_event(p))[1]["result"] == "paid"
    assert ctx.repo.get_payment(p["paymentId"])["paidLate"] is True


@responses.activate
def test_unknown_payment_is_acknowledged_but_unmatched(ctx, merchant):
    p = make_qr(ctx, merchant)
    ghost = {**p, "paymentId": "no-existe"}
    status, out = deliver(ctx, merchant, qr_event(ghost, qr_id="zzz"))
    assert (status, out["result"]) == (200, "unmatched")


@responses.activate
def test_payment_of_another_merchant_is_not_matched(ctx, merchant):
    from codi import merchants
    p = make_qr(ctx, merchant)
    other = merchants.register(ctx, site_url="https://otra.example.com", pey_api_key="k2")
    merchants.set_webhook_secret(ctx, other["merchantId"], WEBHOOK_SECRET)
    body = qr_event(p)
    status, out = webhooks.process(ctx, other["merchantId"], sign(body), body.encode())
    assert out["result"] == "unmatched"
    assert ctx.repo.get_payment(p["paymentId"])["status"] == "PENDING"


@responses.activate
def test_match_by_qr_id_when_metadata_missing(ctx, merchant):
    ok_notify()
    p = make_qr(ctx, merchant)
    status, out = deliver(ctx, merchant, qr_event(p, ext=False))
    assert out["result"] == "paid"


@responses.activate
def test_push_payment_matched_by_transaction_id(ctx, merchant):
    ok_notify()
    responses.post(f"{PEY}/codi/pn", json={"transactionId": "01PUSH", "codiId": "1"})
    m = ctx.repo.get_merchant(merchant["merchantId"])
    p = payments.create(ctx, m, {**BASE, "method": "push", "phoneNumber": "5512345678"})
    ev = {"amount": 150, "apiKeyId": "k", "concept": "x", "datePaid": 1, "metadata": {"externalMetadata": {}},
          "numRef": p["numRef"], "transactionId": "01PUSH", "type": "codi.pn.payment_received"}
    assert deliver(ctx, merchant, json.dumps(ev))[1]["result"] == "paid"


@responses.activate
def test_payment_link_paid_event(ctx, merchant):
    ok_notify()
    responses.post(f"{PEY}/payment-link/create", json={"id": "01LINK", "url": "https://pay.pey.mx/x"})
    m = ctx.repo.get_merchant(merchant["merchantId"])
    p = payments.create(ctx, m, {**BASE, "method": "link"})
    ev = {"apiKeyId": "k", "type": "payment_link.status_updated", "paymentLinkId": "01LINK", "status": "PAID",
          "clientReferenceId": p["paymentId"], "remainingAmount": 0,
          "transactions": [{"transactionId": "01T9", "paymentMethod": "CARD", "datePaid": 1, "amount": 150}]}
    assert deliver(ctx, merchant, json.dumps(ev))[1]["result"] == "paid"
    assert ctx.repo.get_payment(p["paymentId"])["status"] == "PAID"


@responses.activate
def test_payment_link_processing_does_not_pay(ctx, merchant):
    responses.post(f"{PEY}/payment-link/create", json={"id": "01LINK", "url": "https://pay.pey.mx/x"})
    m = ctx.repo.get_merchant(merchant["merchantId"])
    p = payments.create(ctx, m, {**BASE, "method": "link"})
    ev = {"apiKeyId": "k", "type": "payment_link.status_updated", "paymentLinkId": "01LINK", "status": "PROCESSING",
          "clientReferenceId": p["paymentId"], "remainingAmount": 150, "transactions": []}
    assert deliver(ctx, merchant, json.dumps(ev))[1]["result"] == "ignored"
    assert ctx.repo.get_payment(p["paymentId"])["status"] == "PENDING"


@responses.activate
def test_failure_midway_releases_dedupe_so_pey_can_retry(ctx, merchant, monkeypatch):
    ok_notify()
    p = make_qr(ctx, merchant)
    body = qr_event(p)
    real = ctx.repo.mark_paid
    monkeypatch.setattr(ctx.repo, "mark_paid", lambda *a, **k: (_ for _ in ()).throw(RuntimeError("dynamo caído")))
    status, _ = deliver(ctx, merchant, body)
    assert status == 500
    monkeypatch.setattr(ctx.repo, "mark_paid", real)
    status, out = deliver(ctx, merchant, body)
    assert (status, out["result"]) == (200, "paid")


@responses.activate
def test_notification_retries_then_succeeds(ctx, merchant):
    responses.post(f"{SITE}/wp-json/pey-codi/v1/notify", status=503)
    responses.post(f"{SITE}/wp-json/pey-codi/v1/notify", status=503)
    responses.post(f"{SITE}/wp-json/pey-codi/v1/notify", json={"ok": True})
    p = make_qr(ctx, merchant)
    assert deliver(ctx, merchant, qr_event(p))[1]["result"] == "paid"
    assert len(notify_calls()) == 3 and len(ctx.sleeps) == 2
    assert ctx.repo.get_payment(p["paymentId"])["notifyStatus"] == "sent"


@responses.activate
def test_notification_failure_does_not_fail_webhook(ctx, merchant):
    responses.post(f"{SITE}/wp-json/pey-codi/v1/notify", status=500)
    p = make_qr(ctx, merchant)
    status, out = deliver(ctx, merchant, qr_event(p))
    assert (status, out["result"]) == (200, "paid")
    item = ctx.repo.get_payment(p["paymentId"])
    assert item["notifyStatus"] == "failed" and item["openKey"] == "NOTIFY"
