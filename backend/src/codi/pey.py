"""Cliente mínimo del API de pey (https://api.pey.mx). Cada comercio usa SU API key."""
import requests

TIMEOUT = 10


class PeyError(Exception):
    def __init__(self, status: int, pey_type: str = "", message: str = ""):
        super().__init__(f"pey {status} {pey_type}: {message}")
        self.status, self.pey_type, self.message = status, pey_type, message


class PeyClient:
    def __init__(self, base_url: str, api_key: str):
        self.base = base_url.rstrip("/")
        self.headers = {"Authorization": f"Bearer {api_key}", "Content-Type": "application/json"}

    def _req(self, method: str, path: str, **kw):
        try:
            r = requests.request(method, self.base + path, headers=self.headers, timeout=TIMEOUT, **kw)
        except requests.RequestException as exc:
            raise PeyError(0, "NETWORK", str(exc)) from exc
        if r.status_code >= 400:
            try:
                err = r.json().get("error", {})
            except ValueError:
                err = {}
            raise PeyError(r.status_code, err.get("type", ""), err.get("message", r.text[:200]))
        return r.json()

    def create_qr(self, body: dict) -> dict:
        return self._req("POST", "/codi/qr", json=body)

    def create_push(self, body: dict) -> dict:
        return self._req("POST", "/codi/pn", json=body)

    def create_payment_link(self, body: dict) -> dict:
        return self._req("POST", "/payment-link/create", json=body)

    def get_qr_transactions(self, qr_id: str) -> list:
        """Hasta 20 transacciones más recientes del QR (primera página)."""
        return self._req("GET", f"/transaction/codi/qr/{qr_id}").get("items", [])

    def get_transaction(self, tx_id: str) -> dict:
        return self._req("GET", f"/transaction/{tx_id}")

    def get_payment_link(self, link_id: str) -> dict:
        return self._req("GET", f"/payment-link/{link_id}")
