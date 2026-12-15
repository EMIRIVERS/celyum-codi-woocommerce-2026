import pytest

from codi import crypto, merchants
from conftest import SITE, WEBHOOK_SECRET


def test_register_returns_credentials_and_webhook_url(ctx):
    m = merchants.register(ctx, site_url=SITE, pey_api_key="pey_api_key_ejemplo", name="Tienda")
    assert m["merchantId"] and m["merchantToken"] and m["notifySecret"]
    assert m["webhookUrl"] == f"https://api.example.com/webhooks/pey/{m['merchantId']}"


def test_api_key_never_stored_in_clear(ctx):
    m = merchants.register(ctx, site_url=SITE, pey_api_key="pey_api_key_ejemplo")
    raw = ctx.repo.merchants.get_item(Key={"merchantId": m["merchantId"]})["Item"]
    blob = str(raw)
    assert "pey_api_key_ejemplo" not in blob
    assert m["merchantToken"] not in blob and m["notifySecret"] not in blob
    secrets = merchants.get_secrets(ctx, raw)
    assert secrets["api_key"] == "pey_api_key_ejemplo"
    assert secrets["notify_secret"] == m["notifySecret"]


def test_authenticate_accepts_only_the_right_token(ctx):
    m = merchants.register(ctx, site_url=SITE, pey_api_key="k")
    assert merchants.authenticate(ctx, m["merchantId"], m["merchantToken"])["merchantId"] == m["merchantId"]
    assert merchants.authenticate(ctx, m["merchantId"], "otro") is None
    assert merchants.authenticate(ctx, "inexistente", m["merchantToken"]) is None
    assert merchants.authenticate(ctx, m["merchantId"], "") is None


def test_register_requires_https_site(ctx):
    with pytest.raises(ValueError):
        merchants.register(ctx, site_url="http://tienda.example.com", pey_api_key="k")


def test_register_requires_code_when_configured(ctx):
    ctx.settings.registration_code = "codigo-ejemplo"
    with pytest.raises(PermissionError):
        merchants.register(ctx, site_url=SITE, pey_api_key="k", registration_code="mal")
    assert merchants.register(ctx, site_url=SITE, pey_api_key="k", registration_code="codigo-ejemplo")


def test_set_webhook_secret_is_encrypted_and_validated(ctx):
    m = merchants.register(ctx, site_url=SITE, pey_api_key="k")
    with pytest.raises(ValueError):
        merchants.set_webhook_secret(ctx, m["merchantId"], "no-es-whsec")
    merchants.set_webhook_secret(ctx, m["merchantId"], WEBHOOK_SECRET)
    raw = ctx.repo.merchants.get_item(Key={"merchantId": m["merchantId"]})["Item"]
    assert WEBHOOK_SECRET not in str(raw)
    assert merchants.get_secrets(ctx, raw)["webhook_secret"] == WEBHOOK_SECRET


def test_crypto_context_binding(ctx):
    blob = crypto.encrypt(ctx.kms, ctx.settings.kms_key_id, "hola", {"merchantId": "a", "field": "x"})
    assert crypto.decrypt(ctx.kms, blob, {"merchantId": "a", "field": "x"}) == "hola"
    with pytest.raises(Exception):
        crypto.decrypt(ctx.kms, blob, {"merchantId": "b", "field": "x"})
