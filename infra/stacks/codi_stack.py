"""Backend CoDi: HTTP API + Lambdas en Python + DynamoDB + KMS + alarmas."""
from aws_cdk import (
    CfnOutput, Duration, RemovalPolicy, Stack,
    aws_apigatewayv2 as apigw,
    aws_apigatewayv2_integrations as integrations,
    aws_cloudwatch as cw,
    aws_cloudwatch_actions as cw_actions,
    aws_dynamodb as ddb,
    aws_events as events,
    aws_events_targets as targets,
    aws_kms as kms,
    aws_lambda as _lambda,
    aws_logs as logs,
    aws_secretsmanager as secretsmanager,
    aws_sns as sns,
    aws_sns_subscriptions as subs,
)
from constructs import Construct


class CodiBackendStack(Stack):
    def __init__(self, scope: Construct, cid: str, *, code_dir: str, alarm_email: str = "", **kw):
        super().__init__(scope, cid, **kw)

        key = kms.Key(self, "SecretsKey", enable_key_rotation=True, removal_policy=RemovalPolicy.RETAIN,
                      description="Cifra las API keys de pey y secretos de webhook de cada comercio")

        merchants = ddb.Table(
            self, "Merchants", partition_key=ddb.Attribute(name="merchantId", type=ddb.AttributeType.STRING),
            billing_mode=ddb.BillingMode.PAY_PER_REQUEST, removal_policy=RemovalPolicy.RETAIN,
            point_in_time_recovery_specification=ddb.PointInTimeRecoverySpecification(point_in_time_recovery_enabled=True))
        payments = ddb.Table(
            self, "Payments", partition_key=ddb.Attribute(name="paymentId", type=ddb.AttributeType.STRING),
            billing_mode=ddb.BillingMode.PAY_PER_REQUEST, removal_policy=RemovalPolicy.RETAIN,
            point_in_time_recovery_specification=ddb.PointInTimeRecoverySpecification(point_in_time_recovery_enabled=True))
        S, N = ddb.AttributeType.STRING, ddb.AttributeType.NUMBER
        for name, attr in (("byQr", "codiQrId"), ("byTx", "transactionId"), ("byLink", "paymentLinkId")):
            payments.add_global_secondary_index(index_name=name, partition_key=ddb.Attribute(name=attr, type=S))
        payments.add_global_secondary_index(
            index_name="open", partition_key=ddb.Attribute(name="openKey", type=S),
            sort_key=ddb.Attribute(name="createdAt", type=N))
        events_table = ddb.Table(
            self, "WebhookEvents", partition_key=ddb.Attribute(name="eventKey", type=S),
            billing_mode=ddb.BillingMode.PAY_PER_REQUEST, time_to_live_attribute="ttl",
            removal_policy=RemovalPolicy.DESTROY)

        # Código de alta de comercios: se genera aquí y nunca viaja en la plantilla ni en variables de entorno.
        # Se consulta con: aws secretsmanager get-secret-value --secret-id <RegistrationCodeSecretArn>
        reg_secret = secretsmanager.Secret(
            self, "RegistrationCode", description="Código que el plugin envía al dar de alta un comercio",
            generate_secret_string=secretsmanager.SecretStringGenerator(exclude_punctuation=True, password_length=32))

        env = {
            "MERCHANTS_TABLE": merchants.table_name, "PAYMENTS_TABLE": payments.table_name,
            "EVENTS_TABLE": events_table.table_name, "KMS_KEY_ID": key.key_id,
            "PEY_BASE_URL": "https://api.pey.mx",
        }
        code = _lambda.Code.from_asset(code_dir)

        def fn(name: str, handler: str, timeout: int, *, merchants_grants, payments_grants, events_grants,
               kms_actions, extra_env: dict = None) -> _lambda.Function:
            """Cada función recibe solo las operaciones que su código ejecuta (mínimo privilegio)."""
            f = _lambda.Function(
                self, name, runtime=_lambda.Runtime.PYTHON_3_12, code=code, handler=handler,
                timeout=Duration.seconds(timeout), memory_size=256, environment={**env, **(extra_env or {})},
                log_group=logs.LogGroup(self, f"{name}Logs", retention=logs.RetentionDays.ONE_MONTH,
                                        removal_policy=RemovalPolicy.DESTROY))
            for table, actions in ((merchants, merchants_grants), (payments, payments_grants),
                                   (events_table, events_grants)):
                if actions:
                    table.grant(f, *[f"dynamodb:{a}" for a in actions])
            key.grant(f, *[f"kms:{a}" for a in kms_actions])
            return f

        RW = ("GetItem", "PutItem", "UpdateItem", "Query")
        f_merchants = fn("MerchantsFn", "codi.handlers.merchants.handler", 15,
                         merchants_grants=("GetItem", "PutItem", "UpdateItem"), payments_grants=(),
                         events_grants=(), kms_actions=("Encrypt",),
                         extra_env={"REGISTRATION_CODE_SECRET_ARN": reg_secret.secret_arn})
        reg_secret.grant_read(f_merchants)
        f_payments = fn("PaymentsFn", "codi.handlers.payments.handler", 20,
                        merchants_grants=("GetItem",), payments_grants=RW, events_grants=("UpdateItem",),
                        kms_actions=("Decrypt",))
        f_webhook = fn("WebhookFn", "codi.handlers.webhook.handler", 28,  # el API Gateway corta a los 30 s
                       merchants_grants=("GetItem",), payments_grants=RW,
                       events_grants=("GetItem", "PutItem", "UpdateItem", "DeleteItem"), kms_actions=("Decrypt",))
        f_reconcile = fn("ReconcileFn", "codi.handlers.reconcile.handler", 120,
                         merchants_grants=("GetItem",), payments_grants=RW, events_grants=(),
                         kms_actions=("Decrypt",))

        events.Rule(self, "ReconcileSchedule", schedule=events.Schedule.rate(Duration.minutes(5)),
                    targets=[targets.LambdaFunction(f_reconcile)])

        api = apigw.HttpApi(self, "Api", api_name="pey-codi-woocommerce",
                            description="Backend de CoDi para WooCommerce")
        stage = api.default_stage.node.default_child
        stage.default_route_settings = apigw.CfnStage.RouteSettingsProperty(
            throttling_burst_limit=50, throttling_rate_limit=25)
        # Límites propios en lo que cuesta dinero o abre acceso: alta, secreto de webhook y creación de cobros.
        def T(throttling_rate_limit, throttling_burst_limit):  # RouteSettings es un mapa libre: claves de CloudFormation
            return {"ThrottlingRateLimit": throttling_rate_limit, "ThrottlingBurstLimit": throttling_burst_limit}

        stage.route_settings = {
            "POST /merchants": T(throttling_rate_limit=2, throttling_burst_limit=5),
            "PUT /merchants/{merchantId}/webhook-secret": T(throttling_rate_limit=2, throttling_burst_limit=5),
            "POST /merchants/{merchantId}/payments": T(throttling_rate_limit=10, throttling_burst_limit=20),
            "GET /merchants/{merchantId}/payments/{paymentId}": T(throttling_rate_limit=25, throttling_burst_limit=50),
        }
        access_logs = logs.LogGroup(self, "ApiAccessLogs", retention=logs.RetentionDays.ONE_MONTH,
                                    removal_policy=RemovalPolicy.DESTROY)
        stage.access_log_settings = apigw.CfnStage.AccessLogSettingsProperty(
            destination_arn=access_logs.log_group_arn,
            format='{"ip":"$context.identity.sourceIp","requestId":"$context.requestId","time":"$context.requestTime",'
                   '"route":"$context.routeKey","status":"$context.status","latency":"$context.responseLatency"}')

        def route(path: str, methods: list, f: _lambda.Function, name: str):
            routes = api.add_routes(path=path, methods=methods,
                                    integration=integrations.HttpLambdaIntegration(name, f))
            # API Gateway valida RouteSettings al crear el stage: las rutas deben existir.
            for http_route in routes:
                stage.add_dependency(http_route.node.default_child)

        M = apigw.HttpMethod
        route("/merchants", [M.POST], f_merchants, "MerchantsCreate")
        route("/merchants/{merchantId}", [M.GET], f_merchants, "MerchantsGet")
        route("/merchants/{merchantId}/webhook-secret", [M.PUT], f_merchants, "MerchantsSecret")
        route("/merchants/{merchantId}/payments", [M.POST], f_payments, "PaymentsCreate")
        route("/merchants/{merchantId}/payments/{paymentId}", [M.GET], f_payments, "PaymentsGet")
        route("/webhooks/pey/{merchantId}", [M.POST], f_webhook, "PeyWebhook")

        topic = sns.Topic(self, "Alarms", display_name="CoDi WooCommerce - alarmas")
        if alarm_email:
            topic.add_subscription(subs.EmailSubscription(alarm_email))
        action = cw_actions.SnsAction(topic)
        for f in (f_merchants, f_payments, f_webhook, f_reconcile):
            a = cw.Alarm(self, f"{f.node.id}Errors", metric=f.metric_errors(period=Duration.minutes(5)),
                         threshold=1, evaluation_periods=1, treat_missing_data=cw.TreatMissingData.NOT_BREACHING,
                         alarm_description=f"Errores en {f.node.id}")
            a.add_alarm_action(action)
        a = cw.Alarm(self, "Api5xx", metric=cw.Metric(
            namespace="AWS/ApiGateway", metric_name="5xx", dimensions_map={"ApiId": api.api_id},
            statistic="Sum", period=Duration.minutes(5)), threshold=3, evaluation_periods=1,
            treat_missing_data=cw.TreatMissingData.NOT_BREACHING, alarm_description="Respuestas 5xx del API")
        a.add_alarm_action(action)

        CfnOutput(self, "RegistrationCodeSecretArn", value=reg_secret.secret_arn,
                  description="Secreto con el código de alta de comercios (el valor no se imprime aquí)")
        CfnOutput(self, "ApiUrl", value=api.api_endpoint,
                  description="URL base para el campo 'URL del backend' del plugin")
        CfnOutput(self, "WebhookUrlPattern", value=f"{api.api_endpoint}/webhooks/pey/<merchantId>",
                  description="El alta del comercio devuelve la URL exacta del webhook")
