"""Fixtures compartidas: DynamoDB y KMS simulados con moto, reloj y sleep falsos."""
import base64
import json
import os
import time
from datetime import datetime, timezone

import boto3
import pytest
from moto import mock_aws
from standardwebhooks import Webhook

os.environ.setdefault("AWS_DEFAULT_REGION", "us-east-1")
os.environ.setdefault("AWS_ACCESS_KEY_ID", "testing")
os.environ.setdefault("AWS_SECRET_ACCESS_KEY", "testing")

PEY = "https://api.pey.mx"
# Secreto de ejemplo con el formato whsec_<base64>; no es un secreto real.
WEBHOOK_SECRET = "whsec_" + base64.b64encode(b"ejemplo-secreto-de-pruebas-32-by").decode()
SITE = "https://tienda.example.com"


class Clock:
    def __init__(self, t=None):
        self.t = int(time.time()) if t is None else t

    def __call__(self):
        return self.t


def _gsi(name, hash_key, range_key=None):
    schema = [{"AttributeName": hash_key, "KeyType": "HASH"}]
    attrs = [{"AttributeName": hash_key, "AttributeType": "S"}]
    if range_key:
        schema.append({"AttributeName": range_key, "KeyType": "RANGE"})
        attrs.append({"AttributeName": range_key, "AttributeType": "N"})
    return (
        {"IndexName": name, "KeySchema": schema, "Projection": {"ProjectionType": "ALL"}},
        attrs,
    )


@pytest.fixture
def aws():
    with mock_aws():
        yield


@pytest.fixture
def ctx(aws):
    from codi.context import Context
    from codi.config import Settings

    ddb = boto3.resource("dynamodb")
    kms = boto3.client("kms")
    key_id = kms.create_key()["KeyMetadata"]["KeyId"]

    ddb.create_table(
        TableName="merchants",
        KeySchema=[{"AttributeName": "merchantId", "KeyType": "HASH"}],
        AttributeDefinitions=[{"AttributeName": "merchantId", "AttributeType": "S"}],
        BillingMode="PAY_PER_REQUEST",
    )
    gsis = [_gsi("byQr", "codiQrId"), _gsi("byTx", "transactionId"),
            _gsi("byLink", "paymentLinkId"), _gsi("open", "openKey", "createdAt")]
    attrs = {"paymentId": "S"}
    defs = [{"AttributeName": "paymentId", "AttributeType": "S"}]
    for _, a in gsis:
        for d in a:
            if d["AttributeName"] not in attrs:
                attrs[d["AttributeName"]] = d["AttributeType"]
                defs.append(d)
    ddb.create_table(
        TableName="payments",
        KeySchema=[{"AttributeName": "paymentId", "KeyType": "HASH"}],
        AttributeDefinitions=defs,
        GlobalSecondaryIndexes=[g for g, _ in gsis],
        BillingMode="PAY_PER_REQUEST",
    )
    ddb.create_table(
        TableName="events",
        KeySchema=[{"AttributeName": "eventKey", "KeyType": "HASH"}],
        AttributeDefinitions=[{"AttributeName": "eventKey", "AttributeType": "S"}],
        BillingMode="PAY_PER_REQUEST",
    )
    settings = Settings(
        merchants_table="merchants", payments_table="payments", events_table="events",
        kms_key_id=key_id, pey_base_url=PEY, public_base_url="https://api.example.com",
    )
    sleeps = []
    c = Context.build(settings, ddb=ddb, kms=kms, now=Clock(), sleep=sleeps.append)
    c.sleeps = sleeps
    return c


@pytest.fixture
def merchant(ctx):
    """Comercio dado de alta con su secreto de webhook ya configurado."""
    from codi import merchants

    m = merchants.register(ctx, site_url=SITE, pey_api_key="pey_test_api_key_ejemplo", name="Tienda")
    merchants.set_webhook_secret(ctx, m["merchantId"], WEBHOOK_SECRET)
    return m


def sign(body: bytes | str, secret=WEBHOOK_SECRET, msg_id="msg_1", ts=None):
    """Cabeceras Standard Webhooks reales firmadas con la librería oficial."""
    ts = ts if ts is not None else int(time.time())
    raw = body if isinstance(body, str) else body.decode()
    sig = Webhook(secret).sign(msg_id, datetime.fromtimestamp(ts, tz=timezone.utc), raw)
    return {"webhook-id": msg_id, "webhook-timestamp": str(ts), "webhook-signature": sig}


def qr_event(payment, amount=None, tx="01TX0000000000000000000001", num_ref=None, qr_id=None, ext=True):
    body = {
        "amount": float(amount if amount is not None else payment["amount"]),
        "apiKeyId": "01M3QMMR6X9CBVDY1SF3G8QWNW",
        "bankAccountId": "01JBAVWE4NS5TGXHWGMX3KH23Q",
        "codiQrId": qr_id or payment.get("codiQrId", "qr123"),
        "concept": "Pedido", "datePaid": 1_790_000_100,
        "metadata": {"clabe": "000000000000000000", "externalMetadata":
                     ({"paymentId": payment["paymentId"], "orderId": payment["orderId"]} if ext else {})},
        "numRef": num_ref or payment["numRef"], "transactionId": tx, "type": "codi.qr.payment_received",
    }
    return json.dumps(body, separators=(",", ":"))
