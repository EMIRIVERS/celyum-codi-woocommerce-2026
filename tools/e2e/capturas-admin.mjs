// Solo las capturas de la pantalla de ajustes del administrador.
import { chromium } from 'playwright-core';
const B = 'http://127.0.0.1:9400';
const OUT = new URL('../../docs/capturas/despues/', import.meta.url).pathname.replace(/^\/([A-Za-z]:)/, '$1');
const browser = await chromium.launch({ executablePath: 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe', headless: true });
for (const v of [{ tag: 'movil', viewport: { width: 390, height: 844 }, isMobile: true }, { tag: 'escritorio', viewport: { width: 1440, height: 1900 } }]) {
  const ctx = await browser.newContext({ viewport: v.viewport, deviceScaleFactor: 2, isMobile: !!v.isMobile });
  const page = await ctx.newPage();
  page.on('console', (m) => m.type() === 'error' && console.log('console', m.text().slice(0, 200)));
  await page.goto(`${B}/wp-admin/admin.php?page=wc-settings&tab=checkout&section=pey_codi`, { waitUntil: 'networkidle', timeout: 180000 });
  await page.locator('#pey-codi-test').waitFor();
  await page.screenshot({ path: `${OUT}admin-ajustes-${v.tag}.png`, fullPage: false });
  await page.locator('#pey-codi-test').click();
  try { await page.locator('.pey-codi-admin__result.is-ok').waitFor({ timeout: 20000 }); }
  catch { console.log('resultado:', await page.locator('#pey-codi-test-result').innerText().catch(() => 'sin resultado')); }
  await page.locator('#pey-codi-test').scrollIntoViewIfNeeded();
  await page.screenshot({ path: `${OUT}admin-ajustes-conexion-ok-${v.tag}.png`, fullPage: false });
  console.log('ok', v.tag);
  await ctx.close();
}
await browser.close();
