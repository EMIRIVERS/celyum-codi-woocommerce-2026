"""Prueba el paquete generado en WordPress Playground sin pedidos ni claves."""

import json
import os
from pathlib import Path
import subprocess
import tempfile
import zipfile

r = Path(__file__).resolve().parents[1]
os.chdir(r)
cli = (
    r
    / "tools/node_modules/.bin"
    / ("wp-playground-cli.cmd" if os.name == "nt" else "wp-playground-cli")
)
with tempfile.TemporaryDirectory() as tmp:
    d = Path(tmp)
    with zipfile.ZipFile(r / "infra/cdk.out/footwear.zip") as z:
        z.extractall(d)
    b = json.loads(Path("tools/playground-blueprint.json").read_text())
    args = [
        str(cli),
        "run-blueprint",
        "--site-url=https://example.org",
        "--wp=7.2",
        "--blueprint=" + str(d / "test.json"),
    ]
    for folder in ("pey-codi-woocommerce", "footwear-store", "footwear-coleccion"):
        args += [
            "--mount-dir",
            str(d / folder),
            "/wordpress/wp-content/plugins/" + folder,
        ]
    args += ["--mount-dir", str(d), "/test"]

    def php(s):
        return {
            "step": "runPHP",
            "code": "<?php require '/wordpress/wp-load.php'; " + s,
        }

    b["steps"] = b["steps"][:2] + [
        php(
            """update_option('woocommerce_currency','MXN');$p=new WC_Product_Simple(); $p->set_name('Reverse Mocha');$p->set_sku('celyum-codi-demo');$p->set_status('draft');$p->save();"""
        ),
        {"step": "activatePlugin", "pluginPath": "footwear-store/footwear-store.php"},
        php(
            """define('WP_CLI',true);class WP_CLI {static function log($s){} static function error($s){throw new Exception($s);}} $args=['/test/catalogo'];require '/test/importar-catalogo.php';"""
        ),
        {"step": "activatePlugin", "pluginPath": "footwear-coleccion/coleccion.php"},
        php(
            """$items=wc_get_products(['limit'=>-1,'status'=>'publish']);$n=0;foreach($items as $p){if(!$p->is_type('variable')||!$p->get_image_id())throw new Exception('producto incompleto');foreach($p->get_children() as $id){$v=wc_get_product($id);if((float)$v->get_price()!==0.01||!$v->is_virtual())throw new Exception('precio');$n++;}}file_put_contents('/test/result.json',json_encode([count($items),$n,get_option('active_plugins')]));"""
        ),
    ]
    (d / "test.json").write_text(json.dumps(b))
    subprocess.run(args, check=True, timeout=300)
    products, variants, plugins = json.loads((d / "result.json").read_text())
    assert products == 12 and variants == 94
    assert {entry.split("/")[0] for entry in plugins} >= {
        "woocommerce",
        "pey-codi-woocommerce",
        "footwear-store",
        "footwear-coleccion",
    }
    print(products, "productos y", variants, "variaciones virtuales de un centavo")
