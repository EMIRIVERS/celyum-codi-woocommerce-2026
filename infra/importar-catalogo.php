<?php
// Importar con WP-CLI en la tienda de demostración, pasando el directorio del catálogo.
if (!defined('WP_CLI') || !WP_CLI || home_url() !== 'https://codi-demo.celyum.com') {
    exit(1);
}
$dir = $args[0];
$rows = json_decode(file_get_contents($dir . '/catalog.json'), true, 512, JSON_THROW_ON_ERROR);
require_once ABSPATH . 'wp-admin/includes/file.php';
require_once ABSPATH . 'wp-admin/includes/media.php';
require_once ABSPATH . 'wp-admin/includes/image.php';
foreach ($rows as $position => $row) {
    $sku = $row['SKU'] === 'DM7866-162' ? 'celyum-codi-demo' : $row['SKU'];
    $id = wc_get_product_id_by_sku($sku);
    $p = new WC_Product_Variable($id ?: 0);
    $p->set_name($row['Name']);
    $p->set_sku($sku);
    $p->set_short_description($row['Short description']);
    $p->set_description(wp_kses_post($row['Description']) . '<p>Precio de prueba CoDi. Sin envío físico.</p>');
    $p->set_status('publish');
    $p->set_catalog_visibility('visible');
    $p->set_manage_stock(false);
    $p->set_stock_status('instock');
    $p->set_menu_order($position);
    $p->set_tax_status('none');
    $sizes = array_map('trim', explode(',', $row['Attribute 1 value(s)']));
    $attr = new WC_Product_Attribute();
    $attr->set_name('Talla MX (cm)');
    $attr->set_options($sizes);
    $attr->set_visible(true);
    $attr->set_variation(true);
    $p->set_attributes([$attr]);
    $p->set_default_attributes([sanitize_title($attr->get_name()) => $sizes[0]]);
    $p->save();
    if (!$p->get_image_id()) {
        $file = $row['SKU'] . '.webp';
        $tmp = wp_tempnam($file);
        if (!copy($dir . '/' . $file, $tmp)) WP_CLI::error('Imagen ausente: ' . $file);
        $image = media_handle_sideload(['name' => $file, 'tmp_name' => $tmp], $p->get_id());
        if (is_wp_error($image)) WP_CLI::error($image->get_error_message());
        update_post_meta($image, '_wp_attachment_image_alt', $row['Name']);
        $p->set_image_id($image);
        $p->save();
    }
    foreach ($sizes as $size) {
        $vsku = $sku . '-mx-' . $size;
        $v = new WC_Product_Variation(wc_get_product_id_by_sku($vsku) ?: 0);
        $v->set_parent_id($p->get_id());
        $v->set_sku($vsku);
        $v->set_attributes([sanitize_title($attr->get_name()) => $size]);
        $v->set_regular_price('0.01');
        $v->set_price('0.01');
        $v->set_virtual(true);
        $v->set_tax_status('none');
        $v->set_manage_stock(false);
        $v->set_stock_status('instock');
        $v->set_status('publish');
        $v->save();
    }
    WC_Product_Variable::sync($p->get_id());
    wc_delete_product_transients($p->get_id());
    clean_post_cache($p->get_id());
    WP_CLI::log($sku . ' ' . count($sizes));
}
