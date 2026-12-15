<?php
/**
 * Cliente HTTP del backend (AWS) que habla con el API de pey.
 *
 * @package PeyCoDi
 */

defined( 'ABSPATH' ) || exit;

/**
 * Llamadas autenticadas con las credenciales del comercio.
 */
class Pey_CoDi_Backend {

	/**
	 * URL base (https, sin diagonal final).
	 *
	 * @var string
	 */
	private $base;

	/**
	 * Identificador del comercio.
	 *
	 * @var string
	 */
	private $merchant_id;

	/**
	 * Token del comercio.
	 *
	 * @var string
	 */
	private $token;

	/**
	 * Constructor.
	 *
	 * @param string $base        URL base del backend.
	 * @param string $merchant_id ID del comercio.
	 * @param string $token       Token del comercio.
	 */
	public function __construct( $base, $merchant_id, $token ) {
		$this->base        = untrailingslashit( $base );
		$this->merchant_id = $merchant_id;
		$this->token       = $token;
	}

	/**
	 * Crea un cliente a partir de los ajustes guardados de la pasarela.
	 *
	 * @return Pey_CoDi_Backend|null Null si faltan credenciales.
	 */
	public static function from_settings() {
		$s = get_option( 'woocommerce_' . PEY_CODI_GATEWAY_ID . '_settings', array() );
		if ( empty( $s['backend_url'] ) || empty( $s['merchant_id'] ) || empty( $s['merchant_token'] ) ) {
			return null;
		}
		return new self( $s['backend_url'], $s['merchant_id'], $s['merchant_token'] );
	}

	/**
	 * Prueba de conexión.
	 *
	 * @return array|WP_Error
	 */
	public function ping() {
		return $this->request( 'GET', '' );
	}

	/**
	 * Crea un cobro.
	 *
	 * @param array $body Datos del cobro.
	 * @return array|WP_Error
	 */
	public function create_payment( array $body ) {
		return $this->request( 'POST', '/payments', $body );
	}

	/**
	 * Consulta el estado de un cobro.
	 *
	 * @param string $payment_id ID del cobro.
	 * @return array|WP_Error
	 */
	public function get_payment( $payment_id ) {
		return $this->request( 'GET', '/payments/' . rawurlencode( $payment_id ) );
	}

	/**
	 * Ejecuta la petición.
	 *
	 * @param string     $method HTTP.
	 * @param string     $path   Ruta relativa al comercio.
	 * @param array|null $body   Cuerpo JSON.
	 * @return array|WP_Error
	 */
	private function request( $method, $path, $body = null ) {
		$args = array(
			'method'  => $method,
			'timeout' => 25,
			'headers' => array(
				'Authorization' => 'Bearer ' . $this->token,
				'Content-Type'  => 'application/json',
			),
		);
		if ( null !== $body ) {
			$args['body'] = wp_json_encode( $body );
		}
		$res = wp_remote_request( $this->base . '/merchants/' . rawurlencode( $this->merchant_id ) . $path, $args );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		$data = json_decode( wp_remote_retrieve_body( $res ), true );
		if ( $code < 200 || $code >= 300 || ! is_array( $data ) ) {
			$msg = ( is_array( $data ) && ! empty( $data['error'] ) ) ? (string) $data['error'] : __( 'El servicio de pagos no respondió correctamente.', 'pey-codi-woocommerce' );
			return new WP_Error( 'pey_codi_backend', $msg, array( 'status' => $code ) );
		}
		return $data;
	}
}
