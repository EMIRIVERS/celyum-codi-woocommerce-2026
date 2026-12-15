<?php
/**
 * Lógica de pedidos: validación de la llave y cierre del pago.
 *
 * @package PeyCoDi
 */

defined( 'ABSPATH' ) || exit;

/**
 * Operaciones sobre pedidos (compatibles con HPOS: solo API de WC_Order).
 */
class Pey_CoDi_Orders {

	const META_IDS   = '_pey_codi_payment_ids';
	const META_ALERT = '_pey_codi_amount_alert';

	/**
	 * Obtiene el pedido si la llave es válida y es de esta pasarela.
	 *
	 * @param int    $order_id ID del pedido.
	 * @param string $key      Llave del pedido (order_key).
	 * @return WC_Order|null
	 */
	public static function get_order_by_key( $order_id, $key ) {
		$order = wc_get_order( absint( $order_id ) );
		if ( ! $order || ! $key || ! hash_equals( (string) $order->get_order_key(), (string) $key ) ) {
			return null;
		}
		if ( PEY_CODI_GATEWAY_ID !== $order->get_payment_method() ) {
			return null;
		}
		return $order;
	}

	/**
	 * Cobros creados para el pedido.
	 *
	 * @param WC_Order $order Pedido.
	 * @return string[]
	 */
	public static function payment_ids( $order ) {
		$ids = $order->get_meta( self::META_IDS, true );
		return is_array( $ids ) ? $ids : array();
	}

	/**
	 * Registra un cobro nuevo en el pedido.
	 *
	 * @param WC_Order $order      Pedido.
	 * @param string   $payment_id ID del cobro.
	 * @param string   $method     push|qr|link.
	 */
	public static function add_payment( $order, $payment_id, $method ) {
		$ids   = self::payment_ids( $order );
		$ids[] = $payment_id;
		$order->update_meta_data( self::META_IDS, array_values( array_unique( $ids ) ) );
		$order->update_meta_data( '_pey_codi_last_payment_id', $payment_id );
		$labels = array(
			'push' => __( 'solicitud al celular', 'pey-codi-woocommerce' ),
			'qr'   => __( 'código QR', 'pey-codi-woocommerce' ),
			'link' => __( 'enlace de pago', 'pey-codi-woocommerce' ),
		);
		/* translators: 1: forma de pago (solicitud al celular, código QR o enlace) 2: ID del cobro */
		$order->add_order_note( sprintf( __( 'Cobro CoDi creado: %1$s. ID del cobro: %2$s.', 'pey-codi-woocommerce' ), $labels[ $method ] ?? $method, $payment_id ) );
		$order->save();
	}

	/**
	 * Marca el pedido como pagado si el aviso es legítimo y coincide con el pedido.
	 *
	 * @param WC_Order $order Pedido.
	 * @param array    $data  paymentId, amount, transactionId, numRef.
	 * @return true|WP_Error
	 */
	public static function complete( $order, array $data ) {
		$payment_id = isset( $data['paymentId'] ) ? (string) $data['paymentId'] : '';
		if ( '' === $payment_id || ! in_array( $payment_id, self::payment_ids( $order ), true ) ) {
			return new WP_Error( 'pey_codi_unknown_payment', 'unknown payment', array( 'status' => 409 ) );
		}
		$expected = wc_format_decimal( $order->get_total(), 2 );
		$received = isset( $data['amount'] ) ? wc_format_decimal( $data['amount'], 2 ) : '';
		if ( $expected !== $received ) {
			/* translators: 1: monto recibido 2: monto del pedido */
			$order->add_order_note( sprintf( __( 'Aviso de pago CoDi ignorado: llegó por %1$s y el pedido es de %2$s. Revísalo en el portal de pey.', 'pey-codi-woocommerce' ), wc_price( (float) $received, array( 'currency' => $order->get_currency() ) ), wc_price( (float) $expected, array( 'currency' => $order->get_currency() ) ) ) );
			$order->update_meta_data( self::META_ALERT, $received );
			$order->save();
			return new WP_Error( 'pey_codi_amount', 'amount mismatch', array( 'status' => 409 ) );
		}
		if ( $order->is_paid() ) {
			return true;
		}
		$tx = isset( $data['transactionId'] ) ? sanitize_text_field( (string) $data['transactionId'] ) : '';
		$nr = isset( $data['numRef'] ) ? sanitize_text_field( (string) $data['numRef'] ) : '';
		$order->delete_meta_data( self::META_ALERT );
		$order->update_meta_data( '_pey_codi_transaction_id', $tx );
		$order->update_meta_data( '_pey_codi_num_ref', $nr );
		/* translators: 1: ID de la transacción de pey 2: número de referencia */
		$order->add_order_note( sprintf( __( 'Pago CoDi confirmado por pey. Transacción: %1$s. Referencia: %2$s.', 'pey-codi-woocommerce' ), $tx, $nr ) );
		$order->payment_complete( $tx );
		return true;
	}

