"""Utilidades para eventos de API Gateway HTTP API (payload 2.0)."""
import base64
from decimal import Decimal
import functools
import json
import logging

from . import context

log = logging.getLogger(__name__)


def _default(o):
    if isinstance(o, Decimal):  # DynamoDB devuelve los números como Decimal
        return int(o) if o == o.to_integral_value() else str(o)
    raise TypeError(type(o).__name__)


def respond(status: int, body: dict, headers: dict = None) -> dict:
    return {"statusCode": status, "headers": {"content-type": "application/json", **(headers or {})},
            "body": json.dumps(body, separators=(",", ":"), default=_default)}


def headers_of(event: dict) -> dict:
    return {k.lower(): v for k, v in (event.get("headers") or {}).items()}


def raw_body(event: dict) -> bytes:
    body = event.get("body") or ""
    return base64.b64decode(body) if event.get("isBase64Encoded") else body.encode()


def json_body(event: dict) -> dict:
    try:
        data = json.loads(raw_body(event) or b"{}")
    except ValueError:
        raise ValueError("El cuerpo debe ser JSON") from None
    if not isinstance(data, dict):
        raise ValueError("El cuerpo debe ser un objeto JSON")
    return data


def bearer(event: dict) -> str:
    value = headers_of(event).get("authorization", "")
    return value[7:].strip() if value.lower().startswith("bearer ") else ""


def path_param(event: dict, name: str) -> str:
    return (event.get("pathParameters") or {}).get(name, "")


def public_base(event: dict) -> str:
    ctx = context.get_context()
    return ctx.settings.public_base_url or "https://" + event["requestContext"].get("domainName", "")


def endpoint(fn):
    """Convierte excepciones conocidas en respuestas JSON con el código correcto."""
    from .payments import PeyUnavailable, RateLimited

    @functools.wraps(fn)
    def wrapper(event, _context=None):
        try:
            return fn(context.get_context(), event)
        except ValueError as exc:
            return respond(400, {"error": str(exc)})
        except PermissionError as exc:
            return respond(403, {"error": str(exc)})
        except RateLimited as exc:
            return respond(429, {"error": str(exc)}, {"retry-after": str(exc.retry_after)})
        except PeyUnavailable as exc:
            status = 503 if exc.status in (0, 429, 500, 503) else 422
            return respond(status, {"error": "pey rechazó el cobro", "peyType": exc.pey_type, "detail": str(exc)})
        except Exception:
            log.exception("error no controlado")
            return respond(500, {"error": "error interno"})

    return wrapper
