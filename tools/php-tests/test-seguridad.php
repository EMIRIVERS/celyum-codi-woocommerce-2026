<?php
// Acceso al pedido, límites de tasa, firma del aviso y cierre del pago.

// --- llave del pedido y estados que no admiten cobro
reset_wp();
$o = new_order();
$ok = Pey_CoDi_REST::verify_order_access( new WP_REST_Request( 'POST', array( 'id' => 7, 'key' => $o->key ) ) );
check( true === $ok, 'pedido en espera con su llave puede cobrar' );
$bad = Pey_CoDi_REST::verify_order_access( new WP_REST_Request( 'POST', array( 'id' => 7, 'key' => 'wc_order_otra' ) ) );
check( is_wp_error( $bad ), 'llave ajena: acceso negado' );
$bad = Pey_CoDi_REST::verify_order_access( new WP_REST_Request( 'POST', array( 'id' => 7, 'key' => '' ) ) );
check( is_wp_error( $bad ), 'sin llave: acceso negado' );
foreach ( array( 'cancelled', 'refunded', 'trash', 'processing', 'completed' ) as $status ) {
	$o->status = $status;
	$r = Pey_CoDi_REST::verify_order_access( new WP_REST_Request( 'POST', array( 'id' => 7, 'key' => $o->key ) ) );
	check( is_wp_error( $r ), "pedido $status no admite un cobro nuevo" );
}
$o->status = 'on-hold'; $o->pm = 'bacs';
check( is_wp_error( Pey_CoDi_REST::verify_order_access( new WP_REST_Request( 'GET', array( 'id' => 7, 'key' => $o->key ) ) ) ), 'pedido de otra pasarela: acceso negado' );

// --- tope de cobros por pedido y por hora
reset_wp(); backend_settings(); $o = new_order();
backend_reply( 201, array( 'paymentId' => 'pay_1', 'method' => 'qr', 'status' => 'PENDING', 'expiresAt' => time() + 600 ) );
$codes = array();
for ( $i = 0; $i < 22; $i++ ) {
	unset( $GLOBALS['wp']['transients']['pey_codi_lock_7'] ); // el candado de 3 s ya venció
	$res = Pey_CoDi_REST::handle_charge( new WP_REST_Request( 'POST', array( 'id' => 7, 'key' => $o->key, 'method' => 'qr' ) ) );
	$codes[] = is_wp_error( $res ) ? $res->data['status'] : $res->status;
}
check( 20 === count( array_filter( $codes, function ( $c ) { return 201 === $c; } ) ), 'se permiten 20 cobros por pedido y hora' );
check( 429 === $codes[20] && 429 === $codes[21], 'el cobro 21 se rechaza con 429' );
// el monto sale del pedido, nunca de la petición
$sent = json_decode( $GLOBALS['wp']['http'][0]['args']['body'], true );
check( '150.00' === $sent['amount'], 'el monto del cobro es el total del pedido' );
reset_wp(); backend_settings(); $o = new_order(); backend_reply( 201, array( 'paymentId' => 'pay_1', 'method' => 'qr', 'status' => 'PENDING' ) );
Pey_CoDi_REST::handle_charge( new WP_REST_Request( 'POST', array( 'id' => 7, 'key' => $o->key, 'method' => 'qr', 'amount' => '0.01', 'total' => '0.01' ) ) );
$sent = json_decode( $GLOBALS['wp']['http'][0]['args']['body'], true );
check( '150.00' === $sent['amount'], 'un monto enviado por el navegador se ignora' );

// --- sondeo de estado
reset_wp(); backend_settings(); $o = new_order(); $o->meta['_pey_codi_payment_ids'] = array( 'pay_a' ); $o->meta['_pey_codi_last_payment_id'] = 'pay_a';
backend_reply( 200, array( 'paymentId' => 'pay_a', 'method' => 'qr', 'status' => 'PENDING', 'expiresAt' => time() + 100 ) );
$codes = array();
for ( $i = 0; $i < 32; $i++ ) {
	$res = Pey_CoDi_REST::handle_status( new WP_REST_Request( 'GET', array( 'id' => 7, 'key' => $o->key ) ) );
	$codes[] = is_wp_error( $res ) ? $res->data['status'] : $res->status;
}
check( 30 === count( array_filter( $codes, function ( $c ) { return 200 === $c; } ) ), 'se permiten 30 consultas de estado por minuto y pedido' );
check( 429 === $codes[30], 'la consulta 31 se rechaza con 429' );
check( 30 === count( $GLOBALS['wp']['http'] ), 'las consultas rechazadas no llegan al backend' );

