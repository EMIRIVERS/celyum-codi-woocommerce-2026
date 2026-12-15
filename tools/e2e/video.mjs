// Video del momento CoDi en iPhone (390×844) y CLS por estado. Uso: node e2e/video.mjs antes|despues [reduce]
// Requiere Playground en :9400, e2e/fake_backend.py en :9500 y la sonda tools/e2e/sonda/ montada como /pey-e2e.
import { chromium } from 'playwright-core';
import fs from 'node:fs';
import path from 'node:path';

const B = 'http://127.0.0.1:9400';
const FB = 'http://127.0.0.1:9500';
const tag = process.argv[2] || 'despues';
const reduce = process.argv[3] === 'reduce';
const OUT = new URL('../../docs/videos/', import.meta.url).pathname.replace(/^\/([A-Za-z]:)/, '$1');
const TMP = path.join(OUT, '_tmp');
fs.mkdirSync(TMP, { recursive: true });
const PROBE = B + '/pey-e2e/probe.php';
const set = (q) => fetch(`${FB}/__set?${q}`).then((r) => r.json());

const browser = await chromium.launch({ executablePath: 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe', headless: true });
const api = await browser.newContext();
await (await api.newPage()).goto(B + '/', { waitUntil: 'load', timeout: 180000 });
const pid = (await (await api.request.get(B + '/wp-json/wc/store/v1/products')).json())[0].id;
async function newOrder() {
  const o = await (await api.request.get(`${PROBE}?a=setup&pid=${pid}`)).json();
  return (await (await api.request.get(`${PROBE}?a=order&id=${o.id}`)).json()).thankyou;
}
const urls = [await newOrder(), await newOrder()];

const ctx = await browser.newContext({
  viewport: { width: 390, height: 844 }, deviceScaleFactor: 2, isMobile: true, hasTouch: true,
  reducedMotion: reduce ? 'reduce' : 'no-preference',
  recordVideo: { dir: TMP, size: { width: 390, height: 844 } },
});
await ctx.addCookies([{ name: 'playground_auto_login_already_happened', value: '1', domain: '127.0.0.1', path: '/' }]);
// CLS acumulado (layout-shift sin interacción reciente), se reinicia en cada recarga.
await ctx.addInitScript(() => {
  window.__cls = 0;
  window.__shifts = [];
  new PerformanceObserver((list) => {
    for (const e of list.getEntries()) {
      if (!e.hadRecentInput) {
        window.__cls += e.value;
        window.__shifts.push({ v: +e.value.toFixed(4), state: document.getElementById('pey-codi-panel')?.dataset.state || 'servidor' });
      }
    }
  }).observe({ type: 'layout-shift', buffered: true });
});
const page = await ctx.newPage();
const cls = {};
const mark = async (k) => { cls[k] = await page.evaluate(() => ({ cls: +window.__cls.toFixed(4), shifts: window.__shifts.slice() })); };
const focusPanel = () => page.evaluate(() => {
  const p = document.querySelector('#pey-codi-panel, .pey-codi');
  window.scrollTo({ top: p.getBoundingClientRect().top + window.scrollY - 16, behavior: 'instant' });
});

// 1) Cobro al celular
await set('mode=PENDING&delay=0.9&fail=0');
await page.goto(urls[0], { waitUntil: 'networkidle' });
await page.locator('#pey-codi-panel[data-state="choose"]').waitFor();
await focusPanel();
await page.waitForTimeout(1500);
await page.fill('#pey-codi-phone', '');
await page.locator('#pey-codi-phone').pressSequentially('5512345678', { delay: 55 });
await page.waitForTimeout(500);
await page.locator('.pey-codi__btn--primary').hover();
await page.waitForTimeout(250);
await page.locator('.pey-codi__btn--primary').click();
await page.locator('#pey-codi-panel[data-state="push"]').waitFor({ timeout: 20000 });
await set('delay=0');
await page.waitForTimeout(5500);
await mark('celular');
await set('mode=PAID');
await page.locator('#pey-codi-panel[data-state="paid"]').waitFor({ timeout: 20000 });
await page.waitForTimeout(1500);
await mark('pagado');
await page.waitForSelector('.pey-codi--paid', { timeout: 20000 });
await focusPanel();
await page.waitForTimeout(2000);
await mark('pagado-recarga');

// 2) QR
await set('mode=PENDING&delay=0.9');
await page.goto(urls[1], { waitUntil: 'networkidle' });
await page.locator('#pey-codi-panel[data-state="choose"]').waitFor();
await focusPanel();
await page.waitForTimeout(1200);
await page.locator('.pey-codi__option:has(input[value="qr"])').click();
await page.waitForTimeout(500);
await page.locator('.pey-codi__btn--primary').click();
await page.locator('#pey-codi-panel[data-state="qr"]').waitFor({ timeout: 20000 });
await set('delay=0');
await page.waitForTimeout(5000);
await mark('qr');
await set('mode=PAID');
await page.locator('#pey-codi-panel[data-state="paid"]').waitFor({ timeout: 20000 });
await page.waitForTimeout(1500);
await page.waitForSelector('.pey-codi--paid', { timeout: 20000 });
await focusPanel();
await page.waitForTimeout(1800);

const video = page.video();
await ctx.close();
const name = `momento-codi-${tag}${reduce ? '-sin-movimiento' : ''}-movil.webm`;
fs.copyFileSync(await video.path(), path.join(OUT, name));
fs.rmSync(TMP, { recursive: true, force: true });
await browser.close();
console.log(JSON.stringify({ video: name, cls }, null, 1));
