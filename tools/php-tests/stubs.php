<?php
// Doble mínimo de WordPress y WooCommerce: solo lo que usan las clases del plugin.
define( 'ABSPATH', '/wp/' );
define( 'PEY_CODI_GATEWAY_ID', 'pey_codi' );
define( 'PEY_CODI_URL', 'https://tienda.test/wp-content/plugins/pey-codi-woocommerce/' );
define( 'PEY_CODI_VERSION', 'test' );

$GLOBALS['wp'] = array( 'options' => array(), 'transients' => array(), 'caps' => array(), 'http' => array(), 'http_reply' => null, 'orders' => array() );

class WP_Error {
	public $code; public $message; public $data;
	public function __construct( $code = '', $message = '', $data = '' ) { $this->code = $code; $this->message = $message; $this->data = $data; }
	public function get_error_data() { return $this->data; }
	public function get_error_message() { return $this->message; }
}
class Pey_Test_Json extends Exception { public $ok; public $data; public $status; }
class WP_REST_Server { const CREATABLE = 'POST'; const READABLE = 'GET'; }
class WP_REST_Response { public $data; public $status; public function __construct( $d = null, $s = 200 ) { $this->data = $d; $this->status = $s; } }
class WP_REST_Request implements ArrayAccess {
	public $method = 'GET'; public $params = array(); public $headers = array(); public $body = '';
	public function __construct( $method = 'GET', $params = array(), $body = '', $headers = array() ) { $this->method = $method; $this->params = $params; $this->body = $body; $this->headers = $headers; }
	public function get_method() { return $this->method; }
	public function get_body() { return $this->body; }
	public function get_header( $k ) { return $this->headers[ $k ] ?? null; }
	public function offsetExists( $o ): bool { return isset( $this->params[ $o ] ); }
	#[\ReturnTypeWillChange]
	public function offsetGet( $o ) { return $this->params[ $o ] ?? null; }
	public function offsetSet( $o, $v ): void { $this->params[ $o ] = $v; }
	public function offsetUnset( $o ): void { unset( $this->params[ $o ] ); }
}
class WC_Admin_Settings { public static $errors = array(); public static function add_error( $m ) { self::$errors[] = $m; } public static function add_message( $m ) {} }

class WC_Payment_Gateway {
	public $id; public $method_title; public $method_description; public $has_fields; public $supports; public $form_fields = array(); public $settings = array(); public $title; public $description;
	public function init_settings() { $this->settings = $GLOBALS['wp']['options'][ 'woocommerce_' . $this->id . '_settings' ] ?? array(); }
	public function get_option( $k, $d = '' ) { return $this->settings[ $k ] ?? $d; }
	public function get_method_title() { return $this->method_title; }
	public function generate_settings_html() { echo '[campos]'; }
	public function get_return_url( $o ) { return 'https://tienda.test/gracias'; }
	public function process_admin_options() { return true; }
}

class WC_Order {
	public $id; public $status = 'on-hold'; public $total = '150.00'; public $key = 'wc_order_abc123def4567'; public $pm = 'pey_codi';
	public $meta = array(); public $notes = array(); public $completed = false;
	public function __construct( $id = 7 ) { $this->id = $id; }
	public function get_id() { return $this->id; }
	public function get_order_key() { return $this->key; }
	public function get_payment_method() { return $this->pm; }
	public function get_total() { return $this->total; }
	public function get_currency() { return 'MXN'; }
	public function get_order_number() { return (string) $this->id; }
	public function is_paid() { return in_array( $this->status, array( 'processing', 'completed' ), true ); }
	public function has_status( $s ) { return in_array( $this->status, (array) $s, true ); }
	public function get_meta( $k, $single = true ) { return $this->meta[ $k ] ?? ''; }
	public function update_meta_data( $k, $v ) { $this->meta[ $k ] = $v; }
	public function delete_meta_data( $k ) { unset( $this->meta[ $k ] ); }
	public function add_order_note( $n ) { $this->notes[] = $n; }
	public function save() {}
	public function get_checkout_payment_url() { return 'https://tienda.test/pagar'; }
	public function payment_complete( $tx ) { $this->completed = true; $this->status = 'processing'; }
}
function wc_get_order( $id ) { return $GLOBALS['wp']['orders'][ (int) $id ] ?? false; }
function wc_format_decimal( $v, $dp = 2 ) { return number_format( (float) $v, $dp, '.', '' ); }
function wc_price( $v, $a = array() ) { return '$' . number_format( (float) $v, 2 ); }

