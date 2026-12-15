"""Tienda demo pÃºblica (WordPress + WooCommerce) en Lightsail. Pila aparte y opcional."""
from aws_cdk import CfnOutput, Stack, aws_lightsail as ls
from constructs import Construct

USER_DATA = """#!/bin/bash
# Primer arranque de la imagen WordPress de Bitnami: instala WooCommerce y deja la tienda en MXN.
set -e
sleep 60
WP_ROOT=$(find /opt/bitnami/wordpress /var/www -maxdepth 3 -name wp-load.php -printf '%h\\n' 2>/dev/null | head -n 1)
test -n "$WP_ROOT"
if ! command -v wp >/dev/null 2>&1; then
  curl --fail --silent --show-error --location https://raw.githubusercontent.com/wp-cli/builds/gh-pages/phar/wp-cli.phar -o /usr/local/bin/wp
  chmod 755 /usr/local/bin/wp
fi
WP="wp --path=$WP_ROOT --allow-root"
$WP plugin install woocommerce --activate
$WP option update woocommerce_currency MXN
$WP option update woocommerce_default_country MX:CMX
$WP language core install es_MX --activate || true
$WP theme install storefront --activate || true
$WP option update permalink_structure '/%postname%/'
$WP rewrite flush
"""


class DemoStoreStack(Stack):
    def __init__(self, scope: Construct, cid: str, *, domain: str = "", **kw):
        super().__init__(scope, cid, **kw)
        instance = ls.CfnInstance(
            self, "Store", instance_name="pey-codi-demo-store", blueprint_id="wordpress_ls_1_0",
            bundle_id="small_3_0", user_data=USER_DATA,
            networking=ls.CfnInstance.NetworkingProperty(ports=[
                ls.CfnInstance.PortProperty(from_port=80, to_port=80, protocol="tcp"),
                ls.CfnInstance.PortProperty(from_port=443, to_port=443, protocol="tcp"),
                ls.CfnInstance.PortProperty(from_port=22, to_port=22, protocol="tcp"),
            ]))
        ip = ls.CfnStaticIp(self, "StoreIp", static_ip_name="pey-codi-demo-ip", attached_to=instance.instance_name)
        ip.add_dependency(instance)
        CfnOutput(self, "StoreIpAddress", value=ip.attr_ip_address,
                  description="Apunta aquÃ­ un registro A del dominio de la demo y activa HTTPS con bncert")
        CfnOutput(self, "StoreDomain", value=domain or "(sin dominio: define demo_domain)")
