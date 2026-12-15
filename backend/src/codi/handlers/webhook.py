"""POST /webhooks/pey/{merchantId}: recibe los eventos firmados de pey."""
from .. import webhooks
from ..http import endpoint, headers_of, path_param, raw_body, respond


@endpoint
def handler(ctx, event):
    status, body = webhooks.process(ctx, path_param(event, "merchantId"), headers_of(event), raw_body(event))
    return respond(status, body)
