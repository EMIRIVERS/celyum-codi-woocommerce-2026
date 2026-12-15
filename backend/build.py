"""Empaqueta el backend para Lambda en backend/dist (código + dependencias puras de Python).

Uso: python backend/build.py
"""
import shutil
import subprocess
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parent
DIST = ROOT / "dist"


def build(force: bool = False) -> Path:
    if DIST.exists() and not force:
        return DIST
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
    for junk in DIST.glob("*.dist-info"):
        shutil.rmtree(junk)
    return DIST


if __name__ == "__main__":
    print(build(force="--force" in sys.argv))
