=== Paga con CoDi (pey) para WooCommerce ===
Contributors: celyum
Tags: codi, pagos, mexico, woocommerce, pey
Requires at least: 6.2
Tested up to: 6.8
Requires PHP: 7.4
Stable tag: 1.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Acepta pagos CoDi en WooCommerce con el API de pey: solicitud push al celular, código QR y enlace de pago.

== Description ==

Agrega el método de pago "Paga con CoDi" al checkout clásico y al checkout de Bloques de WooCommerce. Al terminar la compra, el cliente recibe la solicitud en su celular (push CoDi), escanea un QR o paga con el enlace de pey. La tienda se entera del pago por un aviso firmado y el pedido pasa a "Procesando".

* Compatible con HPOS (tablas de pedidos personalizadas) y con Bloques.
* Cuenta regresiva de vencimiento, reemisión de la solicitud y actualización automática.
* Avisos firmados con HMAC-SHA256, ventana de 5 minutos y protección contra repetición.
* Solo MXN.
* Panel de pago oscuro y autocontenido: se ve igual en temas claros u oscuros. Tipografía Inter Tight (SIL Open Font License 1.1) servida desde el propio plugin, sin CDN ni Google Fonts; la licencia está en assets/fonts/OFL.txt.

Requiere el backend de CoDi para WooCommerce desplegado en tu cuenta de AWS (ver el README del proyecto). Tu API key de pey nunca se guarda en WordPress.

== Installation ==

1. Sube el zip en Plugins > Añadir nuevo y actívalo.
2. WooCommerce > Ajustes > Pagos > Paga con CoDi (pey): captura URL del backend, ID de comercio, token y secreto de avisos.
3. Activa el método y guarda. El plugin prueba la conexión al guardar.

== Changelog ==

= 1.1.0 =
* Nuevo lenguaje visual del panel de pago del comprador: tarjeta oscura de vidrio, opciones en filas, controles en píldora y monto como protagonista.

= 1.0.0 =
* Primera versión.
