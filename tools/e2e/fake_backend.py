"""Backend falso SOLO para la prueba local del plugin (no llama a pey)."""
import base64, io, json, sys, time
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
import qrcode

STATE = {"mode": "PENDING", "delay": 0, "fail": False, "pays": {}, "expires": 600}

def qr_png():
    img = qrcode.make("00020101021226580014mx.com.pey0100pey-demo-cobro-codi-0.01", box_size=10, border=0)
    buf = io.BytesIO(); img.save(buf, format="PNG"); return base64.b64encode(buf.getvalue()).decode()

class H(BaseHTTPRequestHandler):
    def _send(self, code, body):
        raw = json.dumps(body).encode()
        self.send_response(code); self.send_header("content-type", "application/json")
        self.send_header("content-length", str(len(raw))); self.end_headers(); self.wfile.write(raw)
    def _body(self):
        n = int(self.headers.get("content-length") or 0)
        return json.loads(self.rfile.read(n) or b"{}")
    def do_GET(self):
        p = self.path
        if p.startswith("/__set"):  # /__set?mode=PAID&delay=0&fail=0&expires=600
            q = dict(x.split("=") for x in p.split("?", 1)[1].split("&")) if "?" in p else {}
            STATE["mode"] = q.get("mode", STATE["mode"]); STATE["delay"] = float(q.get("delay", STATE["delay"]))
            STATE["fail"] = q.get("fail", "0") == "1"
            if "expires" in q: STATE["expires"] = int(q["expires"])
            return self._send(200, STATE)
        if "/payments/" in p:
            pid = p.rsplit("/", 1)[1]; pay = STATE["pays"].get(pid)
            if not pay: return self._send(404, {"error": "no"})
            d = dict(pay); d["status"] = STATE["mode"]
            if STATE["mode"] == "PAID": d.update(transactionId="01TXDEMO", paidNumRef="4567", paidAt=int(time.time()))
            return self._send(200, d)
        return self._send(200, {"ok": True, "merchantId": "mer_demo", "webhookConfigured": True,
                                "webhookUrl": "https://api.example.com/webhooks/pey/mer_demo"})
    def do_POST(self):
        b = self._body()
        if STATE["delay"]: time.sleep(STATE["delay"])
        if STATE["fail"]: return self._send(503, {"error": "pey no disponible"})
        n = len(STATE["pays"]) + 1; pid = f"pay_demo{n}"
        pay = {"paymentId": pid, "orderId": b.get("orderId"), "method": b.get("method"), "amount": b.get("amount"),
               "numRef": "4567", "expiresAt": int(time.time()) + int(b.get("expiration") or STATE["expires"])}
        if b.get("method") == "qr": pay["qrImage"] = qr_png()
        if b.get("method") == "link": pay["paymentUrl"] = "https://pay.pey.mx/demo"
        STATE["pays"][pid] = pay; STATE["mode"] = "PENDING"
        return self._send(201, {**pay, "status": "PENDING"})
    def log_message(self, *a): pass

ThreadingHTTPServer(("127.0.0.1", int(sys.argv[1])), H).serve_forever()
