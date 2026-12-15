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

.sello-codi { display:block; flex:none; color:inherit }
@media (prefers-reduced-motion:no-preference) {
  .sello-codi path { stroke-dasharray:72; animation:codi-trazo .8s ease-in-out both }
  @keyframes codi-trazo { 0% {stroke-dashoffset:72} 36% {stroke-dashoffset:49} 100% {stroke-dashoffset:0} }
  @keyframes codi-entra { from { opacity:0; transform:translateY(7px) } to { opacity:1;transform:none } }
}

@media (prefers-reduced-motion:no-preference) {
  @keyframes codi-espera { 0%,100% {opacity:.4;transform:scale(.8)} 50% {opacity:1;transform:scale(1)} }
  .cf-receipt #pey-codi-panel[data-method="qr"] .pey-codi__hint:not(.is-offline)::before { animation:codi-espera 1.8s ease-in-out infinite }
}
.cf-receipt #pey-codi-panel[data-method="qr"] .pey-codi__hint:not(.is-offline)::before { content:""; display:inline-block; width:7px; height:7px; margin-right:8px; border-radius:50%; background:currentColor; vertical-align:.12em }

.cf-pagado{text-align:center}
.cf-pagado svg{margin:0 auto 12px}
.cf-pagado p{font-size:15px;color:#211e1b;font-weight:600;margin:0}
.cf-pagado h1{margin:8px 0 0}
@media(prefers-reduced-motion:no-preference){
  .cf-pagado h1{animation:codi-entra .38s .24s ease-out both}
  .cf-receipt .cf-printer.is-printing .cf-printer__paper{animation-delay:.53s}
}
.cf-receipt #pey-codi-panel[data-state="paid"] .pey-codi__check circle,
.cf-receipt #pey-codi-panel[data-state="paid"] .pey-codi__seal::before{display:none}
.cf-receipt #pey-codi-panel[data-state="paid"] .pey-codi__check,
.cf-receipt #pey-codi-panel[data-state="paid"] .pey-codi__amount{color:var(--pey-text)}
.cf-receipt #pey-codi-panel[data-state="paid"] .pey-codi__check{animation:none;stroke:currentColor;filter:none;border-radius:0}
.cf-receipt #pey-codi-panel[data-state="paid"]::before{display:none}
</style>
<div class="cf-receipt">
<?php if ($order->is_paid() && ($order->get_meta('_pey_codi_transaction_id') || $order->get_meta('_pey_codi_num_ref'))) : ?>
    <div class="cf-pagado"><svg class="sello-codi" aria-hidden="true" viewBox="0 0 64 64" width="64" height="64" fill="none">
  <path d="M7 31 L24 48 L57 14" stroke="currentColor" stroke-width="4.5" stroke-linecap="round" stroke-linejoin="round"/>
</svg><p role="status">Pago confirmado con CoDi</p><h1>Pedido recibido</h1></div>
    <?php include __DIR__ . '/codi-ticket.php'; ?>
    <script>
    (() => {
/** Solo para un pago ya confirmado. El recibo permanece disponible sin canvas. */
function celebrarCoDi(clave, plural = false) {
  const quieto = window.matchMedia("(prefers-reduced-motion: reduce)");
  if (quieto.matches || document.hidden || document.querySelector("canvas[data-codi-fx]")) return;
  const id = clave && "codi-fx:" + clave;
  try { if (id && sessionStorage.getItem(id)) return; } catch {}
  const canvas = document.createElement("canvas");
  const ctx = canvas.getContext("2d");
  if (!ctx) return;
  const w = innerWidth, h = innerHeight;
  const dpr = Math.min(devicePixelRatio || 1, 2, Math.sqrt(2200000 / (w*h)));
  canvas.width = w*dpr;
  canvas.height = h*dpr;
  canvas.dataset.codiFx = "";
  canvas.setAttribute("aria-hidden", "true");
  canvas.style.cssText = "position:fixed;inset:0;width:100%;height:100%;z-index:2147483646;pointer-events:auto;opacity:0";
  ctx.scale(dpr,dpr);
  ctx.translate(w/2,h*.44);
  const u = Math.min(w/375,h/590,1.45);
  ctx.scale(u,u);
  const clamp = x => Math.min(1,Math.max(0,x));
  const ease = x => 1-(1-clamp(x))**3;
  function dibujarPalomita(ctx, t) {
    const suave = x => { const p=Math.max(0,Math.min(1,x)); return p*p*(3-2*p); };
    const corto = suave((t-.055)/.28);
    const largo = suave((t-.315)/.49);
    if (!corto) return;
    ctx.save();
    ctx.lineCap="round";
    ctx.strokeStyle="#faf9f6";
    // El grosor aumenta al doblar la esquina y se afina al levantar el trazo.
    let x=-52, y=-2;
    for (let i=1; i<=100; i++) {
      const p=i<=32 ? Math.min(i/32,corto) : Math.min((i-32)/68,largo);
      const px=i<=32 ? -52+36*p : -16+73*p;
      const py=i<=32 ? -2+36*p : 34-77*p;
      ctx.lineWidth=i<=32 ? 7+4*p : 11-6*p*p;
      ctx.beginPath();
      ctx.moveTo(x,y);
      ctx.lineTo(px,py);
      ctx.stroke();
      x=px; y=py;
      if (i<=32 ? p===corto && !largo : p===largo) break;
    }
    ctx.restore();
  }
  // Logotipo vectorial de pey.mx/pey-white.svg, con su viewBox original.
  const logoPey = [
    new Path2D("M365.504 599.659C365.498 600.22 366.23 600.441 366.534 599.97C374.958 586.913 386.777 570.054 401.095 562.231C416.017 554.077 433.484 550 453.493 550C476.895 550 498.092 555.946 517.084 567.837C536.077 579.728 551 596.715 561.852 618.798C573.044 640.881 578.64 666.532 578.64 695.75C578.64 724.968 573.044 750.788 561.852 773.212C551 795.295 536.077 812.452 517.084 824.683C498.092 836.574 476.895 842.519 453.493 842.519C433.823 842.519 416.356 838.442 401.095 830.288C386.773 822.463 375.42 812.448 367.033 800.242C366.72 799.785 365.992 800.005 365.992 800.559V971.211C365.992 972.751 364.728 974 363.186 974C316.945 974 279 936.533 279 890.316V556.866C279 555.326 280.25 554.077 281.791 554.077H301.327C323.826 554.077 354.931 571.089 364.595 593.919C365.272 595.518 365.53 597.255 365.512 598.992L365.504 599.659ZM490.122 695.75C490.122 674.006 484.017 657.019 471.808 644.788C459.937 632.218 445.184 625.933 427.548 625.933C410.252 625.933 395.499 632.218 383.289 644.788C371.419 657.359 365.484 674.516 365.484 696.26C365.484 718.003 371.419 735.16 383.289 747.731C395.499 760.301 410.252 766.587 427.548 766.587C444.845 766.587 459.598 760.301 471.808 747.731C484.017 734.821 490.122 717.494 490.122 695.75Z"),
    new Path2D("M889.398 691.673C889.398 706.228 876.881 717.154 862.319 717.154H691.597C691.272 717.154 691.016 717.433 691.043 717.757C692.48 735.13 698.06 748.519 707.783 757.923C717.957 767.096 730.336 771.683 744.92 771.683C765.981 771.683 780.816 763.046 789.424 745.773C789.909 744.799 790.893 744.163 791.982 744.163H879.197C881.017 744.163 882.35 745.877 881.854 747.627C876.946 764.933 868.608 780.596 856.84 794.615C844.63 809.564 829.199 821.285 810.546 829.779C791.892 838.272 771.035 842.519 747.972 842.519C720.162 842.519 695.404 836.574 673.698 824.683C651.992 812.792 635.035 795.805 622.825 773.721C610.616 751.638 604.511 725.817 604.511 696.26C604.511 666.702 610.446 640.881 622.317 618.798C634.526 596.715 651.484 579.728 673.189 567.837C694.895 555.946 719.823 550 747.972 550C775.444 550 799.862 555.776 821.229 567.327C842.595 578.878 859.214 595.356 871.084 616.76C883.294 638.163 889.398 663.135 889.398 691.673ZM797.58 668.74C799.122 668.74 800.378 667.491 800.311 665.952C799.71 652.306 794.643 641.344 785.109 633.067C774.935 624.234 762.217 619.817 746.955 619.817C732.371 619.817 719.992 624.064 709.818 632.558C700.664 640.462 694.742 651.457 692.051 665.541C691.731 667.218 693.042 668.74 694.75 668.74H797.58Z"),
    new Path2D("M1217.21 554.077C1219.21 554.077 1220.56 556.116 1219.78 557.956L1065.02 922.494C1051.89 953.411 1021.54 973.49 987.941 973.49H954.077C952.052 973.49 950.701 971.403 951.531 969.557L1014.78 828.981C1014.84 828.84 1014.84 828.679 1014.78 828.536L901.025 557.947C900.252 556.109 901.603 554.077 903.598 554.077H938.203C973.271 554.077 1004.62 575.92 1016.76 608.805L1061.66 730.508C1061.84 730.995 1062.53 730.994 1062.71 730.507L1107.2 609.003C1119.28 576.015 1150.68 554.077 1185.83 554.077H1217.21Z"),
  ];
  function pintar(t) {
    ctx.globalAlpha=1;
    ctx.fillStyle="#090909";
    ctx.fillRect(-w/u,-h/u,2*w/u,2*h/u);
    dibujarPalomita(ctx,t);
    const texto=ease((t-.61)/.36);
    ctx.globalAlpha=texto;
    ctx.textAlign="center";
    ctx.fillStyle="#faf9f6";
    ctx.font="600 25px Montserrat, system-ui, sans-serif";
    ctx.fillText(plural?"Pagos confirmados":"Pago confirmado",0,96+10*(1-texto),328);
    ctx.font="500 15px Montserrat, system-ui, sans-serif";
    ctx.fillStyle="#c7c6c4";
    ctx.save();
    ctx.translate(0,130+10*(1-texto));
    const leyenda="CoDi con";
    const ancho=ctx.measureText(leyenda).width;
    const marca=54;
    const inicioMarca=(ancho+9-marca)/2;
    ctx.textAlign="left";
    ctx.fillText(leyenda,-(ancho+9+marca)/2,0);
    ctx.translate(inicioMarca,-14);
    ctx.scale(marca/941,marca/941);
    ctx.translate(-279,-550);
    ctx.fillStyle="#ffffff";
    for(const parte of logoPey) ctx.fill(parte);
    ctx.restore();
    canvas.style.opacity=String(clamp(t/.14)*clamp((1.98-t)/.39));
  }
  let frame, inicio;
  const fin = () => {
    cancelAnimationFrame(frame);
    clearTimeout(limite);
    canvas.remove();
    for (const evento of eventos) window.removeEventListener(evento,fin);
    quieto.removeEventListener("change",fin);
  };
  function animar(ahora) {
    if(inicio===undefined) {
      inicio=ahora;
      try { if(id) sessionStorage.setItem(id,"1"); } catch {}
    }
    const t=(ahora-inicio)/1000;
    if(t>=1.98){fin();return;}
    pintar(t);
    frame=requestAnimationFrame(animar);
  }
  const eventos=["pointerdown","keydown","wheel","pagehide","orientationchange"];
  for(const evento of eventos) window.addEventListener(evento,fin,{passive:true});
  quieto.addEventListener("change",fin);
  const limite=setTimeout(fin,2400);
  document.body.appendChild(canvas);
  frame=requestAnimationFrame(animar);
  return fin;
}

      const ticket = document.querySelector(".cf-receipt .cf-printer.is-printing");
      if (ticket) {
        celebrarCoDi(ticket.dataset.order);
        if (document.querySelector("canvas[data-codi-fx]")) {
          ticket.querySelector(".cf-printer__paper").style.animationDelay = "1.78s";
        }
      }
    })();
    </script>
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
