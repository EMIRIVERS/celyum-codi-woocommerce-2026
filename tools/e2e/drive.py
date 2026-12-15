import hashlib, hmac, json, secrets, sys, time, urllib.request, http.cookiejar
B="http://127.0.0.1:9400"; FB="http://127.0.0.1:9500"
op=urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
def req(url, method="GET", body=None, headers=None, raw=None):
    data = raw if raw is not None else (json.dumps(body).encode() if body is not None else None)
    h = {"Content-Type":"application/json", **(headers or {})}
    try:
        r = op.open(urllib.request.Request(url, data=data, method=method, headers=h), timeout=120)
        return r.status, json.loads(r.read() or b"{}")
    except urllib.error.HTTPError as e:
        return e.code, json.loads(e.read() or b"{}")
P=B+"/pey-e2e/probe.php"  # sonda montada desde tools/e2e/sonda/
try: op.open(B+"/",timeout=120).read()
except Exception: pass
o=req(P+"?a=setup&pid=10")[1]; print("pedido", o)
oid,key=o["id"],o["key"]; R=f"{B}/wp-json/pey-codi/v1/orders/{oid}"
print("charge sin llave :", req(R+"/charge","POST",{"key":"mala","method":"qr"})[0])
s,c=req(R+"/charge","POST",{"key":key,"method":"qr"}); print("charge qr        :", s, {k:(v[:12] if k=="qrImage" else v) for k,v in c.items()})
print("push sin celular :", req(R+"/charge","POST",{"key":key,"method":"push","phone":"123"}))
time.sleep(4)
print("status pendiente :", req(f"{R}/status?key={key}")[1]["status"])
def notify(body_obj, secret="secreto-de-ejemplo", ts=None, nonce=None, sig=None):
    body=json.dumps(body_obj,separators=(",",":")).encode(); ts=str(ts or int(time.time())); nonce=nonce or secrets.token_hex(12)
    sig=sig or hmac.new(secret.encode(), f"{ts}.{nonce}.".encode()+body, hashlib.sha256).hexdigest()
    return req(B+"/wp-json/pey-codi/v1/notify","POST",headers={"X-Pey-Timestamp":ts,"X-Pey-Nonce":nonce,"X-Pey-Signature":sig},raw=body), nonce
ev={"event":"payment.paid","paymentId":"pay_demo1","orderId":str(oid),"status":"PAID","amount":"150.00","transactionId":"01TXDEMO","numRef":"4567"}
print("notify firma mala:", notify(ev, secret="otro")[0][0])
print("notify ts viejo  :", notify(ev, ts=int(time.time())-4000)[0][0])
print("notify monto mal :", notify({**ev,"amount":"1.00"})[0][0])
print("notify pago ajeno:", notify({**ev,"paymentId":"pay_otro"})[0][0])
print("pedido sigue     :", req(P+f"?a=order&id={oid}")[1]["status"])
(res,nonce)=notify(ev); print("notify correcta  :", res)
print("replay mismo nonce:", notify(ev, nonce=nonce)[0][0])
st=req(P+f"?a=order&id={oid}")[1]; print("pedido           :", st["status"], st["tx"]); print("notas:", *st["notes"], sep="\n  ")
# segundo pedido: cierre por sondeo de estado (sin aviso)
o2=req(P+"?a=setup&pid=10")[1]; R2=f"{B}/wp-json/pey-codi/v1/orders/{o2['id']}"
req(R2+"/charge","POST",{"key":o2["key"],"method":"qr"}); urllib.request.urlopen(FB+"/__pay")
print("status PAID      :", req(f"{R2}/status?key={o2['key']}")[1]["status"], "->", req(P+f"?a=order&id={o2['id']}")[1]["status"])
print("charge pedido pagado:", req(R2+"/charge","POST",{"key":o2["key"],"method":"qr"})[0])
