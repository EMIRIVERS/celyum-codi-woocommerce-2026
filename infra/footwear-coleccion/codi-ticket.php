<?php
defined('ABSPATH') || exit;
?>
<style>
.cf-printer{width:min(100%,360px);margin:32px auto;position:relative}
.cf-printer__slot{height:26px;border:1px solid #756e66;border-radius:9px;background:linear-gradient(#f5f4ef,#ccc9c3 20%,#9c9993 49%,#dedbd5 65%,#aaa7a0);box-shadow:0 3px 5px #30241924;position:relative}
.cf-printer__slot::after{content:"";position:absolute;inset:10px 12px 5px;border-radius:4px;background:#201d1a;box-shadow:inset 0 2px 3px black}
.cf-printer__feed{position:relative;margin:-10px 16px 0;overflow:hidden;padding:0 3px 8px;filter:drop-shadow(0 3px 2px #36291826)}
.cf-printer__paper{background:#fffef7;color:#262420;padding:24px clamp(14px,4vw,24px) 32px;font:14px/1.5 ui-monospace,Consolas,monospace;overflow-wrap:anywhere;position:relative}
.cf-printer__paper:after{content:"";position:absolute;inset:auto 0 -5px;height:6px;background:linear-gradient(135deg,#fffef7 25%,transparent 25%) -4px 0/8px 8px,linear-gradient(225deg,#fffef7 25%,transparent 25%) -4px 0/8px 8px}
.cf-printer__paper strong,.cf-printer__paper small{display:block}
.cf-printer__paper small{font-size:13px;color:#524c46}
.cf-printer__brand{font:700 22px/1.1 "Celyum Inter Tight",sans-serif;letter-spacing:-.045em}
.cf-printer__list{margin:18px 0!important;padding:14px 0!important;border-block:1px dashed #a29c91;list-style:none!important}
.cf-printer__list li+li{margin-top:10px}
.cf-printer__total{display:flex;justify-content:space-between;gap:12px;align-items:baseline;flex-wrap:wrap}
.cf-printer__stamp{display:inline-block;margin-top:18px;color:#27583d;font-weight:700;letter-spacing:.08em}
@media(prefers-reduced-motion:no-preference){.cf-printer.is-printing .cf-printer__paper{animation:cf-paper-feed 1.45s steps(36,end) both}}
@keyframes cf-paper-feed{from{transform:translateY(-103%)}to{transform:translateY(0)}}
</style>
<div class="cf-printer" data-order="<?php echo esc_attr($order->get_id()); ?>">
  <div class="cf-printer__slot" aria-hidden="true"></div>
  <div class="cf-printer__feed"><section class="cf-printer__paper" aria-label="Ticket de compra">
    <strong class="cf-printer__brand">Celyum Footwear</strong>
    <small>Pedido #<?php echo esc_html($order->get_order_number()); ?></small>
    <ul class="cf-printer__list">
      <?php foreach ($order->get_items() as $item) : ?>
        <li><strong><?php echo esc_html($item->get_name()); ?></strong>
        <?php foreach ($item->get_formatted_meta_data('', true) as $meta) :
            if (stripos($meta->key, 'talla') === false && stripos($meta->display_key, 'talla') === false) continue; ?>
            <small><?php echo esc_html($meta->display_key . ' · ' . trim(wp_strip_all_tags($meta->display_value))); ?></small>
        <?php endforeach; ?>
        <?php if ($item->get_quantity() > 1) : ?><small>Cantidad · <?php echo esc_html($item->get_quantity()); ?></small><?php endif; ?></li>
      <?php endforeach; ?>
    </ul>
    <div class="cf-printer__total"><span>Total pagado</span><strong><?php echo wp_kses_post(wc_price($order->get_total(), ['currency' => $order->get_currency()])); ?> <?php echo esc_html($order->get_currency()); ?></strong></div>
    <span class="cf-printer__stamp">PAGADO · CoDi</span>
  </section></div>
</div>
<script>
(() => {
  const printer = document.currentScript.previousElementSibling;
  const key = 'cf-ticket-printed-' + printer.dataset.order;
  try {
    if (sessionStorage.getItem(key)) return;
    sessionStorage.setItem(key, '1');
  } catch {}
  printer.classList.add('is-printing');
})();
</script>