// --- un cobro de otro pedido no se consulta
reset_wp(); backend_settings(); $a = new_order(); $a->meta['_pey_codi_payment_ids'] = array( 'pay_a' );
$b = new WC_Order( 8 ); $b->key = 'wc_order_bbbb'; $b->meta['_pey_codi_payment_ids'] = array( 'pay_b' ); $GLOBALS['wp']['orders'][8] = $b;
$res = Pey_CoDi_REST::handle_status( new WP_REST_Request( 'GET', array( 'id' => 7, 'key' => $a->key, 'paymentId' => 'pay_b' ) ) );
check( is_wp_error( $res ) && 404 === $res->data['status'], 'paymentId de otro pedido: 404' );
check( 0 === count( $GLOBALS['wp']['http'] ), 'no se consulta al backend por un cobro ajeno' );

// --- el pedido se paga solo con aviso o consulta verificados
reset_wp(); backend_settings(); $a = new_order(); $a->meta['_pey_codi_payment_ids'] = array( 'pay_a' );
$b = new WC_Order( 8 ); $b->key = 'wc_order_bbbb'; $b->meta['_pey_codi_payment_ids'] = array( 'pay_b' ); $GLOBALS['wp']['orders'][8] = $b;
$res = Pey_CoDi_Orders::complete( $b, array( 'paymentId' => 'pay_a', 'amount' => '150.00', 'transactionId' => 'tx' ) );
check( is_wp_error( $res ) && ! $b->completed, 'aviso con cobro de otro pedido: no paga' );
$res = Pey_CoDi_Orders::complete( $a, array( 'paymentId' => 'pay_a', 'amount' => '1.00', 'transactionId' => 'tx' ) );
check( is_wp_error( $res ) && ! $a->completed, 'aviso con monto distinto: no paga' );
check( ! empty( $a->meta['_pey_codi_amount_alert'] ), 'monto distinto deja alerta en el pedido' );
$res = Pey_CoDi_Orders::complete( $a, array( 'paymentId' => 'pay_a', 'amount' => '150.00', 'transactionId' => 'tx' ) );
check( true === $res && $a->completed, 'aviso correcto: paga' );
check( empty( $a->meta['_pey_codi_amount_alert'] ), 'al pagar se limpia la alerta' );
// la página de gracias nunca paga por sí sola: un estado PENDING del backend no cierra el pedido
reset_wp(); backend_settings(); $a = new_order(); $a->meta['_pey_codi_payment_ids'] = array( 'pay_a' ); $a->meta['_pey_codi_last_payment_id'] = 'pay_a';
backend_reply( 200, array( 'paymentId' => 'pay_a', 'method' => 'qr', 'status' => 'PENDING', 'amount' => '150.00' ) );
Pey_CoDi_REST::handle_status( new WP_REST_Request( 'GET', array( 'id' => 7, 'key' => $a->key ) ) );
check( ! $a->completed, 'estado pendiente no marca el pedido como pagado' );
backend_reply( 200, array( 'paymentId' => 'pay_a', 'method' => 'qr', 'status' => 'PAID', 'amount' => '150.00', 'transactionId' => 'tx9' ) );
Pey_CoDi_REST::handle_status( new WP_REST_Request( 'GET', array( 'id' => 7, 'key' => $a->key ) ) );
check( $a->completed, 'estado PAID del backend sí marca el pedido' );

// --- firma del aviso del backend
function signed_request( $secret, $ts, $nonce, $body, $sig = null ) {
	$sig = $sig ?? hash_hmac( 'sha256', $ts . '.' . $nonce . '.' . $body, $secret );
	return new WP_REST_Request( 'POST', array(), $body, array( 'x_pey_timestamp' => (string) $ts, 'x_pey_nonce' => $nonce, 'x_pey_signature' => $sig ) );
}
reset_wp(); backend_settings(); $body = '{"orderId":"7"}';
check( true === Pey_CoDi_REST::verify_signature( signed_request( 'notify-secret', time(), 'nonceuno1234', $body ) ), 'firma válida se acepta' );
$r = Pey_CoDi_REST::verify_signature( signed_request( 'notify-secret', time(), 'nonceuno1234', $body ) );
check( is_wp_error( $r ) && 409 === $r->data['status'], 'el mismo nonce no se acepta dos veces' );
$r = Pey_CoDi_REST::verify_signature( signed_request( 'otro-secreto', time(), 'nonce-dos-123', $body ) );
check( is_wp_error( $r ) && 401 === $r->data['status'], 'firma con otro secreto: 401' );
$r = Pey_CoDi_REST::verify_signature( signed_request( 'notify-secret', time() - 4000, 'nonce-tres-12', $body ) );
check( is_wp_error( $r ) && 401 === $r->data['status'], 'marca de tiempo vieja: 401' );
$r = Pey_CoDi_REST::verify_signature( signed_request( 'notify-secret', time(), 'nonce-cuatro1', $body, 'abc' ) );
check( is_wp_error( $r ), 'firma alterada: negada' );
$GLOBALS['wp']['options']['woocommerce_pey_codi_settings']['notify_secret'] = '';
$r = Pey_CoDi_REST::verify_signature( signed_request( '', time(), 'nonce-cinco12', $body ) );
check( is_wp_error( $r ), 'sin secreto configurado nada se acepta' );
