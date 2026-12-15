"""Construye el instalador de demostraciÃ³n junto con el backend de CDK."""

from pathlib import Path
import json
import re
import zipfile

ROOT = Path(__file__).resolve().parents[1]


def empaquetar(salida: Path, dominio: str):
    if not re.fullmatch(
        r"(?=.{1,253}$)(?:[A-Za-z0-9][A-Za-z0-9-]*\.)+[A-Za-z]{2,63}", dominio
    ):
        raise ValueError("demo_domain debe ser un dominio sin protocolo ni ruta")
    infra = ROOT / "infra"
    filas = json.loads((infra / "catalogo/catalog.json").read_text(encoding="utf8"))
    assert len({row["SKU"] for row in filas}) == len(filas) == 12
    for row in filas:
        if not (infra / "catalogo" / (row["SKU"] + ".webp")).is_file():
            raise FileNotFoundError(row["SKU"])
    with zipfile.ZipFile(salida, "w", zipfile.ZIP_DEFLATED) as paquete:
        for carpeta in ("footwear-store", "footwear-coleccion", "catalogo"):
            for f in sorted((infra / carpeta).rglob("*")):
                if (
                    f.is_file()
                    and not f.name.startswith(".")
                    and f.suffix
                    in {
                        ".php",
                        ".css",
                        ".js",
                        ".json",
                        ".woff2",
                        ".mp3",
                        ".webp",
                        ".svg",
                        ".png",
                        ".jpg",
                        ".txt",
                    }
                ):
                    data = f.read_bytes()
                    if f.suffix == ".php":
                        data = data.replace(
                            b"https://codi-demo.celyum.com",
                            b"https://" + dominio.encode(),
                        )
                    paquete.writestr(f.relative_to(infra).as_posix(), data)
        paquete.writestr(
            "importar-catalogo.php",
            (infra / "importar-catalogo.php")
            .read_bytes()
            .replace(b"https://codi-demo.celyum.com", b"https://" + dominio.encode()),
        )
        paquete.writestr(
            "instalar.sh",
            (ROOT / "scripts/instalar.sh")
            .read_text(encoding="utf8")
            .replace("__DOMINIO__", dominio),
        )
        for f in sorted((ROOT / "plugin/pey-codi-woocommerce").rglob("*")):
            if (
                f.is_file()
                and not f.name.startswith(("_", "."))
                and f.name != "probe.php"
            ):
                paquete.write(f, f.relative_to(ROOT / "plugin"))
