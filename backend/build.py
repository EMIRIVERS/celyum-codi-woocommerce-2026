"""Empaqueta el backend para Lambda en backend/dist (código + dependencias puras de Python).

Uso: python backend/build.py
"""
import hashlib
import shutil
import subprocess
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parent
DIST = ROOT / "dist"


def inputs() -> str:
    digest = hashlib.sha256()
    sources = sorted((ROOT / "src/codi").rglob("*"))
    for path in [ROOT / "requirements.txt", ROOT / "build.py", *sources]:
        if path.is_file() and "__pycache__" not in path.parts and path.suffix != ".pyc":
            digest.update(path.relative_to(ROOT).as_posix().encode() + b"\0")
            digest.update(hashlib.sha256(path.read_bytes()).digest())
    return digest.hexdigest()


def build(force: bool = False) -> Path:
    stamp = ROOT / ".lambda-inputs"
    key = inputs()
    if not force and DIST.is_dir() and stamp.is_file() and stamp.read_text() == key:
        return DIST
    stamp.unlink(missing_ok=True)
    if DIST.exists():
        shutil.rmtree(DIST)
    DIST.mkdir()
    subprocess.check_call([
        sys.executable, "-m", "pip", "install", "-q", "-r", str(ROOT / "requirements.txt"),
        "-t", str(DIST), "--upgrade", "--no-compile",
        "--platform", "manylinux2014_x86_64", "--python-version", "3.12", "--only-binary=:all:",
        "--implementation", "cp",
    ])
    shutil.copytree(ROOT / "src" / "codi", DIST / "codi", ignore=shutil.ignore_patterns("__pycache__"))
    # pip genera lanzadores locales con rutas y fechas variables. Lambda no los ejecuta.
    if (DIST / "bin").is_dir():
        shutil.rmtree(DIST / "bin")
    for junk in DIST.glob("*.dist-info"):
        shutil.rmtree(junk)
    stamp.write_text(key, encoding="ascii")
    return DIST


if __name__ == "__main__":
    print(build(force="--force" in sys.argv))
