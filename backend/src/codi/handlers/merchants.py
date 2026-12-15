"""POST /merchants (alta) y PUT /merchants/{merchantId}/webhook-secret."""
from .. import merchants
from ..http import bearer, json_body, path_param, respond
from ..http import endpoint


@endpoint
def handler(ctx, event):
    method = event["requestContext"]["http"]["method"]
    mid = path_param(event, "merchantId")
    if not ctx.settings.public_base_url:  # instancia nueva: toma el dominio de esta misma petición
        ctx.settings.public_base_url = "https://" + event["requestContext"].get("domainName", "")
    if method == "POST" and not mid:
        data = json_body(event)
        out = merchants.register(ctx, site_url=str(data.get("siteUrl", "")), pey_api_key=str(data.get("peyApiKey", "")),
                                 name=str(data.get("name", "")), registration_code=data.get("registrationCode"))
        return respond(201, out)
    merchant = merchants.authenticate(ctx, mid, bearer(event))
    if not merchant:
        return respond(401, {"error": "credenciales inválidas"})
    if method == "PUT":
        merchants.set_webhook_secret(ctx, mid, str(json_body(event).get("webhookSecret", "")))
        return respond(200, {"ok": True})
    if method == "GET":  # prueba de conexión desde los ajustes del plugin
        return respond(200, {"ok": True, "merchantId": mid, "webhookConfigured": "webhookSecretEnc" in merchant,
                             "webhookUrl": merchants.webhook_url(ctx, mid)})
    return respond(405, {"error": "método no permitido"})
