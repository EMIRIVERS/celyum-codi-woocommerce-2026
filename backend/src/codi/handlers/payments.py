"""POST /merchants/{merchantId}/payments y GET /merchants/{merchantId}/payments/{paymentId}."""
from .. import merchants, payments
from ..http import bearer, endpoint, json_body, path_param, respond


@endpoint
def handler(ctx, event):
    merchant = merchants.authenticate(ctx, path_param(event, "merchantId"), bearer(event))
    if not merchant:
        return respond(401, {"error": "credenciales inválidas"})
    if event["requestContext"]["http"]["method"] == "POST":
        if "webhookSecretEnc" not in merchant:
            raise ValueError("Falta configurar el secreto del webhook (PUT /merchants/{id}/webhook-secret)")
        return respond(201, payments.create(ctx, merchant, json_body(event)))
    status = payments.get_status(ctx, merchant, path_param(event, "paymentId"))
    return respond(200, status) if status else respond(404, {"error": "cobro no encontrado"})
