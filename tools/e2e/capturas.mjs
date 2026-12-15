// Capturas de la experiencia (WordPress Playground + backend falso). Uso: node e2e/capturas.mjs
// Requiere: Playground en :9400 con tools/playground-blueprint.json, e2e/fake_backend.py en :9500
// y la sonda tools/e2e/sonda/ montada en Playground como /pey-e2e (ver README, nunca dentro del plugin).
import { chromium } from 'playwright-core';
import fs from 'node:fs';

const B = 'http://127.0.0.1:9400';
const FB = 'http://127.0.0.1:9500';
const OUT = new URL('../../docs/capturas/despues/', import.meta.url).pathname.replace(/^\/([A-Za-z]:)/, '$1');
fs.mkdirSync(OUT, { recursive: true });
const PROBE = B + '/pey-e2e/probe.php';
const set = (q) => fetch(`${FB}/__set?${q}`).then((r) => r.json());

const browser = await chromium.launch({ executablePath: 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe', headless: true });
const VIEWS = [
  { tag: 'movil', viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true },
  { tag: 'escritorio', viewport: { width: 1440, height: 900 } },
];

const admin = await browser.newContext({ viewport: { width: 1440, height: 900 } });
const ap = await admin.newPage();
await ap.goto(B + '/', { waitUntil: 'load', timeout: 180000 });
const products = await (await admin.request.get(B + '/wp-json/wc/store/v1/products')).json();
const pid = products[0].id;
async function newOrder() {
  const o = await (await admin.request.get(`${PROBE}?a=setup&pid=${pid}`)).json();
  const info = await (await admin.request.get(`${PROBE}?a=order&id=${o.id}`)).json();
  return info.thankyou;
}

async function guest(v) {
  const ctx = await browser.newContext({ viewport: v.viewport, deviceScaleFactor: 2, isMobile: !!v.isMobile, hasTouch: !!v.hasTouch });
  await ctx.addCookies([{ name: 'playground_auto_login_already_happened', value: '1', domain: '127.0.0.1', path: '/' }]);
  return ctx;
}
async function shot(page, name, v, target) {
  const file = `${OUT}${name}-${v.tag}.png`;
  if (target) await page.locator(target).first().screenshot({ path: file });
  else await page.screenshot({ path: file, fullPage: true });
  console.log('captura', file.replace(OUT, ''));
}

for (const v of VIEWS) {
  const ctx = await guest(v);
  const page = await ctx.newPage();
  await set('mode=PENDING&delay=0&fail=0');

  // Checkout de Bloques y clásico
  await page.goto(`${B}/?add-to-cart=${pid}`, { waitUntil: 'load', timeout: 120000 });
  await page.goto(`${B}/checkout/`, { waitUntil: 'networkidle', timeout: 120000 });
  await page.getByText('Paga con CoDi').first().waitFor({ timeout: 60000 });
  await page.locator('#payment-method, .wc-block-components-checkout-payment-methods, .wp-block-woocommerce-checkout-payment-block').first().scrollIntoViewIfNeeded();
  await shot(page, 'checkout-bloques', v, '.wp-block-woocommerce-checkout-payment-block');
  await page.goto(`${B}/checkout-clasico/`, { waitUntil: 'networkidle', timeout: 120000 });
  await page.locator('#payment').waitFor({ timeout: 60000 });
  await shot(page, 'checkout-clasico', v, '#payment');

  // Página de gracias: elegir
  await page.goto(await newOrder(), { waitUntil: 'networkidle' });
  await page.locator('#pey-codi-panel[data-state="choose"]').waitFor();
  await page.waitForTimeout(600);
  await shot(page, 'gracias-elegir-pagina', v);
  await shot(page, 'gracias-elegir', v, '#pey-codi-panel');

  // Validación del celular
  await page.fill('#pey-codi-phone', '55123');
  await page.click('.pey-codi__btn--primary');
  await page.waitForTimeout(300);
  await shot(page, 'gracias-celular-invalido', v, '#pey-codi-panel');

  // Cargando (backend lento)
  await set('delay=3');
  await page.fill('#pey-codi-phone', '5512345678');
  await page.click('.pey-codi__btn--primary');
  await page.locator('#pey-codi-panel[data-state="loading"]').waitFor();
  await page.waitForTimeout(500);
  await shot(page, 'gracias-cargando', v, '#pey-codi-panel');
  await set('delay=0');

  // Solicitud al celular
  await page.locator('#pey-codi-panel[data-state="push"]').waitFor({ timeout: 20000 });
  await page.waitForTimeout(700);
  await shot(page, 'gracias-celular', v, '#pey-codi-panel');

  // Pagado (transición), luego el estado ya renderizado por el servidor
  await set('mode=PAID');
  await page.locator('#pey-codi-panel[data-state="paid"]').waitFor({ timeout: 20000 });
  await page.waitForTimeout(1100);
  await shot(page, 'gracias-pagado', v, '#pey-codi-panel');
  await page.waitForSelector('.pey-codi--paid', { timeout: 20000 });
  await page.waitForTimeout(1200);
  await shot(page, 'gracias-pagado-recarga', v, '.pey-codi--paid');

  // QR
  await set('mode=PENDING');
  await page.goto(await newOrder(), { waitUntil: 'networkidle' });
  await page.locator('#pey-codi-panel[data-state="choose"]').waitFor();
  await page.click('.pey-codi__option:has(input[value="qr"])');
  await page.click('.pey-codi__btn--primary');
  await page.locator('#pey-codi-panel[data-state="qr"]').waitFor({ timeout: 20000 });
  await page.waitForTimeout(800);
  await shot(page, 'gracias-qr', v, '#pey-codi-panel');

  // Vencido
  await set('mode=EXPIRED');
  await page.locator('#pey-codi-panel[data-state="expired"]').waitFor({ timeout: 20000 });
  await page.waitForTimeout(500);
  await shot(page, 'gracias-vencido', v, '#pey-codi-panel');

  // Error al crear el cobro
  await set('mode=PENDING&fail=1');
  await page.click('.pey-codi__btn--primary');
  await page.locator('#pey-codi-panel[data-state="choose"]').waitFor();
  await page.click('.pey-codi__option:has(input[value="push"])');
  await page.fill('#pey-codi-phone', '5512345678');
  await page.click('.pey-codi__btn--primary');
  await page.locator('#pey-codi-panel[data-state="error"]').waitFor({ timeout: 20000 });
  await page.waitForTimeout(400);
  await shot(page, 'gracias-error', v, '#pey-codi-panel');
  await set('fail=0');
  await ctx.close();
}

// Ajustes del administrador
for (const v of VIEWS) {
  const ctx = await browser.newContext({ viewport: v.viewport, deviceScaleFactor: 2, isMobile: !!v.isMobile, hasTouch: !!v.hasTouch });
  const page = await ctx.newPage();
  await page.goto(`${B}/wp-admin/admin.php?page=wc-settings&tab=checkout&section=pey_codi`, { waitUntil: 'networkidle', timeout: 180000 });
  await page.locator('#pey-codi-test').waitFor();
  await shot(page, 'admin-ajustes', v);
  await page.click('#pey-codi-test');
  await page.locator('.pey-codi-admin__result.is-ok').waitFor({ timeout: 30000 });
  await page.locator('#pey-codi-test').scrollIntoViewIfNeeded();
  await shot(page, 'admin-ajustes-conexion-ok', v);
  await ctx.close();
}
await browser.close();
