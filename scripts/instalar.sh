#!/usr/bin/env bash
# Solo para una instalación nueva y dedicada a esta demo.
set -euo pipefail
cd "$(dirname "$0")"
: "${WP_ROOT:?Define WP_ROOT con la raíz de WordPress}"
wpcli() { wp --path="$WP_ROOT" "$@"; }
test "$(wpcli option get home)" = 'https://__DOMINIO__'
wpcli plugin is-active woocommerce
test "$(wpcli option get woocommerce_currency)" = MXN
test "$(wpcli post list --post_type=product --post_status=any --format=count)" = 0 || {
  echo 'Se requiere una tienda de prueba vacía.' >&2
  exit 1
}
plugins="$(wpcli plugin path)"
for plugin in pey-codi-woocommerce footwear-store footwear-coleccion; do
  test ! -e "$plugins/$plugin"
done
cp -R pey-codi-woocommerce footwear-store footwear-coleccion "$plugins/"
wpcli plugin activate pey-codi-woocommerce
wpcli eval '$p = new WC_Product_Simple(); $p->set_name("Reverse Mocha"); $p->set_sku("celyum-codi-demo"); $p->set_status("draft"); $p->save();'
wpcli plugin activate footwear-store
wpcli eval-file "$PWD/importar-catalogo.php" "$PWD/catalogo"
wpcli plugin activate footwear-coleccion
wpcli rewrite flush
test "$(wpcli post list --post_type=product --post_status=publish --format=count)" = 12
