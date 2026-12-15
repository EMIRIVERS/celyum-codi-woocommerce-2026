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
  const tau = 2*Math.PI;
  const clamp = x => Math.min(1,Math.max(0,x));
  const ease = x => 1-(1-clamp(x))**3;
  const mix = (a,b,t) => a+(b-a)*t;
  function luz(x,y,r,color) {
    const g = ctx.createRadialGradient(x,y,0,x,y,r);
    g.addColorStop(0,color);
    g.addColorStop(1,"transparent");
    ctx.fillStyle=g;
    ctx.fillRect(x-r,y-r,r*2,r*2);
  }
  function arco(r,inicio,fin,color,ancho) {
    ctx.beginPath();
    ctx.arc(0,0,r,inicio,fin);
    ctx.lineWidth=ancho;
    ctx.strokeStyle=color;
    ctx.stroke();
  }
  // Una nube determinista en perspectiva. Los puntos cercanos dejan una estela más larga.
  let seed = 8923;
  const azar = () => (seed=seed*16807%2147483647)/2147483647;
  const puntos = Array.from({length:w<600?210:340},()=>({
    a:azar()*tau, z:azar(), r:48+azar()*132, retardo:azar()*.23,
    color:["#5ffbd6","#adfaff","#fcffff","#76a4ff","#5deadd"][Math.floor(azar()*5)]
  }));
  function pintar(t) {
    ctx.globalAlpha=1;
    ctx.fillStyle="#030b14";
    ctx.fillRect(-w/u,-h/u,2*w/u,2*h/u);
    ctx.globalCompositeOperation="lighter";
    luz(0,0,340,"#00333e");
    luz(0,0,140,"#00605c");
    ctx.lineCap="round";
    const salida = ease((t-.24)/.88);
    for (const p of puntos) {
      const f = clamp((t-p.retardo)/1.4);
      const avance = ease((f-.105)/.86);
      const z = 2.6 - avance*(1.17+p.z*1.32);
      const a = p.a + (1-avance)*.76 + t*.055;
      const r = p.r/z;
      const x = Math.cos(a)*r, y = Math.sin(a)*r;
      const largo = 1+Math.min(.37, .042/z * Math.sin(avance*Math.PI)*3);
      const libre = clamp((Math.abs(y-116)-30)/34 + clamp((Math.abs(x)-118)/22));
      ctx.globalAlpha=(.06+.94*libre)*clamp(f*10)*(.23+.77*p.z)*(1-.72*clamp((t-1)/.68));
      ctx.strokeStyle=p.color;
      ctx.lineWidth=Math.min(4,(.34+p.z*.66)/z);
      ctx.beginPath();
      ctx.moveTo(x,y);
      ctx.lineTo(x*largo+.01,y*largo);
      ctx.stroke();
      if(p.z>.86) luz(x,y,5/z,"#14798488");
    }
    ctx.globalAlpha=1;
    const brillo = Math.exp(-(((t-.53)/.16)**2));
    ctx.save();
    ctx.scale(1,.035);
    luz(0,0,180,"rgba(91,255,225,"+brillo*.72+")");
    ctx.restore();
    ctx.save();
    ctx.scale(1,.38);
    ctx.rotate(t*.4);
    for(let i=0;i<3;i++) {
      const a=i*2.1+t*2.25;
      arco(54+salida*82+i*8,a,a+1.5,"#36ead93b",1);
      luz(Math.cos(a+1.5)*(136+i*8),Math.sin(a+1.5)*(136+i*8),7,"#88fff9");
    }
    ctx.restore();
    ctx.globalAlpha=(1-salida)*.65;
    arco(49+salida*142,0,tau,"#88fff9",1);
    ctx.globalAlpha=1;
    ctx.globalCompositeOperation="source-over";
    const k=ease((t-.05)/.54);
    ctx.save();
    ctx.scale(.55+.45*k,.55+.45*k);
    const disco=ctx.createLinearGradient(-32,-56,36,60);
    disco.addColorStop(0,"#3eaea5");disco.addColorStop(.33,"#0b444d");disco.addColorStop(.78,"#072633");disco.addColorStop(1,"#167c75");
    ctx.fillStyle=disco;
    ctx.beginPath();ctx.arc(0,0,56,0,tau);ctx.fill();
    arco(55,0,tau,"#a3ffef55",1);
    ctx.shadowColor="#29ffcf";ctx.shadowBlur=12*dpr;
    arco(55,-Math.PI/2,-Math.PI/2+tau*k,"#7cffe1",2.3);
    ctx.lineJoin="round";
    const trazo = ease((t-.36)/.46);
    if(trazo>0){
      ctx.strokeStyle="#efffff";ctx.lineWidth=6;
      ctx.beginPath();ctx.moveTo(-22,0);
      ctx.lineTo(mix(-22,-6,clamp(trazo*3)),16*clamp(trazo*3));
      if(trazo>1/3)ctx.lineTo(mix(-6,24,(trazo*3-1)/2),mix(16,-15,(trazo*3-1)/2));
      ctx.stroke();
    }
    ctx.restore();
    const texto=ease((t-.49)/.34);
    ctx.globalAlpha=texto;
    ctx.textAlign="center";
    ctx.fillStyle="#f4ffff";
    ctx.font="600 25px Montserrat, system-ui, sans-serif";
    ctx.shadowColor="#03111b";ctx.shadowBlur=12;
    ctx.fillText(plural?"Pagos confirmados":"Pago confirmado",0,113+10*(1-texto),328);
    ctx.font="500 15px Montserrat, system-ui, sans-serif";
    ctx.fillStyle="#a1e6de";
    ctx.fillText("CoDi  ·  pey",0,142+10*(1-texto));
    ctx.shadowBlur=0;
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
