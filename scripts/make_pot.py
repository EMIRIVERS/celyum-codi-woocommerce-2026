"""Genera languages/pey-codi-woocommerce.pot extrayendo las cadenas traducibles del PHP."""
import re
from pathlib import Path

PLUGIN = Path(__file__).resolve().parent.parent / "plugin" / "pey-codi-woocommerce"
DOMAIN = "pey-codi-woocommerce"
FUNCS = r"(?:__|_e|esc_html__|esc_attr__|esc_html_e|esc_attr_e)"
STRING = r"'((?:[^'\\]|\\.)*)'"
PAT = re.compile(FUNCS + r"\(\s*" + STRING + r"\s*,\s*'" + DOMAIN + "'", re.S)
NL = "\\n"


def main():
    found = {}
    for f in sorted(PLUGIN.rglob("*.php")):
        text = f.read_text(encoding="utf-8")
        for m in PAT.finditer(text):
            line = text.count("\n", 0, m.start()) + 1
            found.setdefault(m.group(1).replace("\\'", "'"), []).append(f"{f.relative_to(PLUGIN).as_posix()}:{line}")
    out = [
        "# Paga con CoDi (pey) para WooCommerce. Texto fuente en español (México).",
        'msgid ""', 'msgstr ""',
        f'"Project-Id-Version: Paga con CoDi (pey) 1.0.0{NL}"',
        f'"Language: es_MX{NL}"', f'"MIME-Version: 1.0{NL}"',
        f'"Content-Type: text/plain; charset=UTF-8{NL}"', f'"Content-Transfer-Encoding: 8bit{NL}"',
        f'"X-Domain: {DOMAIN}{NL}"', "",
    ]
    for msg, refs in found.items():
        out.append("#: " + " ".join(refs))
        out.append('msgid "' + msg.replace("\\", "\\\\").replace('"', '\\"') + '"')
        out.append('msgstr ""')
        out.append("")
    dest = PLUGIN / "languages" / f"{DOMAIN}.pot"
    dest.write_text("\n".join(out), encoding="utf-8")
    print(f"{len(found)} cadenas -> {dest}")


main()
