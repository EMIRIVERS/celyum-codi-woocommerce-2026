<?php
/**
 * Plugin Name:       Paga con CoDi (pey) para WooCommerce
 * Plugin URI:        https://celyum.com
 * Description:       Acepta pagos CoDi en tu tienda WooCommerce con el API de pey: solicitud push al celular, código QR y enlace de pago.
 * Version:           1.1.0
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * Author:            Celyum
 * Author URI:        https://celyum.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       pey-codi-woocommerce
 * Domain Path:       /languages
 * WC requires at least: 8.0
 * WC tested up to:   9.4
 *
 * @package PeyCoDi
 */

defined( 'ABSPATH' ) || exit;

define( 'PEY_CODI_VERSION', '1.1.0' );
define( 'PEY_CODI_FILE', __FILE__ );
define( 'PEY_CODI_DIR', plugin_dir_path( __FILE__ ) );
define( 'PEY_CODI_URL', plugin_dir_url( __FILE__ ) );
define( 'PEY_CODI_GATEWAY_ID', 'pey_codi' );

// Compatibilidad declarada con HPOS (tablas de pedidos personalizadas) y con el checkout de Bloques.
add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', PEY_CODI_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', PEY_CODI_FILE, true );
		}
	}
);

add_action( 'plugins_loaded', 'pey_codi_init', 11 );

// Checkout de Bloques: el gancho se registra en la carga del archivo porque WooCommerce Blocks
// lo dispara en plugins_loaded, antes de que corra pey_codi_init().
add_action(
	'woocommerce_blocks_loaded',
	static function () {
		if ( class_exists( '\Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType' ) ) {
			require_once PEY_CODI_DIR . 'includes/class-pey-codi-blocks.php';
			add_action(
				'woocommerce_blocks_payment_method_type_registration',
				static function ( $registry ) {
					$registry->register( new Pey_CoDi_Blocks() );
				}
			);
		}
	}
);

/**
 * Arranca el plugin cuando WooCommerce está activo.
 */
function pey_codi_init() {
	load_plugin_textdomain( 'pey-codi-woocommerce', false, dirname( plugin_basename( PEY_CODI_FILE ) ) . '/languages' );

	if ( ! class_exists( 'WooCommerce' ) || ! class_exists( 'WC_Payment_Gateway' ) ) {
		add_action(
			'admin_notices',
			static function () {
				if ( current_user_can( 'activate_plugins' ) ) {
					echo '<div class="notice notice-error"><p>' . esc_html__( 'Paga con CoDi (pey) requiere que WooCommerce esté instalado y activo.', 'pey-codi-woocommerce' ) . '</p></div>';
				}
			}
		);
		return;
	}

	require_once PEY_CODI_DIR . 'includes/class-pey-codi-backend.php';
	require_once PEY_CODI_DIR . 'includes/class-pey-codi-orders.php';
	require_once PEY_CODI_DIR . 'includes/class-pey-codi-gateway.php';
	require_once PEY_CODI_DIR . 'includes/class-pey-codi-rest.php';

	add_filter(
		'woocommerce_payment_gateways',
		static function ( $gateways ) {
			$gateways[] = 'Pey_CoDi_Gateway';
			return $gateways;
		}
	);

	Pey_CoDi_REST::init();

	add_action( 'woocommerce_admin_order_data_after_billing_address', array( 'Pey_CoDi_Orders', 'render_admin_panel' ) );

	// La prueba de conexión de la pantalla de ajustes (admin-ajax no instancia las pasarelas por sí solo).
	add_action(
		'wp_ajax_pey_codi_test_connection',
		static function () {
			( new Pey_CoDi_Gateway() )->ajax_test_connection();
		}
	);

	add_filter(
		'plugin_action_links_' . plugin_basename( PEY_CODI_FILE ),
		static function ( $links ) {
			$url = admin_url( 'admin.php?page=wc-settings&tab=checkout&section=' . PEY_CODI_GATEWAY_ID );
			array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Ajustes', 'pey-codi-woocommerce' ) . '</a>' );
			return $links;
		}
	);
}
