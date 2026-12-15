<?php
/**
 * Plugin Name: Celyum Footwear · Tienda demo
 * Description: Identidad de la tienda de demostración de WooCommerce para el hackatón.
 * Version: 1.0.0
 * Requires Plugins: woocommerce
 */
defined('ABSPATH') || exit;

register_activation_hook(__FILE__, function () {
    if (!function_exists('wc_get_product_id_by_sku')) {
        wp_die('Activa WooCommerce antes de preparar la tienda.');
    }
    $product = wc_get_product(wc_get_product_id_by_sku('celyum-codi-demo'));
    if (!$product || !$product->is_type('simple')) {
        wp_die('No se encontró el producto de demostración celyum-codi-demo.');
    }
    $image = (int) get_option('celyum_footwear_demo_image');
    if (!$image || !wp_attachment_is_image($image)) {
        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/media.php';
        require_once ABSPATH . 'wp-admin/includes/image.php';
        $tmp = wp_tempnam('reverse-mocha.webp');
        if (!$tmp || !copy(__DIR__ . '/assets/reverse-mocha.webp', $tmp)) {
            wp_die('No se pudo preparar la imagen del producto.');
        }
        $image = media_handle_sideload(array('name' => 'reverse-mocha.webp', 'tmp_name' => $tmp), $product->get_id());
        if (is_wp_error($image)) {
            wp_delete_file($tmp);
            wp_die(esc_html($image->get_error_message()));
        }
        update_post_meta($image, '_wp_attachment_image_alt', 'Perfil del Air Jordan 1 Low OG Reverse Mocha sobre una repisa de travertino');
        update_option('celyum_footwear_demo_image', $image);
    }
    $product->set_name('Travis Scott × Air Jordan 1 Low OG «Reverse Mocha»');
    $product->set_image_id($image);
    $product->set_short_description('Nobuk café, piel sail y Swoosh invertido. DM7866-162 · 2022.');
    $product->set_description('Producto de demostración de Celyum Footwear. El importe mostrado corresponde a la prueba de CoDi. Sin envío de calzado. Imagen ilustrativa del catálogo de Celyum.');
    $product->save();
    update_option('blogname', 'Celyum Footwear');
});

add_action('wp_enqueue_scripts', function () {
    wp_enqueue_style('celyum-footwear', plugins_url('assets/store.css', __FILE__), array(), '1.0.0');
}, 100);

add_action('wp', function () {
    if (get_template() !== 'storefront') return;
    remove_action('storefront_header', 'storefront_site_branding', 20);
    remove_action('storefront_header', 'storefront_product_search', 40);
    remove_action('storefront_header', 'storefront_secondary_navigation', 30);
    remove_action('storefront_header', 'storefront_primary_navigation', 50);
    remove_action('storefront_header', 'storefront_header_cart', 60);
    remove_action('storefront_footer', 'storefront_credit', 20);
    add_action('storefront_header', function () {
        echo '<div class="cf-nav"><a class="cf-mark" href="' . esc_url(home_url('/')) . '">CELYUM<span> Footwear</span></a><a href="' . esc_url(wc_get_cart_url()) . '">Bolsa</a></div>';
    }, 20);
    add_action('storefront_footer', function () {
        echo '<p class="cf-foot">CELYUM Footwear · Tienda de demostración</p>';
    }, 20);
});
add_action('woocommerce_before_single_product_summary', function () {
    if (get_the_ID() === wc_get_product_id_by_sku('celyum-codi-demo')) {
        echo '<p class="cf-edition">Jordan × Travis Scott &nbsp; / &nbsp; DM7866-162</p>';
    }
}, 5);
add_action('woocommerce_before_add_to_cart_button', function () {
    global $product;
    if ($product && $product->get_sku() === 'celyum-codi-demo') echo '<p class="cf-note">Precio de prueba · Sin envío físico</p>';
});
add_filter('woocommerce_loop_add_to_cart_link', function ($html, $product) {
    if ($product->get_sku() !== 'celyum-codi-demo') return $html;
    return '<a class="button cf-view" href="' . esc_url($product->get_permalink()) . '">Ver el par</a>';
}, 10, 2);
