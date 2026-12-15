<?php
/**
 * Integración con el checkout de Bloques de WooCommerce.
 *
 * @package PeyCoDi
 */

defined( 'ABSPATH' ) || exit;

use Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType;

/**
 * Registra «Paga con CoDi» en el checkout de Bloques.
 */
final class Pey_CoDi_Blocks extends AbstractPaymentMethodType {

	/**
	 * Nombre del método (igual al id de la pasarela).
	 *
	 * @var string
	 */
	protected $name = PEY_CODI_GATEWAY_ID;

	/**
	 * Carga los ajustes guardados.
	 */
	public function initialize() {
		$this->settings = get_option( 'woocommerce_' . PEY_CODI_GATEWAY_ID . '_settings', array() );
	}

	/**
	 * Activo si la pasarela está habilitada y la tienda cobra en MXN.
	 *
	 * @return bool
	 */
	public function is_active() {
		return 'yes' === ( $this->settings['enabled'] ?? 'no' ) && 'MXN' === get_woocommerce_currency();
	}

	/**
	 * Script del método de pago.
	 *
	 * @return string[]
	 */
	public function get_payment_method_script_handles() {
		wp_register_script(
			'pey-codi-blocks',
			PEY_CODI_URL . 'assets/js/blocks.js',
			array( 'wc-blocks-registry', 'wc-settings', 'wp-element', 'wp-html-entities' ),
			PEY_CODI_VERSION,
			true
		);
		wp_enqueue_style( 'pey-codi', PEY_CODI_URL . 'assets/css/pey-codi.css', array(), PEY_CODI_VERSION );
		return array( 'pey-codi-blocks' );
	}

	/**
	 * Datos para el JavaScript (se leen con getSetting('pey_codi_data')).
	 *
	 * @return array
	 */
	public function get_payment_method_data() {
		return array(
			'title'       => $this->settings['title'] ?? __( 'Paga con CoDi', 'pey-codi-woocommerce' ),
			'description' => $this->settings['description'] ?? '',
			'icon'        => PEY_CODI_URL . 'assets/img/codi-icon.svg',
			'next'        => __( 'Después de confirmar eliges: solicitud al celular o código QR.', 'pey-codi-woocommerce' ),
			'supports'    => array( 'products' ),
		);
	}
}
