(() => {
  const juliette = location.hostname === 'juliette.celyum.com';
  const query = new URLSearchParams(location.search);
  const get = key => { try { return sessionStorage.getItem(key); } catch { return null; } };
  const save = (key,value) => { try { sessionStorage.setItem(key,value); } catch {} };
  if (query.get('recorrido') === '1') save('cf-recorrido','1');
  if (query.get('recorrido') !== '1' && get('cf-recorrido') !== '1') return;

  const host = document.createElement('div');
  host.id = 'celyum-recorrido';
  document.body.append(host);
  const ui = host.attachShadow({mode:'open'});
  ui.innerHTML = `<style>
    :host{position:fixed;inset:0;z-index:2147483000;pointer-events:none;font:500 15px/1.35 system-ui,sans-serif}

    :host{overflow:hidden}:host([hidden]){display:none}
    aside{position:absolute;left:clamp(20px,6vw,96px);right:clamp(20px,6vw,96px);bottom:max(6vh,env(safe-area-inset-bottom));color:#fff;text-shadow:0 2px 15px #0006;z-index:1}
    aside[data-above=true]{bottom:auto;top:max(6vh,env(safe-area-inset-top))}
    p{font-size:clamp(19px,2.4vw,34px);font-weight:520;letter-spacing:-.045em;line-height:1.08;max-width:26ch;text-wrap:balance;margin:0;}
    button{pointer-events:auto;background:transparent;color:#fff;border:0;cursor:pointer;min-height:44px;padding:0;text-decoration:none;text-decoration-color:#ffffff65;text-underline-offset:5px;font:500 13px/1.3 inherit;font-family:inherit;font-size:13px;margin-right:18px}
    i{position:absolute;inset:0;pointer-events:none;background:
      radial-gradient(ellipse var(--rx) var(--ry) at var(--x) var(--y),rgba(255,229,193,.12),rgba(255,225,183,.09) 48%,transparent 100%),
      radial-gradient(ellipse var(--rx) var(--ry) at var(--x) var(--y),transparent 42%,rgba(14,15,17,.08) 66%,rgba(14,15,17,.19) 100%,rgba(14,15,17,.39) 145%)}
    @media(prefers-reduced-motion:no-preference){aside p{animation:cf-reveal .25s ease-out}@keyframes cf-reveal{from{opacity:.45}to{opacity:1}}}

aside{isolation:isolate}

aside::before{content:"";position:absolute;z-index:-1;pointer-events:none;left:-100vw;right:-100vw;bottom:-100vh;top:-78px;background:linear-gradient(to bottom,transparent,#101012ef 76px,#101012fa 95px)}
aside[data-above=true]::before{top:-100vh;bottom:-78px;background:linear-gradient(to top,transparent,#101012ef 76px,#101012fa 95px)}
  
    .volver{display:inline-flex;align-items:center;min-height:44px;pointer-events:auto;color:#fff;font:inherit;font-size:13px;text-underline-offset:5px} @media(max-width:380px){aside button{margin-right:12px;font-size:12px}.volver{font-size:12px}}
    .progreso{display:flex;align-items:center;gap:9px;margin-bottom:8px;font-size:12px;letter-spacing:.025em;color:#e7dfd3}
    .progreso b{display:flex;gap:3px}.progreso em{width:16px;height:2px;background:#ffffff45}.progreso em.activa{background:#e9ceab}
    @media(max-width:700px){aside{left:max(18px,env(safe-area-inset-left));right:max(18px,env(safe-area-inset-right));bottom:max(10px,env(safe-area-inset-bottom))}
    aside[data-above=true]{top:max(12px,env(safe-area-inset-top))}p{font-size:clamp(18px,5vw,22px);line-height:1.18}button{margin-right:20px}}
</style><aside aria-label="Recorrido guiado"><div class="progreso"><b aria-hidden="true"><em></em><em></em><em></em></b><span></span></div><p aria-live="polite"></p><button id="voice"></button><button id="quit">Salir</button><a class="volver" href="https://handoff.celyum.com/#tiendas">Handoff ↗</a></aside><i aria-hidden="true"></i>`;
  const caption=ui.querySelector('p'), arrow=ui.querySelector('i'), sound=ui.querySelector('#voice');
  const audio=new Audio();
  const efecto=new Audio();
  function sonar(nombre){
    if(!voice || host.hidden)return;
    efecto.src='https://handoff.celyum.com/hackaton/sonidos/'+nombre+'.mp3';
    efecto.volume=0.24;
    efecto.play().catch(()=>{});
  }
  let scene='', target=null, frame=0, finish=false, stone=false;
  let voice=get('cf-voz')!=='0', blocked=false;
  const vis = e => !!e && e.getClientRects().length && getComputedStyle(e).visibility !== 'hidden';
  const first = s => [...document.querySelectorAll(s)].find(vis);
  const button = pattern => [...document.querySelectorAll('button')].find(e=>vis(e)&&pattern.test(e.textContent.trim()));
  const isStone = e => e && /^(Blanco Carrara|Negro Marquina|Gris Pietra|Travertino)$/i.test(e.textContent.trim());
  const mediaBase = new URL('.', document.currentScript.src);
  function checkoutCentavo(dialog){
    const action = [...dialog.querySelectorAll('button')].find(b => b.hasAttribute('data-pago-centavo') || b.textContent.trim() === 'Continuar a WooCommerce');
    if (!action) return null;
    const qty = [...dialog.querySelectorAll('[aria-label^="Cantidad:"]')].reduce((n,e)=>n+Number(e.textContent),0);
    const texto = qty===1 ? 'Pagar $0.01 MXN con CoDi' : 'Elige un solo par para pagar $0.01 MXN';
    if(action.textContent !== texto) action.textContent = texto;
    if(action.disabled !== (qty!==1)) action.disabled = qty!==1;
    action.dataset.pagoCentavo = '';
    const form = document.querySelector('#checkout-footwear');
    if(form && !form.elements.namedItem('prueba_centavo')){
      const marca=document.createElement('input');
      marca.type='hidden';marca.name='prueba_centavo';marca.value='1';form.append(marca);
    }
    return action;
  }
  function step(){
    if(juliette){
      const order=button(/^Encargar$/i);
      if(!order)return null;
      const material=[...document.querySelectorAll('main button')].find(isStone);
      return !stone && material ? ['piedra','Elige la piedra de tu Ánfora.',material] : ['encargar','Toca Encargar. En el checkout de Shopify, elige CoDi.',order];
    }
    const panel=first('#pey-codi-panel'), ticket=first('.cf-printer');
    if(panel || ticket){
      const state=panel?.dataset.state;
      if(ticket || state==='paid')return ['pagado','Pago confirmado. Revisa tu ticket.',ticket || panel];
      if(state==='choose'){
        const qr=first('.pey-codi__option:has(input[value="qr"])');
        if(!panel.querySelector('input[value="qr"]:checked') && !finish)return ['metodo','Elige código QR o solicitud al celular.',qr];
        const phone=first('#pey-codi-phone');
        if(phone && phone.value.replace(/\D/g,'').length!==10)return ['telefono','Escribe el celular vinculado a tu banco.',phone];
        return ['solicitud','Revisa el importe y solicita el cobro.',first('.pey-codi__form button[type="submit"]')];
      }
      if(state==='qr'||state==='push')return [state,state==='qr'?'Escanea el QR en tu app bancaria.':'Revisa la solicitud en tu app bancaria.',first('.pey-codi__body')];
      if(state==='error'||state==='expired')return ['reintento','Revisa el aviso antes de volver a intentarlo.',panel.querySelector('button')];
      return null;
    }
    if(location.pathname.includes('/checkout')){
      const missing=[...document.querySelectorAll('.wc-block-checkout input[required],.wc-block-checkout input[aria-required="true"]')].find(e=>vis(e)&&!e.disabled&&!e.validity.valid && e.type!=='checkbox');
      if(missing)return ['datos','Completa los datos del pedido.',missing];
      const pay=first('#payment-method .pey-codi-method');
      if(!pay)return null;
      const selected=first('#payment-method input:checked');
      if(!selected || !selected.value.includes('pey'))return ['codi','Selecciona Paga con CoDi.',pay];
      return ['pedido','Revisa el total. Confirmar crea el pedido pendiente de pago.',first('.wc-block-components-checkout-place-order-button')];
    }
    const dialog=first('dialog[open]');
    if(dialog?.getAttribute('aria-labelledby')==='bolsa-titulo'){
      const action=checkoutCentavo(dialog);
      return action ? ['checkout','Continúa con tu cobro individual de $0.01 MXN.',action] : null;
    }
    if(dialog)return ['checkout','Continúa al checkout desde la bolsa.',button(/^Continuar a WooCommerce/i) || dialog.querySelector('button')];
    const size=first('label:has(input[name="talla"]:not(:disabled))');
    if(size){
      if(!document.querySelector('input[name="talla"]:checked'))return ['talla','Elige tu talla en centímetros.',size.parentElement];
      if(document.querySelector('[role="status"]') && [...document.querySelectorAll('[role="status"]')].some(e=>/agregado a la bolsa/i.test(e.textContent)))return ['bolsa','Abre tu bolsa para revisar el par y la talla.',button(/^Bolsa\s*\(/i)];
      return ['agregar','Agrega el par a tu bolsa.',button(/^Agregar a la bolsa/i)];
    }
    const detail=button(/^Ver par$/i);
    return detail ? ['ver','Toca Ver par para acercarte.',detail] : ['par','Elige un par de la pared.',first('button[aria-label^="01."]')];
  }
  function label(){sound.textContent=voice&&!blocked?'Silenciar':'Escuchar guía';}
  function play(){const id=scene;audio.play().then(()=>{if(scene===id){blocked=false;label()}}).catch(()=>{if(scene===id && voice){blocked=true;label()}});}
  function position(){
    if(!target || !vis(target)){arrow.hidden=true;return;}
    const r=target.getBoundingClientRect();
    arrow.hidden=r.bottom<=0 || r.top>=innerHeight;
    arrow.style.setProperty('--x',(r.left+r.width/2)+'px');
    arrow.style.setProperty('--y',(r.top+r.height/2)+'px');
    arrow.style.setProperty('--rx',Math.max(88,r.width*(scene==="talla"?1.1:.7)+32)+'px');
    arrow.style.setProperty('--ry',Math.max(62,r.height*(scene==="talla"?1.1:.7)+24)+'px');
    const note=ui.querySelector('aside');
    note.dataset.above=String(r.top>innerHeight-r.bottom);
  }
  let tracking = 0;
  function followTransition(){
    cancelAnimationFrame(tracking);
    const end = performance.now() + 1500;
    function tick(){
      if (!host.isConnected || host.hidden) return;
      position();
      if (performance.now() < end) tracking = requestAnimationFrame(tick);
    }
    tracking = requestAnimationFrame(tick);
  }
  function update(){
    frame=0;
    const dialog=first('dialog[open]');
    if(host.parentNode!==(dialog||document.body))(dialog||document.body).append(host);
    const next=step();
    if (document.activeElement?.matches('.wc-block-checkout input:not([type=radio]):not([type=checkbox]),.wc-block-checkout textarea')) {
      host.hidden=true;audio.pause();scene='';return;
    }
    host.hidden=!next || !next[2];
    if(host.hidden){target?.removeAttribute('data-cf-lit');scene='';audio.pause();return;}
    const changed=target!==next[2];
    if(changed)target?.removeAttribute('data-cf-lit');
    target=next[2];
    target.setAttribute('data-cf-lit','');
    if(changed){
      followTransition();
      const r=target.getBoundingClientRect();
      if(r.top>=innerHeight || r.bottom<=0)target.scrollIntoView({block:'center',behavior:'instant'});
    }
    position();
    if(scene===next[0])return;
    scene=next[0];caption.textContent=next[1];
    const fase=['practica-qr','practica-fin','qr','pagado'].includes(scene) ? 2 : ['par','ver','talla','agregar'].includes(scene) ? 0 : 1;
    ui.querySelector('.progreso span').textContent=(fase+1)+' de 3 · '+['Par y talla','Bolsa y pago','QR y ticket'][fase];
    ui.querySelectorAll('.progreso em').forEach((el,i)=>el.classList.toggle('activa',i<=fase));
    
    const clip = scene==='par' ? 'footwear-inicio' : 'tienda-'+scene;
    audio.src = 'https://handoff.celyum.com/hackaton/voz/diana-tiendas/'+clip+'.mp3';
    position();
    if(scene==='qr' || scene==='practica-qr')sonar('qr');
    if(scene==='practica-fin')sonar('ticket');
    if(scene==='pagado')sonar(first('.cf-printer') ? 'ticket' : 'confirmado');
    if(voice)play();
  }
  function queue(){if(!frame)frame=requestAnimationFrame(update);}
  function acted(e){
    if(isStone(e.target.closest?.('button')))stone=true;
    if(e.target.closest?.('.pey-codi__option'))finish=true;
    if(e.type==='click' && blocked && voice && e.isTrusted && scene && !e.composedPath().includes(host)){
      const previous=scene;
      queueMicrotask(()=>{update();if(scene===previous && blocked && voice)play();});
    }
    queue();
  }
  sound.onclick=()=>{if(!voice||blocked){voice=true;play();}else{voice=false;audio.pause();efecto.pause();}save('cf-voz',voice?'1':'0');label();};
  const observer=new MutationObserver(queue);
  observer.observe(document.body,{subtree:true,childList:true,characterData:true,attributes:true,attributeFilter:['open','disabled','data-modo','data-state','checked','aria-checked','aria-expanded']});
  const events=['click','input','change','toggle','focusin','focusout'];
  events.forEach(e=>document.addEventListener(e,acted,true));
  window.addEventListener('scroll',position,true);window.addEventListener('resize',queue);
  ui.querySelector('#quit').onclick=()=>{observer.disconnect();events.forEach(e=>document.removeEventListener(e,acted,true));window.removeEventListener('scroll',position,true);window.removeEventListener('resize',queue);cancelAnimationFrame(frame);audio.pause();efecto.pause();save('cf-recorrido','0');target?.removeAttribute('data-cf-lit');host.remove();};
  label();queue();
})();
