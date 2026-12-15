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

.sello-codi { display:block; flex:none; color:#087957 }
@media (prefers-reduced-motion:no-preference) {
  .sello-codi circle:first-child { animation:codi-pulso .88s ease-out both; transform-origin:center }
  .sello-codi circle+circle { stroke-dasharray:146; animation:codi-trazo .48s cubic-bezier(.2,.65,.25,1) both }
  .sello-codi path { stroke-dasharray:33; animation:codi-trazo .32s .29s ease-out both }
  @keyframes codi-trazo { from { stroke-dashoffset:var(--largo,146) } to { stroke-dashoffset:0 } }
  .sello-codi path { --largo:33 }
  @keyframes codi-pulso { 0% { transform:scale(.6); opacity:0 } 55% { transform:scale(1.05);opacity:.2 } 100% { transform:scale(1);opacity:.1 } }
  @keyframes codi-entra { from { opacity:0; transform:translateY(7px) } to { opacity:1;transform:none } }
}

@media (prefers-reduced-motion:no-preference) {
  @keyframes codi-espera { 0%,100% {opacity:.4;transform:scale(.8)} 50% {opacity:1;transform:scale(1)} }
  .cf-receipt #pey-codi-panel[data-method="qr"] .pey-codi__hint:not(.is-offline)::before { animation:codi-espera 1.8s ease-in-out infinite }
}
.cf-receipt #pey-codi-panel[data-method="qr"] .pey-codi__hint:not(.is-offline)::before { content:""; display:inline-block; width:7px; height:7px; margin-right:8px; border-radius:50%; background:currentColor; vertical-align:.12em }

.cf-pagado{text-align:center}
.cf-pagado svg{margin:0 auto 12px}
.cf-pagado p{font-size:15px;color:#145e47;font-weight:600;margin:0}
.cf-pagado h1{margin:8px 0 0}
@media(prefers-reduced-motion:no-preference){
  .cf-pagado h1{animation:codi-entra .38s .24s ease-out both}
  .cf-receipt .cf-printer.is-printing .cf-printer__paper{animation-delay:.53s}
}
</style>
<div class="cf-receipt">
<?php if ($order->is_paid() && ($order->get_meta('_pey_codi_transaction_id') || $order->get_meta('_pey_codi_num_ref'))) : ?>
    <div class="cf-pagado"><svg class="sello-codi" aria-hidden="true" viewBox="0 0 64 64" width="64" height="64" fill="none">
  <circle cx="32" cy="32" r="30" fill="currentColor" opacity=".1"/>
  <circle cx="32" cy="32" r="23" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" transform="rotate(-90 32 32)"/>
  <path d="M21 32l7 7 15-15" stroke="currentColor" stroke-width="3.5" stroke-linecap="round" stroke-linejoin="round"/>
</svg><p role="status">Pago confirmado con CoDi</p><h1>Pedido recibido</h1></div>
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
