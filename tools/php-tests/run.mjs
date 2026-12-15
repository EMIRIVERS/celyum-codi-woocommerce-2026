// Pruebas de PHP del plugin con PHP real (WASM) y un doble mínimo de WordPress/WooCommerce.
// Uso: cd tools; node php-tests/run.mjs
import { PHP } from '@php-wasm/universal';
import { loadNodeRuntime } from '@php-wasm/node';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const here = path.dirname(fileURLToPath(import.meta.url));
const plugin = path.resolve(here, '../../plugin/pey-codi-woocommerce');
const php = new PHP(await loadNodeRuntime('8.3', { emscriptenOptions: { processId: 1 } }));

function mount(src, dst) {
  php.mkdir(dst);
  for (const e of fs.readdirSync(src, { withFileTypes: true })) {
    if (e.isDirectory()) mount(path.join(src, e.name), `${dst}/${e.name}`);
    else php.writeFile(`${dst}/${e.name}`, fs.readFileSync(path.join(src, e.name)));
  }
}
mount(plugin, '/plugin');
mount(here, '/tests');

const r = await php.run({ scriptPath: '/tests/main.php' });
process.stdout.write(r.text);
if (r.errors) process.stderr.write(r.errors);
php.exit?.();
process.exit(r.text.includes('FALLAS: 0') ? 0 : 1);