	/**
	 * Bloque «Pago CoDi» en la pantalla del pedido (administrador).
	 *
	 * @param WC_Order $order Pedido.
	 */
	public static function render_admin_panel( $order ) {
		if ( ! $order instanceof WC_Order || PEY_CODI_GATEWAY_ID !== $order->get_payment_method() ) {
			return;
		}
		echo '<div class="pey-codi-order"><h3>' . esc_html__( 'Pago CoDi', 'pey-codi-woocommerce' ) . '</h3>';
		if ( ! current_user_can( 'edit_shop_orders' ) ) {
			echo '<p>' . esc_html__( 'No tienes permiso para ver este pago.', 'pey-codi-woocommerce' ) . '</p></div>';
			return;
		}
		$tx    = (string) $order->get_meta( '_pey_codi_transaction_id', true );
		$nr    = (string) $order->get_meta( '_pey_codi_num_ref', true );
		$alert = (string) $order->get_meta( self::META_ALERT, true );
		$ids   = self::payment_ids( $order );
		if ( $order->is_paid() ) {
			$badge = array( 'completed', '', __( 'Pagado', 'pey-codi-woocommerce' ) );
		} elseif ( '' !== $alert ) {
			$badge = array( 'failed', 'is-error', __( 'Monto distinto', 'pey-codi-woocommerce' ) );
		} elseif ( $ids ) {
			$badge = array( 'on-hold', '', __( 'Pendiente', 'pey-codi-woocommerce' ) );
		} else {
			$badge = array( 'pending', '', __( 'Sin cobro', 'pey-codi-woocommerce' ) );
		}
		echo '<p><strong>' . esc_html__( 'Estado', 'pey-codi-woocommerce' ) . '</strong> ';
		echo '<mark class="order-status status-' . esc_attr( $badge[0] ) . ' pey-codi-order__badge ' . esc_attr( $badge[1] ) . '"><span>' . esc_html( $badge[2] ) . '</span></mark></p>';
		if ( '' !== $alert && ! $order->is_paid() ) {
			echo '<p><strong>' . esc_html__( 'Recibido', 'pey-codi-woocommerce' ) . '</strong> ' . wp_kses_post( wc_price( (float) $alert, array( 'currency' => $order->get_currency() ) ) ) . '</p>';
		}
		if ( $tx ) {
			echo '<p><strong>' . esc_html__( 'Transacción', 'pey-codi-woocommerce' ) . '</strong> <code>' . esc_html( $tx ) . '</code></p>';
		}
		if ( $nr ) {
			echo '<p><strong>' . esc_html__( 'Referencia', 'pey-codi-woocommerce' ) . '</strong> <code>' . esc_html( $nr ) . '</code></p>';
		}
		if ( $ids ) {
			echo '<p><strong>' . esc_html__( 'Cobros', 'pey-codi-woocommerce' ) . '</strong> <code>' . esc_html( implode( ', ', $ids ) ) . '</code></p>';
		}
		echo '</div>';
	}
}
