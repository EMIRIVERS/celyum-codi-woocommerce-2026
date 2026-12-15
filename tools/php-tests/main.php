<?php
error_reporting( E_ALL & ~E_DEPRECATED );
require __DIR__ . '/stubs.php';

class Pey_Test_Wpdb {
	public $options = 'wp_options';
	public function prepare( $q, ...$a ) { return $q; }
	public function esc_like( $s ) { return $s; }
	public function query( $q ) { return 0; }
}
$GLOBALS['wpdb'] = new Pey_Test_Wpdb();

function p_texts( $html ) {
	preg_match_all( '/<p[^>]*>(.*?)<\/p>/s', $html, $m );
	return array_map( function ( $t ) { return trim( strip_tags( $t ) ); }, $m[1] );
}
function backend_settings( $extra = array() ) {
	$GLOBALS['wp']['options']['woocommerce_pey_codi_settings'] = array_merge( array(
		'enabled' => 'yes', 'backend_url' => 'https://good.test', 'merchant_id' => 'mer_abc',
		'merchant_token' => 'secret-token', 'notify_secret' => 'notify-secret', 'allow_link' => 'yes', 'expiration' => '10',
	), $extra );
}
function backend_reply( $code, $data ) { $GLOBALS['wp']['http_reply'] = array( 'code' => $code, 'body' => json_encode( $data ) ); }

require __DIR__ . '/test-seguridad.php';
require __DIR__ . '/test-admin.php';

echo "\nPruebas ok: {$GLOBALS['pey_t']['ok']}\nFALLAS: {$GLOBALS['pey_t']['fail']}\n";
