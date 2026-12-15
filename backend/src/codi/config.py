"""Configuración leída del entorno de la Lambda."""
import os
from dataclasses import dataclass


@dataclass
class Settings:
    merchants_table: str
    payments_table: str
    events_table: str
    kms_key_id: str
    pey_base_url: str = "https://api.pey.mx"
    public_base_url: str = ""          # URL pública del API Gateway, sin diagonal final
    registration_code: str = ""        # si no está vacío, el alta lo exige (solo local y pruebas)
    registration_code_secret: str = ""  # ARN del secreto en Secrets Manager con el código de alta
    create_limit_per_minute: int = 30   # cobros nuevos por comercio y minuto
    status_limit_per_minute: int = 30   # consultas de estado por cobro y minuto (el plugin sondea cada 4 s)
    default_expiration: int = 600      # segundos de vigencia de cada cobro (mínimo de pey: 360)
    notify_attempts: int = 3
    notify_backoff: float = 0.5        # segundos; se duplica en cada reintento
    notify_max_total_attempts: int = 20
    refresh_interval: int = 30         # segundos mínimos entre consultas de respaldo a pey
    processing_lease: int = 60         # segundos antes de poder retomar un webhook "en proceso"
    event_ttl: int = 7 * 24 * 3600

    @classmethod
    def from_env(cls) -> "Settings":
        e = os.environ
        return cls(
            merchants_table=e["MERCHANTS_TABLE"],
            payments_table=e["PAYMENTS_TABLE"],
            events_table=e["EVENTS_TABLE"],
            kms_key_id=e["KMS_KEY_ID"],
            pey_base_url=e.get("PEY_BASE_URL", "https://api.pey.mx").rstrip("/"),
            public_base_url=e.get("PUBLIC_BASE_URL", "").rstrip("/"),
            registration_code=e.get("REGISTRATION_CODE", ""),
            registration_code_secret=e.get("REGISTRATION_CODE_SECRET_ARN", ""),
            default_expiration=int(e.get("DEFAULT_EXPIRATION", "600")),
        )
