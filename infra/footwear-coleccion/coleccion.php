<?php
/**
 * Plugin Name: Celyum Footwear · Colección interactiva
 * Requires Plugins: woocommerce
 */
defined('ABSPATH') || exit;

add_action('wp_enqueue_scripts', function () {
    if (is_checkout() && !is_order_received_page()) {
        wp_enqueue_style('celyum-footwear-checkout', plugins_url('checkout.css', __FILE__), [], filemtime(__DIR__ . '/checkout.css'));
    }
}, 110);

add_action('template_redirect', function () {
    if (home_url() !== 'https://codi-demo.celyum.com') return;
    if (!is_front_page() && !is_shop()) return;
    if (isset($_POST['footwear_checkout'])) {
        check_admin_referer('footwear_checkout');
        $items = json_decode(wp_unslash($_POST['lineas'] ?? ''), true);
        if (!is_array($items) || !$items || count($items) > 100) wp_die('Bolsa inválida.');
        $lines = [];
        foreach ($items as $item) {
            $sku = sanitize_text_field($item['sku'] ?? '');
            $size = sanitize_text_field($item['talla'] ?? '');
            $qty = filter_var($item['cantidad'] ?? null, FILTER_VALIDATE_INT);
            if ($qty === false || $qty < 1 || $qty > 999) wp_die('Cantidad inválida.');
            $parent = $sku === 'DM7866-162' ? 'celyum-codi-demo' : $sku;
            $v = wc_get_product(wc_get_product_id_by_sku($parent . '-mx-' . $size));
            if (!$v || !$v->is_type('variation') || !$v->is_purchasable() || !$v->is_in_stock() || (float)$v->get_price() !== 0.01) wp_die('Ese par o talla ya no está disponible.');
            $lines[] = [$v, $qty];
        }
        if (get_woocommerce_currency() !== 'MXN' || count($lines) !== 1 || $lines[0][1] !== 1) {
            wp_die('La prueba real requiere un solo par por $0.01 MXN.');
        }
        // La bolsa de la colección es el listado completo, también al regresar del checkout.
        $cart = WC()->cart;
        $previous = $cart->get_cart();
        try {
            $cart->empty_cart(false);
            foreach ($lines as [$v, $qty]) {
                if (!$cart->add_to_cart($v->get_parent_id(), $qty, $v->get_id(), $v->get_variation_attributes())) throw new RuntimeException();
            }
            $cart->calculate_totals();
            if (wc_format_decimal($cart->get_total('edit'), 2) !== '0.01') throw new RuntimeException();
            WC()->session->set_customer_session_cookie(true);
        } catch (Throwable $e) {
            $cart->set_cart_contents($previous);
            $cart->calculate_totals();
            wp_die('No se pudo preparar la bolsa. Vuelve a la colección e inténtalo de nuevo.');
        }
        wp_safe_redirect(wc_get_checkout_url(), 303);
        exit;
    }
    nocache_headers();
    $assets = plugin_dir_url(__FILE__);
    ?>
<!doctype html><html lang="es-MX"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,follow"><title>Celyum Footwear · Colección</title>
<link rel="stylesheet" href="<?php echo esc_url($assets . 'base.css'); ?>">
<link rel="stylesheet" href="<?php echo esc_url($assets . 'inicio.css?v=' . filemtime(__DIR__ . '/inicio.css')); ?>">
<link rel="stylesheet" href="<?php echo esc_url($assets . 'pared-negra.css?v=' . filemtime(__DIR__ . '/pared-negra.css')); ?>"></head><body>
<div id="coleccion-root"></div><noscript>Activa JavaScript para recorrer la colección interactiva.</noscript>
<form id="checkout-footwear" method="post" action="<?php echo esc_url(home_url('/')); ?>" hidden><?php wp_nonce_field('footwear_checkout'); ?><input name="footwear_checkout" value="1"><input name="lineas"></form>
<script defer src="<?php echo esc_url($assets . 'inicio.js?v=' . filemtime(__DIR__ . '/inicio.js')); ?>"></script><?php cf_recorrido_script(); ?></body></html>
<?php
    exit;
}, 5);

add_filter('wc_get_template', function ($template, $name, $args) {
    if ($name !== 'checkout/thankyou.php' || !defined('PEY_CODI_GATEWAY_ID')) return $template;
    $order = $args['order'] ?? null;
    if (!$order instanceof WC_Order || $order->get_payment_method() !== PEY_CODI_GATEWAY_ID) return $template;
    return __DIR__ . '/codi-receipt.php';
}, 20, 3);

add_filter('woocommerce_endpoint_order-received_title', function () {
    return 'Tu pedido';
});


function cf_recorrido_script() {
    printf('<script defer src="%s"></script>', esc_url(plugins_url('guia.js', __FILE__) . '?v=' . filemtime(__DIR__ . '/guia.js')));
}
add_action('wp_footer', function () {
    if (is_checkout()) cf_recorrido_script();
});

// El checkout de la colección cobra un único par, incluso si se edita la bolsa después.
add_action('woocommerce_check_cart_items', function () {
    if (home_url() !== 'https://codi-demo.celyum.com' || !WC()->cart || WC()->cart->is_empty()) return;
    $cart = WC()->cart;
    if ($cart->get_cart_contents_count() != 1 || get_woocommerce_currency() !== 'MXN' || wc_format_decimal($cart->get_total('edit'), 2) !== '0.01') {
        wc_add_notice('Elige un solo par para el cobro CoDi de $0.01 MXN.', 'error');
    }
});
add_filter('woocommerce_available_payment_gateways', function ($gateways) {
    if (home_url() !== 'https://codi-demo.celyum.com' || is_admin()) return $gateways;
    return defined('PEY_CODI_GATEWAY_ID') ? array_intersect_key($gateways, [PEY_CODI_GATEWAY_ID => true]) : [];
});
