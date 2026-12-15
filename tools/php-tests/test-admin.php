<?php
// Pantallas de administración: ajustes y bloque «Pago CoDi» del pedido (UX-28).

// --- campos de ajustes: etiquetas cortas y sin párrafos explicativos
reset_wp(); backend_settings();
$gw = new Pey_CoDi_Gateway();
foreach ( $gw->form_fields as $key => $f ) {
	check( strlen( $f['title'] ) <= 28, "etiqueta corta en $key (" . $f['title'] . ')' );
	if ( 'title' === $f['type'] ) {
		check( empty( $f['description'] ), "el encabezado $key no lleva párrafo explicativo" );
	} elseif ( ! empty( $f['description'] ) ) {
		check( strlen( $f['description'] ) <= 70 && ! empty( $f['desc_tip'] ), "la ayuda de $key es una línea en tooltip" );
	}
}
check( strlen( $gw->method_description ) <= 70, 'descripción del método de una línea' );

// --- pantalla de ajustes: sin permisos, vacío, error y conectado
reset_wp();
$GLOBALS['wp']['caps'] = array();
$html = capture( function () { ( new Pey_CoDi_Gateway() )->admin_options(); } );
check( false !== strpos( $html, 'No tienes permiso' ) && false === strpos( $html, '[campos]' ), 'sin permisos: aviso y sin formulario' );
$GLOBALS['wp']['caps'] = array( 'manage_woocommerce' );
$html = capture( function () { ( new Pey_CoDi_Gateway() )->admin_options(); } );
check( false !== strpos( $html, '[campos]' ) && false !== strpos( $html, 'Sin configurar' ), 'sin credenciales: estado vacío «Sin configurar»' );
foreach ( p_texts( $html ) as $t ) { check( strlen( $t ) <= 60, 'párrafo de una línea: ' . $t ); }
backend_settings();
$html = capture( function () { ( new Pey_CoDi_Gateway() )->admin_options(); } );
check( false !== strpos( $html, 'data-auto="1"' ) && false === strpos( $html, 'Sin configurar' ), 'con credenciales: prueba automática' );
foreach ( p_texts( $html ) as $t ) { check( strlen( $t ) <= 60, 'párrafo de una línea: ' . $t ); }
$btn = capture( function () use ( $gw ) { echo $gw->generate_connection_test_html( 'connection_test', array( 'title' => 'Conexión' ) ); } );
foreach ( p_texts( $btn ) as $t ) { check( strlen( $t ) <= 60, 'párrafo de una línea en la prueba: ' . $t ); }

// --- prueba de conexión: permisos y el token guardado no sale hacia otra dirección
reset_wp(); backend_settings(); $_POST = array( 'backend_url' => 'https://good.test', 'merchant_id' => 'mer_abc', 'merchant_token' => '' );
$caught = null;
try { ( new Pey_CoDi_Gateway() )->ajax_test_connection(); } catch ( Pey_Test_Json $e ) { $caught = $e; }
check( $caught && ! $caught->ok && 403 === $caught->status, 'prueba de conexión sin permiso: 403' );
$GLOBALS['wp']['caps'] = array( 'manage_woocommerce' );
backend_reply( 200, array( 'webhookConfigured' => true, 'webhookUrl' => 'https://x.test/w' ) );
try { ( new Pey_CoDi_Gateway() )->ajax_test_connection(); } catch ( Pey_Test_Json $e ) { $caught = $e; }
check( 1 === count( $GLOBALS['wp']['http'] ) && false !== strpos( $GLOBALS['wp']['http'][0]['args']['headers']['Authorization'], 'secret-token' ), 'misma dirección: se usa el token guardado' );
reset_wp(); backend_settings(); $GLOBALS['wp']['caps'] = array( 'manage_woocommerce' );
$_POST = array( 'backend_url' => 'https://evil.test', 'merchant_id' => 'mer_abc', 'merchant_token' => '' );
try { ( new Pey_CoDi_Gateway() )->ajax_test_connection(); } catch ( Pey_Test_Json $e ) { $caught = $e; }
check( 0 === count( $GLOBALS['wp']['http'] ), 'otra dirección sin token nuevo: no se envía el token guardado' );
check( 'error' === $caught->data['level'], 'otra dirección sin token nuevo: se pide el token' );
$_POST = array();

// --- bloque «Pago CoDi» del pedido
$panel = function ( $order ) { return capture( function () use ( $order ) { Pey_CoDi_Orders::render_admin_panel( $order ); } ); };
reset_wp(); $GLOBALS['wp']['caps'] = array( 'edit_shop_orders' );
$o = new WC_Order( 7 );
$html = $panel( $o );
check( false !== strpos( $html, 'Pago CoDi' ) && false !== strpos( $html, 'Sin cobro' ), 'pedido sin cobro: estado vacío' );
$o->meta['_pey_codi_payment_ids'] = array( 'pay_1' );
$html = $panel( $o );
check( false !== strpos( $html, 'Pendiente' ) && false !== strpos( $html, 'pay_1' ), 'pedido con cobro: pendiente' );
$o->status = 'processing'; $o->meta['_pey_codi_transaction_id'] = '<script>alert(1)</script>'; $o->meta['_pey_codi_num_ref'] = '123';
$html = $panel( $o );
check( false !== strpos( $html, 'Pagado' ) && false === strpos( $html, '<script>' ), 'pedido pagado: escapa los datos' );
check( false === strpos( $html, 'confirmado por pey' ), 'sin texto explicativo en el estado' );
foreach ( p_texts( $html ) as $t ) { check( strlen( $t ) <= 80, 'línea corta en el pedido: ' . $t ); }
$o->status = 'on-hold'; $o->meta['_pey_codi_amount_alert'] = '1.00';
$html = $panel( $o );
check( false !== strpos( $html, 'is-error' ) && false !== strpos( $html, 'Monto distinto' ), 'monto distinto: estado de error' );
$GLOBALS['wp']['caps'] = array();
$html = $panel( $o );
check( false !== strpos( $html, 'No tienes permiso' ) && false === strpos( $html, 'pay_1' ), 'sin permiso: no muestra datos del cobro' );
check( '' === $panel( 'no es un pedido' ), 'objeto que no es pedido: no pinta nada' );
$o2 = new WC_Order( 9 ); $o2->pm = 'bacs'; $GLOBALS['wp']['caps'] = array( 'edit_shop_orders' );
check( '' === $panel( $o2 ), 'pedido de otra pasarela: no pinta nada' );
