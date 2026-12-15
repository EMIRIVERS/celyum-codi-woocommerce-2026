<?php
// SOLO PRUEBA LOCAL. Vive en tools/e2e/sonda/ y se monta en Playground como /pey-e2e/ durante la prueba;
// nunca va dentro del plugin. Candado: solo loopback y solo con WP_DEBUG.
$pey_e2e_ip = isset( $_SERVER['REMOTE_ADDR'] ) ? $_SERVER['REMOTE_ADDR'] : '';
if ( ! in_array( $pey_e2e_ip, array( '127.0.0.1', '::1' ), true ) ) {
	http_response_code( 403 );
	exit;
}
require '/wordpress/wp-load.php';
if ( ! defined( 'WP_DEBUG' ) || ! WP_DEBUG ) {
	http_response_code( 403 );
	exit;
}
header('Content-Type: application/json');
$a = $_GET['a'] ?? '';
if ( 'setup' === $a ) {
	update_option( 'woocommerce_coming_soon', 'no' );
	$s = get_option( 'woocommerce_pey_codi_settings' );
	$s['backend_url'] = 'http://127.0.0.1:9500';
	update_option( 'woocommerce_pey_codi_settings', $s );
	$order = wc_create_order();
	$order->add_product( wc_get_product( (int) $_GET['pid'] ), 1 );
	$order->set_payment_method( 'pey_codi' );
	$order->set_billing_phone( '5512345678' );
	$order->calculate_totals();
	$order->update_status( 'on-hold' );
	echo wp_json_encode( array( 'id' => $order->get_id(), 'key' => $order->get_order_key(), 'total' => $order->get_total() ) );
} elseif ( 'order' === $a ) {
	$o = wc_get_order( (int) $_GET['id'] );
	echo wp_json_encode( array( 'status' => $o->get_status(), 'paid' => $o->is_paid(), 'tx' => $o->get_meta( '_pey_codi_transaction_id' ),
		'notes' => array_map( function ( $n ) { return $n->content; }, wc_get_order_notes( array( 'order_id' => $o->get_id() ) ) ),
		'thankyou' => $o->get_checkout_order_received_url() ) );
} elseif ( 'ping' === $a ) {
	$gw = new Pey_CoDi_Gateway();
	echo wp_json_encode( array( 'available' => $gw->is_available(), 'ping' => Pey_CoDi_Backend::from_settings()->ping() ) );
}
