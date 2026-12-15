<?php
defined('ABSPATH') || exit;
$id = $order->get_id();
do_action('woocommerce_before_thankyou', $id);
?>
<style>
body:has(.cf-receipt) :is(.entry-header,.storefront-breadcrumb){display:none}
.cf-receipt{width:min(100%,36rem);margin:clamp(24px,6vh,72px) auto;color:#211e1b}
.cf-receipt .pey-codi{margin:0 auto;width:100%;box-sizing:border-box}
.cf-receipt h1{font-size:clamp(34px,5vw,52px);letter-spacing:-.045em;line-height:1.06}
.cf-receipt details{border-block:1px solid #c8bfb5;margin:24px 0}
.cf-receipt summary{cursor:pointer;padding:16px 0;font-weight:600}
.cf-receipt .pey-codi__heading{margin:0}
</style>
<div class="cf-receipt">
<?php if ($order->is_paid() && ($order->get_meta('_pey_codi_transaction_id') || $order->get_meta('_pey_codi_num_ref'))) : ?>
    <h1>Pedido recibido</h1>
    <?php include __DIR__ . '/codi-ticket.php'; ?>
    <details><summary>Ver detalles del pedido</summary>
        <?php do_action('woocommerce_thankyou', $id); ?>
    </details>
<?php elseif ($order->is_paid()) : ?>
    <h1>Verificando el pago con CoDi</h1>
    <p>Tu ticket estará disponible al conciliar la confirmación bancaria con este pedido.</p>
<?php elseif ($order->has_status(array('cancelled', 'refunded', 'failed'))) : ?>
    <h1><?php echo esc_html($order->has_status('failed') ? 'Pago rechazado' : wc_get_order_status_name($order->get_status())); ?></h1>
    <?php if ($order->needs_payment()) : ?>
        <a class="button" href="<?php echo esc_url($order->get_checkout_payment_url()); ?>">Volver a intentar el pago</a>
    <?php else : ?>
        <a href="<?php echo esc_url(home_url('/')); ?>">Volver a la colección</a>
    <?php endif; ?>
<?php else : ?>
    <link rel="stylesheet" href="<?php echo esc_url(plugins_url('codi-qr.css', __FILE__) . '?v=' . filemtime(__DIR__ . '/codi-qr.css')); ?>">
    <h1 class="screen-reader-text">Pagar con CoDi</h1>
    <?php do_action('woocommerce_thankyou_' . $order->get_payment_method(), $id); ?>
<?php endif; ?>
</div>
