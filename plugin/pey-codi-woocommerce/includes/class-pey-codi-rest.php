<?php
/**
 * Endpoints REST del plugin: aviso del backend (HMAC) y acciones de la página de gracias.
 *
 * @package PeyCoDi
 */

defined( 'ABSPATH' ) || exit;

/**
 * Rutas bajo /wp-json/pey-codi/v1.
 */
class Pey_CoDi_REST {

	const NS             = 'pey-codi/v1';
	const MAX_SKEW       = 300;
	const NONCE_PREFIX   = 'pey_codi_nonce_';
	const NONCE_LIFETIME = 3600;

	/**
	 * Engancha las rutas.
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
	}

	/**
	 * Registra las rutas.
	 */
	public static function register_routes() {
		register_rest_route(
			self::NS,
			'/notify',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'handle_notify' ),
				'permission_callback' => array( __CLASS__, 'verify_signature' ),
			)
		);
		register_rest_route(
			self::NS,
			'/orders/(?P<id>\d+)/charge',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'handle_charge' ),
				'permission_callback' => array( __CLASS__, 'verify_order_access' ),
				'args'                => array(
					'key'    => array(
						'required'          => true,
						'sanitize_callback' => 'sanitize_text_field',
					),
					'method' => array(
						'required' => true,
						'enum'     => array( 'push', 'qr', 'link' ),
					),
					'phone'  => array(
						'required'          => false,
						'sanitize_callback' => static function ( $v ) {
							return preg_replace( '/\D/', '', (string) $v );
						},
					),
				),
			)
		);
		register_rest_route(
			self::NS,
			'/orders/(?P<id>\d+)/status',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'handle_status' ),
				'permission_callback' => array( __CLASS__, 'verify_order_access' ),
				'args'                => array(
					'key'       => array(
						'required'          => true,
						'sanitize_callback' => 'sanitize_text_field',
					),
					'paymentId' => array(
						'required'          => false,
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);
	}

	/**
	 * Firma del aviso: HMAC-SHA256 de "timestamp.nonce.cuerpo", ventana de 5 min y nonce de un solo uso.
	 *
	 * @param WP_REST_Request $request Petición.
	 * @return true|WP_Error
	 */
	public static function verify_signature( WP_REST_Request $request ) {
		$settings = get_option( 'woocommerce_' . PEY_CODI_GATEWAY_ID . '_settings', array() );
		$secret   = isset( $settings['notify_secret'] ) ? (string) $settings['notify_secret'] : '';
		$ts       = (string) $request->get_header( 'x_pey_timestamp' );
		$nonce    = (string) $request->get_header( 'x_pey_nonce' );
		$sig      = (string) $request->get_header( 'x_pey_signature' );
		$fail     = new WP_Error( 'pey_codi_forbidden', 'forbidden', array( 'status' => 401 ) );

		if ( '' === $secret || ! ctype_digit( $ts ) || ! preg_match( '/^[A-Za-z0-9]{8,64}$/', $nonce ) || '' === $sig ) {
			return $fail;
		}
		if ( abs( time() - (int) $ts ) > self::MAX_SKEW ) {
			return $fail;
		}
		$expected = hash_hmac( 'sha256', $ts . '.' . $nonce . '.' . $request->get_body(), $secret );
		if ( ! hash_equals( $expected, $sig ) ) {
			return $fail;
		}
		// Protección contra repetición: add_option es atómico (falla si la clave ya existe).
		self::purge_nonces();
		if ( ! add_option( self::NONCE_PREFIX . $nonce, time(), '', 'no' ) ) {
			return new WP_Error( 'pey_codi_replay', 'replay', array( 'status' => 409 ) );
		}
		return true;
	}

	/**
	 * Borra nonces viejos.
	 */
	private static function purge_nonces() {
		global $wpdb;
		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s AND CAST(option_value AS UNSIGNED) < %d",
				$wpdb->esc_like( self::NONCE_PREFIX ) . '%',
				time() - self::NONCE_LIFETIME
			)
		);
	}

	/**
	 * Aviso de pago del backend.
	 *
	 * @param WP_REST_Request $request Petición.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function handle_notify( WP_REST_Request $request ) {
		$data = json_decode( $request->get_body(), true );
		if ( ! is_array( $data ) || empty( $data['orderId'] ) || 'PAID' !== ( $data['status'] ?? '' ) ) {
			return new WP_Error( 'pey_codi_bad_request', 'bad request', array( 'status' => 400 ) );
		}
		$order = wc_get_order( absint( $data['orderId'] ) );
		if ( ! $order || PEY_CODI_GATEWAY_ID !== $order->get_payment_method() ) {
			return new WP_Error( 'pey_codi_no_order', 'order not found', array( 'status' => 404 ) );
		}
		$done = Pey_CoDi_Orders::complete( $order, $data );
		if ( is_wp_error( $done ) ) {
			return $done;
		}
		return new WP_REST_Response( array( 'ok' => true ), 200 );
	}

	/**
	 * Acceso a un pedido con su llave (el cliente no necesita sesión).
	 *
	 * @param WP_REST_Request $request Petición.
	 * @return true|WP_Error
	 */
	public static function verify_order_access( WP_REST_Request $request ) {
		$order = Pey_CoDi_Orders::get_order_by_key( $request['id'], (string) $request['key'] );
		// Un cobro nuevo solo se crea en un pedido abierto: ni pagado ni cancelado, reembolsado o en la papelera.
		$closed = $order && ( $order->is_paid() || $order->has_status( array( 'cancelled', 'refunded', 'trash' ) ) );
		if ( ! $order || ( $closed && 'POST' === $request->get_method() ) ) {
			return new WP_Error( 'pey_codi_forbidden', __( 'Pedido no disponible.', 'pey-codi-woocommerce' ), array( 'status' => 403 ) );
		}
		return true;
	}

	/**
	 * Límite de peticiones por clave y ventana (transitorio; basta para frenar abuso desde el navegador).
	 *
	 * @param string $bucket Clave del contador.
	 * @param int    $limit  Peticiones permitidas en la ventana.
	 * @param int    $window Segundos de la ventana.
	 * @return bool True si la petición cabe en el límite.
	 */
	private static function allow( $bucket, $limit, $window ) {
		$key   = 'pey_codi_rl_' . md5( $bucket );
		$count = (int) get_transient( $key );
		if ( $count >= $limit ) {
			return false;
		}
		set_transient( $key, $count + 1, $window );
		return true;
	}

	/**
	 * Crea un cobro (push, QR o enlace) para el pedido.
	 *
	 * @param WP_REST_Request $request Petición.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function handle_charge( WP_REST_Request $request ) {
		$order = Pey_CoDi_Orders::get_order_by_key( $request['id'], (string) $request['key'] );
		$api   = Pey_CoDi_Backend::from_settings();
		if ( ! $order || ! $api ) {
			return new WP_Error( 'pey_codi_unavailable', __( 'Pago no disponible.', 'pey-codi-woocommerce' ), array( 'status' => 503 ) );
		}
		$method = (string) $request['method'];
		$phone  = (string) $request['phone'];
		if ( 'push' === $method && ! preg_match( '/^\d{10}$/', $phone ) ) {
			return new WP_Error( 'pey_codi_phone', __( 'Escribe un celular de 10 dígitos.', 'pey-codi-woocommerce' ), array( 'status' => 400 ) );
		}
		$settings = get_option( 'woocommerce_' . PEY_CODI_GATEWAY_ID . '_settings', array() );
		if ( 'link' === $method && 'yes' !== ( $settings['allow_link'] ?? 'yes' ) ) {
			return new WP_Error( 'pey_codi_link_off', 'link disabled', array( 'status' => 400 ) );
		}
		// Máximo un cobro nuevo cada 3 segundos por pedido.
		$lock = 'pey_codi_lock_' . $order->get_id();
		if ( get_transient( $lock ) ) {
			return new WP_Error( 'pey_codi_busy', __( 'Espera un momento antes de volver a intentar.', 'pey-codi-woocommerce' ), array( 'status' => 429 ) );
		}
		if ( ! self::allow( 'charge_' . $order->get_id(), 20, HOUR_IN_SECONDS ) ) {
			return new WP_Error( 'pey_codi_limit', __( 'Demasiados intentos. Inténtalo más tarde.', 'pey-codi-woocommerce' ), array( 'status' => 429 ) );
		}
		set_transient( $lock, 1, 3 );

		$gateway = new Pey_CoDi_Gateway();
		$body    = array(
			'orderId'    => (string) $order->get_id(),
			'amount'     => wc_format_decimal( $order->get_total(), 2 ),
			/* translators: %s: número de pedido */
			'concept'    => sprintf( __( 'Pedido %s', 'pey-codi-woocommerce' ), $order->get_order_number() ),
			'method'     => $method,
			'expiration' => 60 * (int) ( $settings['expiration'] ?? 10 ),
			'successUrl' => $gateway->get_return_url( $order ),
			'backUrl'    => $order->get_checkout_payment_url(),
		);
		if ( 'push' === $method ) {
			$body['phoneNumber'] = $phone;
		}
		$res = $api->create_payment( $body );
		if ( is_wp_error( $res ) ) {
			return new WP_Error( 'pey_codi_charge', __( 'No pudimos crear el cobro. Inténtalo de nuevo en unos segundos.', 'pey-codi-woocommerce' ), array( 'status' => 502 ) );
		}
		Pey_CoDi_Orders::add_payment( $order, (string) $res['paymentId'], $method );
		return new WP_REST_Response( self::public_payment( $res ), 201 );
	}

	/**
	 * Estado del cobro; si el backend ya lo confirmó, cierra el pedido aquí también.
	 *
	 * @param WP_REST_Request $request Petición.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function handle_status( WP_REST_Request $request ) {
		$order = Pey_CoDi_Orders::get_order_by_key( $request['id'], (string) $request['key'] );
		$api   = Pey_CoDi_Backend::from_settings();
		if ( ! $order || ! $api ) {
			return new WP_Error( 'pey_codi_unavailable', 'unavailable', array( 'status' => 503 ) );
		}
		if ( ! self::allow( 'status_' . $order->get_id(), 30, MINUTE_IN_SECONDS ) ) {
			return new WP_Error( 'pey_codi_limit', 'too many requests', array( 'status' => 429 ) );
		}
		$pid = (string) $request['paymentId'];
		if ( '' === $pid ) {
			$pid = (string) $order->get_meta( '_pey_codi_last_payment_id', true );
		}
		if ( '' === $pid || ! in_array( $pid, Pey_CoDi_Orders::payment_ids( $order ), true ) ) {
			return new WP_Error( 'pey_codi_no_payment', 'no payment', array( 'status' => 404 ) );
		}
		$res = $api->get_payment( $pid );
		if ( is_wp_error( $res ) ) {
			return new WP_Error( 'pey_codi_status', 'status unavailable', array( 'status' => 502 ) );
		}
		if ( 'PAID' === ( $res['status'] ?? '' ) ) {
			Pey_CoDi_Orders::complete(
				$order,
				array(
					'paymentId'     => $pid,
					'amount'        => $res['amount'] ?? '',
					'transactionId' => $res['transactionId'] ?? '',
					'numRef'        => $res['paidNumRef'] ?? ( $res['numRef'] ?? '' ),
				)
			);
		}
		return new WP_REST_Response( self::public_payment( $res ), 200 );
	}

	/**
	 * Solo los campos que el navegador necesita.
	 *
	 * @param array $p Respuesta del backend.
	 * @return array
	 */
	private static function public_payment( array $p ) {
		$out = array(
			'paymentId' => (string) ( $p['paymentId'] ?? '' ),
			'method'    => (string) ( $p['method'] ?? '' ),
			'status'    => (string) ( $p['status'] ?? '' ),
			'expiresAt' => (int) ( $p['expiresAt'] ?? 0 ),
			'serverNow' => time(),
		);
		if ( ! empty( $p['qrImage'] ) && preg_match( '/^[A-Za-z0-9+\/=]+$/', (string) $p['qrImage'] ) ) {
			$out['qrImage'] = (string) $p['qrImage'];
		}
		if ( ! empty( $p['paymentUrl'] ) && 0 === strpos( (string) $p['paymentUrl'], 'https://' ) ) {
			$out['paymentUrl'] = esc_url_raw( (string) $p['paymentUrl'] );
		}
		return $out;
	}
}
