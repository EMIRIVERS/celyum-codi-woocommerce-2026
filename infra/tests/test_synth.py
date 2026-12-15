"""Pruebas de la plantilla sintetizada (no requieren credenciales de AWS)."""
import json
import sys
from pathlib import Path

import aws_cdk as cdk
from aws_cdk.assertions import Match, Template

ROOT = Path(__file__).resolve().parents[1]
sys.path[:0] = [str(ROOT), str(ROOT.parent / "backend")]

from build import build  # noqa: E402
from stacks.codi_stack import CodiBackendStack  # noqa: E402
from stacks.demo_store_stack import DemoStoreStack  # noqa: E402


def backend_template():
    app = cdk.App()
    return Template.from_stack(CodiBackendStack(app, "T", code_dir=str(build())))


def test_lambdas_are_python_312():
    t = backend_template()
    t.has_resource_properties("AWS::Lambda::Function", {"Runtime": "python3.12", "Handler": "codi.handlers.webhook.handler"})
    assert len(t.find_resources("AWS::Lambda::Function")) == 4


def test_dynamodb_tables_and_ttl():
    t = backend_template()
    assert len(t.find_resources("AWS::DynamoDB::Table")) == 3
    t.has_resource_properties("AWS::DynamoDB::Table", {"TimeToLiveSpecification": {"AttributeName": "ttl", "Enabled": True}})


def test_kms_rotation_on():
    backend_template().has_resource_properties("AWS::KMS::Key", {"EnableKeyRotation": True})


def test_webhook_route_exists():
    backend_template().has_resource_properties("AWS::ApiGatewayV2::Route", {"RouteKey": "POST /webhooks/pey/{merchantId}"})


def test_reconcile_schedule_and_alarms():
    t = backend_template()
    t.has_resource_properties("AWS::Events::Rule", {"ScheduleExpression": "rate(5 minutes)"})
    assert len(t.find_resources("AWS::CloudWatch::Alarm")) >= 5


def test_demo_store_stack():
    app = cdk.App()
    t = Template.from_stack(DemoStoreStack(app, "D"))
    t.has_resource_properties("AWS::Lightsail::Instance", {"BlueprintId": "wordpress_ls_1_0"})


# --- seguridad: secretos, mínimo privilegio y límites de tasa

def _statements(t, role_prefix):
    """Sentencias IAM de la política en línea del rol cuyo id lógico empieza con role_prefix."""
    out = []
    for pol in t.find_resources("AWS::IAM::Policy").values():
        roles = [r.get("Ref", "") for r in pol["Properties"]["Roles"]]
        if any(r.startswith(role_prefix) for r in roles):
            out += pol["Properties"]["PolicyDocument"]["Statement"]
    return out


def _actions(stmts, table_id=None):
    acts = set()
    for s in stmts:
        a = s["Action"] if isinstance(s["Action"], list) else [s["Action"]]
        if table_id is None or table_id in json.dumps(s["Resource"]):
            acts.update(a)
    return acts


def _table_id(t, prefix):
    return next(k for k in t.find_resources("AWS::DynamoDB::Table") if k.startswith(prefix))


def test_registration_code_lives_in_secrets_manager_not_in_env():
    t = backend_template()
    assert len(t.find_resources("AWS::SecretsManager::Secret")) == 1
    for fn in t.find_resources("AWS::Lambda::Function").values():
        env = fn["Properties"]["Environment"]["Variables"]
        assert "REGISTRATION_CODE" not in env
    assert "REGISTRATION_CODE_SECRET_ARN" in json.dumps(t.to_json())


def test_only_the_merchants_function_reads_the_registration_secret():
    t = backend_template()
    for prefix, expected in (("MerchantsFn", True), ("PaymentsFn", False), ("WebhookFn", False), ("ReconcileFn", False)):
        has = "secretsmanager:GetSecretValue" in _actions(_statements(t, prefix))
        assert has is expected, prefix


def test_no_iam_statement_uses_wildcard_resource_or_action():
    t = backend_template()
    for pol in t.find_resources("AWS::IAM::Policy").values():
        for s in pol["Properties"]["PolicyDocument"]["Statement"]:
            acts = s["Action"] if isinstance(s["Action"], list) else [s["Action"]]
            assert s["Resource"] != "*" and not any(a.endswith(":*") or a == "*" for a in acts), s


def test_merchants_function_can_encrypt_but_not_decrypt():
    t = backend_template()
    acts = _actions(_statements(t, "MerchantsFn"))
    assert "kms:Encrypt" in acts and "kms:Decrypt" not in acts
    assert _actions(_statements(t, "MerchantsFn"), _table_id(t, "Payments")) == set()


def test_payment_functions_can_decrypt_but_not_encrypt_or_write_merchants():
    t = backend_template()
    merchants = _table_id(t, "Merchants")
    for prefix in ("PaymentsFn", "WebhookFn", "ReconcileFn"):
        st = _statements(t, prefix)
        assert "kms:Decrypt" in _actions(st) and "kms:Encrypt" not in _actions(st), prefix
        assert _actions(st, merchants) <= {"dynamodb:GetItem"}, prefix


def test_nobody_can_delete_or_scan_payments_and_only_webhook_deletes_events():
    t = backend_template()
    payments, events = _table_id(t, "Payments"), _table_id(t, "WebhookEvents")
    for prefix in ("MerchantsFn", "PaymentsFn", "WebhookFn", "ReconcileFn"):
        st = _statements(t, prefix)
        assert not {"dynamodb:DeleteItem", "dynamodb:Scan", "dynamodb:BatchWriteItem"} & _actions(st, payments), prefix
        assert ("dynamodb:DeleteItem" in _actions(st, events)) is (prefix == "WebhookFn"), prefix


def test_api_has_stage_and_per_route_throttling():
    t = backend_template()
    stage = next(iter(t.find_resources("AWS::ApiGatewayV2::Stage").values()))["Properties"]
    assert stage["DefaultRouteSettings"]["ThrottlingRateLimit"] <= 25
    rs = stage["RouteSettings"]
    for key, rate in (("POST /merchants", 2), ("POST /merchants/{merchantId}/payments", 10),
                      ("PUT /merchants/{merchantId}/webhook-secret", 2)):
        assert rs[key]["ThrottlingRateLimit"] <= rate, key
        assert rs[key]["ThrottlingBurstLimit"] <= rate * 3, key
    assert rs["GET /merchants/{merchantId}/payments/{paymentId}"]["ThrottlingRateLimit"] <= 25


def test_access_logs_enabled_on_the_stage():
    t = backend_template()
    stage = next(iter(t.find_resources("AWS::ApiGatewayV2::Stage").values()))["Properties"]
    assert "DestinationArn" in stage["AccessLogSettings"]


def test_stage_waits_for_routes_referenced_by_throttling():
    t = backend_template()
    stage = next(iter(t.find_resources("AWS::ApiGatewayV2::Stage").values()))
    route_ids = {r["Properties"]["RouteKey"]: key
                 for key, r in t.find_resources("AWS::ApiGatewayV2::Route").items()}
    for route_key in stage["Properties"]["RouteSettings"]:
        assert route_ids[route_key] in stage["DependsOn"]


def test_build_repetible_y_sin_lanzadores_locales():
    import hashlib

    def snapshot():
        root = build(force=True)
        assert not (root / "bin").exists()
        assert (root / "codi/webhooks.py").is_file()
        return {p.relative_to(root): hashlib.sha256(p.read_bytes()).digest()
                for p in root.rglob("*") if p.is_file()}

    assert snapshot() == snapshot()
