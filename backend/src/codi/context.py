"""Contexto de ejecución: configuración, clientes AWS, reloj y repositorio (inyectables en pruebas)."""
import time
from dataclasses import dataclass, field
from typing import Any, Callable, Optional

from .config import Settings
from .pey import PeyClient
from .repo import Repo


@dataclass
class Context:
    settings: Settings
    repo: Repo
    kms: Any
    now: Callable[[], int]
    sleep: Callable[[float], None]
    sleeps: list = field(default_factory=list)
    sm: Any = None
    _reg_code: Optional[str] = None

    @classmethod
    def build(cls, settings: Settings, ddb=None, kms=None, now=None, sleep=None) -> "Context":
        import boto3
        ddb = ddb or boto3.resource("dynamodb")
        kms = kms or boto3.client("kms")
        return cls(settings, Repo(ddb, settings), kms, now or (lambda: int(time.time())), sleep or time.sleep)

    def registration_code(self) -> str:
        """Código de alta vigente. Si hay secreto configurado y no se puede leer, falla (nunca queda abierto)."""
        if self.settings.registration_code:
            return self.settings.registration_code
        if not self.settings.registration_code_secret:
            return ""
        if self._reg_code is None:
            if self.sm is None:
                import boto3
                self.sm = boto3.client("secretsmanager")
            value = self.sm.get_secret_value(SecretId=self.settings.registration_code_secret).get("SecretString", "")
            if not value:
                raise RuntimeError("El secreto del código de alta está vacío")
            self._reg_code = value
        return self._reg_code

    def pey(self, api_key: str) -> PeyClient:
        return PeyClient(self.settings.pey_base_url, api_key)


_ctx: Optional[Context] = None


def get_context() -> Context:
    global _ctx
    if _ctx is None:
        _ctx = Context.build(Settings.from_env())
    return _ctx


def set_context(ctx: Optional[Context]) -> None:
    global _ctx
    _ctx = ctx