function __( $s ) { return $s; }
function esc_html__( $s ) { return htmlspecialchars( $s, ENT_QUOTES ); }
function esc_html_e( $s ) { echo htmlspecialchars( $s, ENT_QUOTES ); }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_attr( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_url( $s ) { return (string) $s; }
function esc_url_raw( $u, $schemes = null ) {
	$u = (string) $u;
	$s = parse_url( $u, PHP_URL_SCHEME );
	return ( $s && in_array( $s, $schemes ?: array( 'http', 'https' ), true ) ) ? $u : '';
}
function wp_kses_post( $s ) { return $s; }
function absint( $v ) { return abs( (int) $v ); }
function sanitize_text_field( $s ) { return trim( strip_tags( (string) $s ) ); }
function sanitize_key( $s ) { return strtolower( preg_replace( '/[^a-z0-9_\-]/i', '', (string) $s ) ); }
function wp_unslash( $s ) { return $s; }
function untrailingslashit( $s ) { return rtrim( (string) $s, '/' ); }
function wp_json_encode( $d ) { return json_encode( $d ); }
function wc_back_link( $l, $u ) { echo '<a>' . htmlspecialchars( $l ) . '</a>'; }
function admin_url( $p = '' ) { return 'https://tienda.test/wp-admin/' . $p; }
function wp_create_nonce( $a ) { return 'nonce-' . $a; }
function check_ajax_referer( $a, $f ) { return true; }
function current_user_can( $cap, ...$args ) { return in_array( $cap, $GLOBALS['wp']['caps'], true ); }
function add_action( ...$a ) {}
function add_filter( ...$a ) {}
function apply_filters( $t, $v ) { return $v; }
function is_wp_error( $x ) { return $x instanceof WP_Error; }
function get_option( $k, $d = false ) { return $GLOBALS['wp']['options'][ $k ] ?? $d; }
function add_option( $k, $v ) { if ( isset( $GLOBALS['wp']['options'][ $k ] ) ) { return false; } $GLOBALS['wp']['options'][ $k ] = $v; return true; }
function get_transient( $k ) { return $GLOBALS['wp']['transients'][ $k ] ?? false; }
function set_transient( $k, $v, $ttl = 0 ) { $GLOBALS['wp']['transients'][ $k ] = $v; return true; }
function rawurlencode_( $s ) { return rawurlencode( $s ); }
function wp_remote_request( $url, $args = array() ) {
	$GLOBALS['wp']['http'][] = array( 'url' => $url, 'args' => $args );
	return $GLOBALS['wp']['http_reply'] ?? new WP_Error( 'http', 'sin respuesta' );
}
function wp_remote_retrieve_response_code( $r ) { return $r['code']; }
function wp_remote_retrieve_body( $r ) { return $r['body']; }
function wp_send_json_success( $data = null, $status = 200 ) { $e = new Pey_Test_Json(); $e->ok = true; $e->data = $data; $e->status = $status; throw $e; }
function wp_send_json_error( $data = null, $status = 200 ) { $e = new Pey_Test_Json(); $e->ok = false; $e->data = $data; $e->status = $status; throw $e; }
function wp_enqueue_style( ...$a ) {}
function wp_enqueue_script( ...$a ) {}
function wp_localize_script( ...$a ) {}
function rest_url( $p ) { return 'https://tienda.test/wp-json/' . $p; }
define( 'HOUR_IN_SECONDS', 3600 );
define( 'MINUTE_IN_SECONDS', 60 );
function get_woocommerce_currency() { return 'MXN'; }

require '/plugin/includes/class-pey-codi-backend.php';
require '/plugin/includes/class-pey-codi-orders.php';
require '/plugin/includes/class-pey-codi-gateway.php';
require '/plugin/includes/class-pey-codi-rest.php';

// Mini marco de pruebas.
$GLOBALS['pey_t'] = array( 'ok' => 0, 'fail' => 0 );
function check( $cond, $name ) {
	if ( $cond ) { $GLOBALS['pey_t']['ok']++; return; }
	$GLOBALS['pey_t']['fail']++;
	echo "FALLA: $name\n";
}
function reset_wp() {
	$GLOBALS['wp'] = array( 'options' => array(), 'transients' => array(), 'caps' => array(), 'http' => array(), 'http_reply' => null, 'orders' => array() );
	WC_Admin_Settings::$errors = array();
}
function capture( callable $fn ) { ob_start(); try { $fn(); } finally { $out = ob_get_clean(); } return $out; }
function new_order( $over = array() ) {
	$o = new WC_Order( 7 );
	foreach ( $over as $k => $v ) { $o->$k = $v; }
	$GLOBALS['wp']['orders'][ $o->id ] = $o;
	return $o;
}
