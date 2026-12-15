"""Empaqueta el plugin en dist/pey-codi-woocommerce.zip, listo para subir a WordPress."""
import zipfile
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
SRC = ROOT / "plugin" / "pey-codi-woocommerce"
OUT = ROOT / "dist" / "pey-codi-woocommerce.zip"
OUT.parent.mkdir(exist_ok=True)
# Nada de herramientas de prueba en el paquete (la sonda e2e da acceso sin sesión).
EXCLUDE = {"_probe.php", "probe.php"}
with zipfile.ZipFile(OUT, "w", zipfile.ZIP_DEFLATED) as z:
    for f in sorted(SRC.rglob("*")):
        if f.is_file() and f.name not in EXCLUDE and not f.name.startswith("_"):
            z.write(f, f"pey-codi-woocommerce/{f.relative_to(SRC).as_posix()}")
print(OUT, OUT.stat().st_size, "bytes")
