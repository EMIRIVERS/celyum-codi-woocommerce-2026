// Captura del pedido en el administrador (bloque «Pago CoDi» y notas). Uso: node e2e/capturas-pedido.mjs [id]
import { chromium } from 'playwright-core';
const B = 'http://127.0.0.1:9400';
const id = process.argv[2] || '17';
const OUT = new URL('../../docs/capturas/despues/', import.meta.url).pathname.replace(/^\/([A-Za-z]:)/, '$1');
const browser = await chromium.launch({ executablePath: 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe', headless: true });
const ctx = await browser.newContext({ viewport: { width: 1440, height: 900 }, deviceScaleFactor: 2 });
const page = await ctx.newPage();
let url = `${B}/wp-admin/post.php?post=${id}&action=edit`;
await page.goto(url, { waitUntil: 'networkidle', timeout: 180000 });
if (!(await page.locator('.pey-codi-order').count())) await page.goto(`${B}/wp-admin/admin.php?page=wc-orders&action=edit&id=${id}`, { waitUntil: 'networkidle' });
await page.locator('.pey-codi-order').first().waitFor({ timeout: 30000 });
await page.screenshot({ path: `${OUT}admin-pedido-escritorio.png`, fullPage: true });
console.log('ok');
await browser.close();
