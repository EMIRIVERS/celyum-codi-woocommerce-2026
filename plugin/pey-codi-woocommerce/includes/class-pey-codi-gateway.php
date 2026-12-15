<?php
/**
 * Pasarela de pago «Paga con CoDi».
 *
 * @package PeyCoDi
 */

defined( 'ABSPATH' ) || exit;

/**
 * Método de pago CoDi (checkout clásico y de Bloques).
 */
class Pey_CoDi_Gateway extends WC_Payment_Gateway {

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->id                 = PEY_CODI_GATEWAY_ID;
		$this->method_title       = __( 'Paga con CoDi (pey)', 'pey-codi-woocommerce' );
		$this->method_description = __( 'Cobros con CoDi de pey.', 'pey-codi-woocommerce' );
		$this->has_fields         = false;
		$this->supports           = array( 'products' );

		$this->init_form_fields();
		$this->init_settings();

		$this->title       = $this->get_option( 'title' );
		$this->description = $this->get_option( 'description' );

		add_action( 'woocommerce_update_options_payment_gateways_' . $this->id, array( $this, 'process_admin_options' ) );
		add_action( 'woocommerce_thankyou_' . $this->id, array( $this, 'thankyou_page' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'admin_assets' ) );
	}

	/**
	 * Esquemas permitidos para la URL del backend (https; se puede ampliar solo en desarrollo).
	 *
	 * @return string[]
	 */
	public static function backend_schemes() {
		return apply_filters( 'pey_codi_backend_schemes', array( 'https' ) );
	}

	/**
	 * Campos de ajustes.
	 */
	public function init_form_fields() {
		$this->form_fields = array(
			'section_checkout' => array(
				'title' => __( 'Checkout', 'pey-codi-woocommerce' ),
				'type'  => 'title',
			),
			'enabled'          => array(
				'title'   => __( 'Activar', 'pey-codi-woocommerce' ),
				'type'    => 'checkbox',
				'label'   => __( 'Aceptar pagos con CoDi', 'pey-codi-woocommerce' ),
				'default' => 'no',
			),
			'title'            => array(
				'title'       => __( 'Título', 'pey-codi-woocommerce' ),
				'type'        => 'text',
				'description' => __( 'Nombre del método en el checkout.', 'pey-codi-woocommerce' ),
				'default'     => __( 'Paga con CoDi', 'pey-codi-woocommerce' ),
				'desc_tip'    => true,
			),
			'description'      => array(
				'title'   => __( 'Descripción', 'pey-codi-woocommerce' ),
				'type'    => 'textarea',
				'css'     => 'max-width:520px;',
				'default' => __( 'Paga al instante desde la app de tu banco, sin tarjeta.', 'pey-codi-woocommerce' ),
			),
			'section_backend'  => array(
				'title' => __( 'Conexión', 'pey-codi-woocommerce' ),
				'type'  => 'title',
			),
			'backend_url'      => array(
				'title'       => __( 'URL del servicio', 'pey-codi-woocommerce' ),
				'type'        => 'text',
				'description' => __( 'Empieza con https://', 'pey-codi-woocommerce' ),
				'desc_tip'    => true,
				'placeholder' => 'https://xxxx.execute-api.us-east-1.amazonaws.com',
				'css'         => 'width:100%;max-width:520px;',
			),
			'merchant_id'      => array(
				'title'       => __( 'ID de comercio', 'pey-codi-woocommerce' ),
				'type'        => 'text',
				'placeholder' => 'mer_0123456789abcdef',
			),
			'merchant_token'   => array(
				'title' => __( 'Token', 'pey-codi-woocommerce' ),
				'type'  => 'password',
				'css'   => 'width:100%;max-width:520px;',
			),
			'notify_secret'    => array(
				'title' => __( 'Secreto de avisos', 'pey-codi-woocommerce' ),
				'type'  => 'password',
				'css'   => 'width:100%;max-width:520px;',
			),
			'connection_test'  => array(
				'title' => __( 'Prueba', 'pey-codi-woocommerce' ),
				'type'  => 'connection_test',
			),
			'section_options'  => array(
				'title' => __( 'Cobro', 'pey-codi-woocommerce' ),
				'type'  => 'title',
			),
			'expiration'       => array(
				'title'             => __( 'Vigencia (min)', 'pey-codi-woocommerce' ),
				'type'              => 'number',
				'description'       => __( 'Entre 6 y 60 minutos.', 'pey-codi-woocommerce' ),
				'default'           => '10',
				'desc_tip'          => true,
				'custom_attributes' => array(
					'min'  => '6',
					'max'  => '60',
					'step' => '1',
				),
			),
			'allow_link'       => array(
				'title'   => __( 'Enlace de pago', 'pey-codi-woocommerce' ),
				'type'    => 'checkbox',
				'label'   => __( 'Ofrecer enlace de pago (tarjeta, Apple Pay, Google Pay)', 'pey-codi-woocommerce' ),
				'default' => 'yes',
			),
		);
	}

	/**
	 * Pantalla de ajustes: estado de la conexión y tabla de campos.
	 */
	public function admin_options() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			echo '<div class="notice notice-error inline"><p>' . esc_html__( 'No tienes permiso para ver estos ajustes.', 'pey-codi-woocommerce' ) . '</p></div>';
			return;
		}
		$ready = null !== Pey_CoDi_Backend::from_settings() && '' !== (string) $this->get_option( 'notify_secret' );
		echo '<div class="pey-codi-admin">';
		echo '<h2>' . esc_html( $this->get_method_title() );
		wc_back_link( __( 'Volver a los métodos de pago', 'pey-codi-woocommerce' ), admin_url( 'admin.php?page=wc-settings&tab=checkout' ) );
		echo '</h2>';
		echo '<p class="pey-codi-admin__status" id="pey-codi-status" role="status" data-auto="' . ( $ready ? '1' : '0' ) . '">';
		echo '<span class="pey-codi-admin__dot ' . ( $ready ? 'is-info' : 'is-error' ) . '" aria-hidden="true"></span>';
		echo '<strong>' . esc_html__( 'Conexión', 'pey-codi-woocommerce' ) . '</strong> ';
		echo '<span id="pey-codi-status-text">' . ( $ready ? esc_html__( 'Comprobando…', 'pey-codi-woocommerce' ) : esc_html__( 'Sin configurar', 'pey-codi-woocommerce' ) ) . '</span>';
		echo '</p>';
		echo '<table class="form-table">';
		$this->generate_settings_html();
		echo '</table></div>';
	}

	/**
	 * Botón y resultado de la prueba de conexión.
	 *
	 * @param string $key  Clave del campo.
	 * @param array  $data Definición del campo.
	 * @return string
	 */
	public function generate_connection_test_html( $key, $data ) {
		ob_start();
		?>
		<tr valign="top">
			<th scope="row" class="titledesc"><?php echo esc_html( $data['title'] ); ?></th>
			<td class="forminp">
				<button type="button" class="button button-secondary" id="pey-codi-test"><?php esc_html_e( 'Probar conexión', 'pey-codi-woocommerce' ); ?></button>
				<span class="spinner" id="pey-codi-test-spinner"></span>
				<div id="pey-codi-test-result" class="pey-codi-admin__result" role="status" aria-live="polite" hidden></div>
			</td>
		</tr>
		<?php
		return ob_get_clean();
	}

	/**
	 * Este campo no guarda valor.
	 *
	 * @return string
	 */
	public function validate_connection_test_field() {
		return '';
	}

	/**
	 * Estilos y script de la pantalla de ajustes.
	 *
	 * @param string $hook Pantalla actual.
	 */
	public function admin_assets( $hook ) {
		if ( 'woocommerce_page_wc-settings' !== $hook ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$section = isset( $_GET['section'] ) ? sanitize_key( wp_unslash( $_GET['section'] ) ) : '';
		if ( PEY_CODI_GATEWAY_ID !== $section ) {
			return;
		}
		wp_enqueue_style( 'pey-codi-admin', PEY_CODI_URL . 'assets/css/pey-codi-admin.css', array(), PEY_CODI_VERSION );
		wp_enqueue_script( 'pey-codi-admin', PEY_CODI_URL . 'assets/js/admin.js', array(), PEY_CODI_VERSION, true );
		wp_localize_script(
			'pey-codi-admin',
			'peyCodiAdmin',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'pey_codi_test' ),
				'prefix'  => 'woocommerce_' . $this->id . '_',
				'i18n'    => array(
					'testing' => __( 'Comprobando…', 'pey-codi-woocommerce' ),
					'failed'  => __( 'No se pudo hacer la prueba.', 'pey-codi-woocommerce' ),
					'webhook' => __( 'URL del webhook:', 'pey-codi-woocommerce' ),
					'ok'      => __( 'Verificada', 'pey-codi-woocommerce' ),
					'warn'    => __( 'Falta el secreto del webhook', 'pey-codi-woocommerce' ),
					'bad'     => __( 'Sin conexión', 'pey-codi-woocommerce' ),
				),
			)
		);
	}

	/**
	 * Prueba la conexión con los datos del formulario (o los guardados si el token queda vacío).
	 */
	public function ajax_test_connection() {
		check_ajax_referer( 'pey_codi_test', 'nonce' );
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'No tienes permiso para hacer esta prueba.', 'pey-codi-woocommerce' ) ), 403 );
		}
		$saved = get_option( 'woocommerce_' . $this->id . '_settings', array() );
		$url   = isset( $_POST['backend_url'] ) ? untrailingslashit( esc_url_raw( trim( wp_unslash( $_POST['backend_url'] ) ), self::backend_schemes() ) ) : '';
		$mid   = isset( $_POST['merchant_id'] ) ? sanitize_text_field( wp_unslash( $_POST['merchant_id'] ) ) : '';
		$token = isset( $_POST['merchant_token'] ) ? trim( wp_unslash( $_POST['merchant_token'] ) ) : '';
		// El token guardado solo se usa con la URL guardada: nunca se envía a una URL escrita en el formulario.
		$saved_url = isset( $saved['backend_url'] ) ? untrailingslashit( (string) $saved['backend_url'] ) : '';
		if ( '' === $token && ! empty( $saved['merchant_token'] ) && '' !== $url && $saved_url === $url ) {
			$token = $saved['merchant_token'];
		}
		if ( '' === $url || '' === $mid || '' === $token ) {
			wp_send_json_success(
				array(
					'level'   => 'error',
					'message' => __( 'Completa URL, ID de comercio y token.', 'pey-codi-woocommerce' ),
				)
			);
		}
		$res = ( new Pey_CoDi_Backend( $url, $mid, $token ) )->ping();
		if ( is_wp_error( $res ) ) {
			$status = (int) ( $res->get_error_data()['status'] ?? 0 );
			$msg    = in_array( $status, array( 401, 403 ), true )
				? __( 'ID de comercio o token incorrectos.', 'pey-codi-woocommerce' )
				: __( 'Sin respuesta del servicio. Revisa la URL.', 'pey-codi-woocommerce' );
			wp_send_json_success(
				array(
					'level'   => 'error',
					'message' => $msg,
				)
			);
		}
		if ( empty( $res['webhookConfigured'] ) ) {
			wp_send_json_success(
				array(
					'level'      => 'warn',
					'message'    => __( 'Conexión correcta. Falta el secreto del webhook de pey.', 'pey-codi-woocommerce' ),
					'webhookUrl' => isset( $res['webhookUrl'] ) ? esc_url_raw( $res['webhookUrl'] ) : '',
				)
			);
		}
		wp_send_json_success(
			array(
				'level'      => 'ok',
				'message'    => __( 'Conexión y webhook verificados.', 'pey-codi-woocommerce' ),
				'webhookUrl' => isset( $res['webhookUrl'] ) ? esc_url_raw( $res['webhookUrl'] ) : '',
			)
		);
	}

	/**
	 * Valida la URL del backend: solo https.
	 *
	 * @param string $key   Clave del campo.
	 * @param string $value Valor enviado.
	 * @return string
	 */
	public function validate_backend_url_field( $key, $value ) {
		$raw   = trim( (string) $value );
		$clean = untrailingslashit( esc_url_raw( $raw, self::backend_schemes() ) );
		if ( '' === $clean && '' !== $raw ) {
			WC_Admin_Settings::add_error( __( 'La URL del servicio debe empezar con https://', 'pey-codi-woocommerce' ) );
		}
		return $clean;
	}

	/**
	 * Vigencia entre 6 y 60 minutos.
	 *
	 * @param string $key   Clave del campo.
	 * @param string $value Valor enviado.
	 * @return string
	 */
	public function validate_expiration_field( $key, $value ) {
		return (string) max( 6, min( 60, absint( $value ) ) );
	}

	/**
	 * Guarda los ajustes y prueba la conexión con el backend.
	 *
	 * @return bool
	 */
	public function process_admin_options() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return false;
		}
		$saved = parent::process_admin_options();
		$api   = Pey_CoDi_Backend::from_settings();
		if ( $api && 'yes' === $this->get_option( 'enabled' ) ) {
			$res = $api->ping();
			if ( is_wp_error( $res ) ) {
				WC_Admin_Settings::add_error( __( 'Sin conexión con el servicio de pagos. Revisa los datos.', 'pey-codi-woocommerce' ) );
			} elseif ( empty( $res['webhookConfigured'] ) ) {
				WC_Admin_Settings::add_error( __( 'Falta el secreto del webhook de pey.', 'pey-codi-woocommerce' ) );
			} else {
				WC_Admin_Settings::add_message( __( 'Conexión verificada.', 'pey-codi-woocommerce' ) );
			}
		}
		return $saved;
	}

	/**
	 * Disponible solo en MXN y con credenciales completas.
	 *
	 * @return bool
	 */
	public function is_available() {
		if ( ! parent::is_available() ) {
			return false;
		}
		if ( 'MXN' !== get_woocommerce_currency() ) {
			return false;
		}
		return null !== Pey_CoDi_Backend::from_settings() && '' !== (string) $this->get_option( 'notify_secret' );
	}

	/**
	 * Icono junto al título en el checkout clásico.
	 *
	 * @return string
	 */
	public function get_icon() {
		$icon = '<img class="pey-codi-method-icon" src="' . esc_url( PEY_CODI_URL . 'assets/img/codi-icon.svg' ) . '" alt="" width="28" height="28" />';
		return apply_filters( 'woocommerce_gateway_icon', $icon, $this->id );
	}

	/**
	 * Texto bajo el método en el checkout clásico.
	 */
	public function payment_fields() {
		wp_enqueue_style( 'pey-codi', PEY_CODI_URL . 'assets/css/pey-codi.css', array(), PEY_CODI_VERSION );
		echo '<div class="pey-codi-method">';
		echo '<span class="pey-codi-method__tile" aria-hidden="true">' . self::PHONE_ICON . '</span>';
		echo '<div class="pey-codi-method__text">';
		if ( $this->description ) {
			echo '<p class="pey-codi-method__desc">' . wp_kses_post( $this->description ) . '</p>';
		}
		echo '<p class="pey-codi-method__next">' . esc_html__( 'Después de confirmar eliges: solicitud al celular o código QR.', 'pey-codi-woocommerce' ) . '</p>';
		echo '</div></div>';
	}

	/**
	 * Procesa el pedido: queda en espera y el cobro se emite en la página de gracias.
	 *
	 * @param int $order_id ID del pedido.
	 * @return array
	 */
	public function process_payment( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			wc_add_notice( __( 'No se pudo crear el pedido. Inténtalo de nuevo.', 'pey-codi-woocommerce' ), 'error' );
			return array( 'result' => 'failure' );
		}
		$order->update_status( 'on-hold', __( 'Esperando pago con CoDi.', 'pey-codi-woocommerce' ) );
		wc_maybe_reduce_stock_levels( $order_id );
		if ( WC()->cart ) {
			WC()->cart->empty_cart();
		}
		return array(
			'result'   => 'success',
			'redirect' => $this->get_return_url( $order ),
		);
	}

	/**
	 * Panel de pago en la página de gracias.
	 *
	 * @param int $order_id ID del pedido.
	 */
	public function thankyou_page( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}
		wp_enqueue_style( 'pey-codi', PEY_CODI_URL . 'assets/css/pey-codi.css', array(), PEY_CODI_VERSION );
		if ( $order->is_paid() ) {
			self::font_preload();
			echo '<section class="pey-codi pey-codi--paid" role="status">';
			echo '<svg class="pey-codi__check" viewBox="0 0 52 52" aria-hidden="true"><circle cx="26" cy="26" r="24"/><path d="M15 27l8 8 14-16"/></svg>';
			echo '<h2 class="pey-codi__title">' . esc_html__( 'Pago recibido', 'pey-codi-woocommerce' ) . '</h2>';
			echo '<p class="pey-codi__amount">' . self::money( $order ) . '</p>';
			echo '<p class="pey-codi__note">' . esc_html__( 'Pagado con CoDi', 'pey-codi-woocommerce' ) . '</p>';
			echo '</section>';
			return;
		}
		if ( $order->has_status( array( 'cancelled', 'failed', 'refunded' ) ) ) {
			return;
		}

		wp_enqueue_script( 'pey-codi-thankyou', PEY_CODI_URL . 'assets/js/thankyou.js', array(), PEY_CODI_VERSION, true );
		wp_localize_script(
			'pey-codi-thankyou',
			'peyCodiConfig',
			array(
				'restUrl'   => esc_url_raw( rest_url( 'pey-codi/v1/orders/' . $order->get_id() ) ),
				'nonce'     => wp_create_nonce( 'wp_rest' ),
				'orderKey'  => $order->get_order_key(),
				'resumeId'  => (string) $order->get_meta( '_pey_codi_last_payment_id', true ),
				'phone'     => preg_replace( '/\D/', '', (string) $order->get_billing_phone() ),
				'allowLink' => 'yes' === $this->get_option( 'allow_link' ),
				'ttl'       => 60 * (int) $this->get_option( 'expiration', 10 ),
				'i18n'      => self::js_strings(),
			)
		);

		self::font_preload();
		echo '<section id="pey-codi-panel" class="pey-codi" data-state="choose" aria-live="polite">';
		echo '<header class="pey-codi__head">';
		echo '<h2 class="pey-codi__heading">' . esc_html__( 'Termina tu pago con CoDi', 'pey-codi-woocommerce' ) . '</h2>';
		echo '<p class="pey-codi__total"><span class="pey-codi__sr">' . esc_html__( 'Total a pagar', 'pey-codi-woocommerce' ) . ' </span><strong class="pey-codi__money">' . self::money( $order ) . '</strong></p>';
		echo '</header>';
		echo '<div class="pey-codi__body"><noscript><p>' . esc_html__( 'Activa JavaScript para pagar con CoDi.', 'pey-codi-woocommerce' ) . '</p></noscript></div>';
		echo '</section>';
	}

	/**
	 * Ícono del teléfono (estático, sin datos) para el método en el checkout clásico.
	 */
	const PHONE_ICON = '<svg viewBox="0 0 24 24" width="22" height="22" focusable="false"><rect x="7" y="2.75" width="10" height="18.5" rx="2.6"/><path d="M10.5 18h3"/></svg>';

	/**
	 * Monto del pedido con la moneda en pequeño: «$150.00 MXN».
	 *
	 * @param WC_Order $order Pedido.
	 * @return string HTML escapado.
	 */
	private static function money( $order ) {
		return wp_kses_post( $order->get_formatted_order_total() ) . ' <span class="pey-codi__cur">' . esc_html( $order->get_currency() ) . '</span>';
	}

	/**
	 * Precarga la tipografía del panel (empaquetada en el plugin, sin CDN) para que no cambie al cargar.
	 */
	private static function font_preload() {
		echo '<link rel="preload" href="' . esc_url( PEY_CODI_URL . 'assets/fonts/inter-tight-latin.woff2' ) . '" as="font" type="font/woff2" crossorigin />';
	}

	/**
	 * Textos traducibles que usa el JavaScript.
	 *
	 * @return array
	 */
	private static function js_strings() {
		return array(
			'phoneLabel'   => __( 'Tu celular (10 dígitos)', 'pey-codi-woocommerce' ),
			'phoneHelp'    => __( 'El número que registraste en la app de tu banco.', 'pey-codi-woocommerce' ),
			'push'         => __( 'Enviar solicitud a mi celular', 'pey-codi-woocommerce' ),
			'methods'      => __( 'Cómo quieres pagar', 'pey-codi-woocommerce' ),
			'optPush'      => __( 'Solicitud a mi celular', 'pey-codi-woocommerce' ),
			'optPushDesc'  => __( 'Llega a la app de tu banco y solo la autorizas.', 'pey-codi-woocommerce' ),
			'optQr'        => __( 'Código QR', 'pey-codi-woocommerce' ),
			'optQrDesc'    => __( 'Lo escaneas con la app de tu banco.', 'pey-codi-woocommerce' ),
			'optLink'      => __( 'Tarjeta u otro medio', 'pey-codi-woocommerce' ),
			'optLinkDesc'  => __( 'Tarjeta, Apple Pay o Google Pay en la página de pey.', 'pey-codi-woocommerce' ),
			'qr'           => __( 'Mostrar el código QR', 'pey-codi-woocommerce' ),
			'link'         => __( 'Pagar con tarjeta u otro medio', 'pey-codi-woocommerce' ),
			'badPhone'     => __( 'Escribe un celular de 10 dígitos.', 'pey-codi-woocommerce' ),
			'working'      => __( 'Preparando tu cobro…', 'pey-codi-woocommerce' ),
			'pushTitle'    => __( 'Revisa tu celular', 'pey-codi-woocommerce' ),
			'pushSent'     => __( 'Te enviamos la solicitud al celular terminado en %s. Ábrela en la app de tu banco y autoriza el pago.', 'pey-codi-woocommerce' ),
			'qrTitle'      => __( 'Escanea y paga', 'pey-codi-woocommerce' ),
			'qrHelp'       => __( 'Abre la app de tu banco, elige pagar con CoDi y escanea este código.', 'pey-codi-woocommerce' ),
			'qrAlt'        => __( 'Código QR de CoDi para pagar tu pedido', 'pey-codi-woocommerce' ),
			'timeLeft'     => __( 'Tiempo para pagar', 'pey-codi-woocommerce' ),
			'expiredTitle' => __( 'La solicitud venció', 'pey-codi-woocommerce' ),
			'expired'      => __( 'Genera una nueva solicitud para pagar.', 'pey-codi-woocommerce' ),
			'again'        => __( 'Generar una nueva solicitud', 'pey-codi-woocommerce' ),
			'paidTitle'    => __( 'Pago recibido', 'pey-codi-woocommerce' ),
			'paid'         => __( 'Estamos actualizando tu pedido…', 'pey-codi-woocommerce' ),
			'waiting'      => __( 'Esperando tu pago', 'pey-codi-woocommerce' ),
			'offline'      => __( 'Sin conexión. Reintentando…', 'pey-codi-woocommerce' ),
			'linkTitle'    => __( 'Paga con tarjeta u otro medio', 'pey-codi-woocommerce' ),
			'errorTitle'   => __( 'No pudimos crear el cobro', 'pey-codi-woocommerce' ),
			'error'        => __( 'Inténtalo de nuevo en unos segundos. Si el problema sigue, escríbenos.', 'pey-codi-woocommerce' ),
			'retry'        => __( 'Intentar de nuevo', 'pey-codi-woocommerce' ),
			'change'       => __( 'Elegir otra forma de pagar', 'pey-codi-woocommerce' ),
			'redirecting'  => __( 'Te llevamos al pago…', 'pey-codi-woocommerce' ),
			'loading'      => __( 'Revisando tu pedido…', 'pey-codi-woocommerce' ),
		);
	}
}
