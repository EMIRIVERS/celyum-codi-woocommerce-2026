<?php
/**
 * Limpieza al desinstalar: elimina los ajustes del método de pago.
 *
 * @package PeyCoDi
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'woocommerce_pey_codi_settings' );
