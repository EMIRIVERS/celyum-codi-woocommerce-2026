"""Acceso a DynamoDB. Las transiciones de estado son condicionales (idempotentes)."""
from boto3.dynamodb.conditions import Key
from botocore.exceptions import ClientError


def _cond_failed(exc: ClientError) -> bool:
    return exc.response["Error"]["Code"] == "ConditionalCheckFailedException"


class Repo:
    def __init__(self, ddb, settings):
        self.s = settings
        self.merchants = ddb.Table(settings.merchants_table)
        self.payments = ddb.Table(settings.payments_table)
        self.events = ddb.Table(settings.events_table)

    # --- comercios
    def get_merchant(self, merchant_id: str):
        return self.merchants.get_item(Key={"merchantId": merchant_id}).get("Item")

    def put_merchant(self, item: dict) -> None:
        self.merchants.put_item(Item=item, ConditionExpression="attribute_not_exists(merchantId)")

    def set_merchant_field(self, merchant_id: str, name: str, value) -> None:
        self.merchants.update_item(
            Key={"merchantId": merchant_id}, UpdateExpression="SET #f = :v",
            ConditionExpression="attribute_exists(merchantId)",
            ExpressionAttributeNames={"#f": name}, ExpressionAttributeValues={":v": value})

    # --- cobros
    def get_payment(self, payment_id: str):
        return self.payments.get_item(Key={"paymentId": payment_id}).get("Item")

    def put_payment(self, item: dict) -> None:
        self.payments.put_item(Item=item, ConditionExpression="attribute_not_exists(paymentId)")

    def find_by(self, index: str, attr: str, value: str, merchant_id: str):
        res = self.payments.query(IndexName=index, KeyConditionExpression=Key(attr).eq(value))
        for it in res["Items"]:
            if it["merchantId"] == merchant_id:
                return it
        return None

    def list_open(self, open_key: str):
        items, kw = [], {"IndexName": "open", "KeyConditionExpression": Key("openKey").eq(open_key)}
        while True:
            res = self.payments.query(**kw)
            items += res["Items"]
            if "LastEvaluatedKey" not in res:
                return items
            kw["ExclusiveStartKey"] = res["LastEvaluatedKey"]

    def mark_paid(self, payment_id: str, tx_id: str, num_ref, paid_at: int, late: bool) -> bool:
        """PENDING|EXPIRED -> PAID de forma atómica. False si ya estaba pagado."""
        try:
            self.payments.update_item(
                Key={"paymentId": payment_id},
                UpdateExpression=("SET #s = :paid, transactionId = :tx, paidNumRef = :nr, paidAt = :pa, "
                                  "paidLate = :late, openKey = :nk, notifyStatus = :np, notifyAttempts = :z"),
                ConditionExpression="#s IN (:pending, :expired)",
                ExpressionAttributeNames={"#s": "status"},
                ExpressionAttributeValues={":paid": "PAID", ":pending": "PENDING", ":expired": "EXPIRED",
                                           ":tx": tx_id, ":nr": num_ref or "", ":pa": paid_at, ":late": late,
                                           ":nk": "NOTIFY", ":np": "pending", ":z": 0})
            return True
        except ClientError as exc:
            if _cond_failed(exc):
                return False
            raise

    def mark_expired(self, payment_id: str) -> bool:
        try:
            self.payments.update_item(
                Key={"paymentId": payment_id}, UpdateExpression="SET #s = :e REMOVE openKey",
                ConditionExpression="#s = :p", ExpressionAttributeNames={"#s": "status"},
                ExpressionAttributeValues={":e": "EXPIRED", ":p": "PENDING"})
            return True
        except ClientError as exc:
            if _cond_failed(exc):
                return False
            raise

    def add_anomaly(self, payment_id: str, anomaly: dict) -> None:
        self.payments.update_item(
            Key={"paymentId": payment_id},
            UpdateExpression="SET anomalies = list_append(if_not_exists(anomalies, :empty), :a)",
            ExpressionAttributeValues={":empty": [], ":a": [anomaly]})

    def add_extra_payment(self, payment_id: str, extra: dict) -> None:
        self.payments.update_item(
            Key={"paymentId": payment_id},
            UpdateExpression="SET extraPayments = list_append(if_not_exists(extraPayments, :empty), :x)",
            ExpressionAttributeValues={":empty": [], ":x": [extra]})

    def set_notify(self, payment_id: str, status: str, attempts_added: int) -> None:
        expr = "SET notifyStatus = :s, notifyAttempts = if_not_exists(notifyAttempts, :z) + :n"
        if status == "sent":
            expr += " REMOVE openKey"
        self.payments.update_item(
            Key={"paymentId": payment_id}, UpdateExpression=expr,
            ExpressionAttributeValues={":s": status, ":n": attempts_added, ":z": 0})

    def touch_checked(self, payment_id: str, now: int) -> None:
        self.payments.update_item(Key={"paymentId": payment_id}, UpdateExpression="SET lastCheckedAt = :t",
                                  ExpressionAttributeValues={":t": now})

    # --- límite de tasa: contador por ventana fija de un minuto en la tabla de eventos (TTL)
    def hit(self, scope: str, now: int, window: int = 60) -> int:
        """Cuenta una petición en la ventana vigente y devuelve cuántas van (incluida esta)."""
        bucket = now // window
        res = self.events.update_item(
            Key={"eventKey": f"rl#{scope}#{bucket}"}, UpdateExpression="ADD hits :one SET #t = :ttl",
            ExpressionAttributeNames={"#t": "ttl"},
            ExpressionAttributeValues={":one": 1, ":ttl": (bucket + 2) * window}, ReturnValues="UPDATED_NEW")
        return int(res["Attributes"]["hits"])

    # --- deduplicación de webhooks (webhook-id) con TTL
    def claim_event(self, key: str, now: int) -> str:
        """'new' si esta entrega se procesa ahora; 'done' si ya se procesó; 'busy' si otra la tiene."""
        item = {"eventKey": key, "state": "processing", "startedAt": now, "ttl": now + self.s.event_ttl}
        try:
            self.events.put_item(Item=item, ConditionExpression="attribute_not_exists(eventKey)")
            return "new"
        except ClientError as exc:
            if not _cond_failed(exc):
                raise
        cur = self.events.get_item(Key={"eventKey": key}).get("Item") or {}
        if cur.get("state") == "done":
            return "done"
        try:  # retomar un "processing" abandonado (Lambda caída a media ejecución)
            self.events.update_item(
                Key={"eventKey": key}, UpdateExpression="SET startedAt = :n",
                ConditionExpression="#st = :p AND startedAt < :old", ExpressionAttributeNames={"#st": "state"},
                ExpressionAttributeValues={":n": now, ":p": "processing", ":old": now - self.s.processing_lease})
            return "new"
        except ClientError as exc:
            if _cond_failed(exc):
                return "busy"
            raise

    def finish_event(self, key: str, result: str) -> None:
        self.events.update_item(Key={"eventKey": key}, UpdateExpression="SET #st = :d, outcome = :r",
                                ExpressionAttributeNames={"#st": "state"},
                                ExpressionAttributeValues={":d": "done", ":r": result})

    def release_event(self, key: str) -> None:
        self.events.delete_item(Key={"eventKey": key})
