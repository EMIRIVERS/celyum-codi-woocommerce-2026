// Valida la sintaxis de archivos PHP con PHP real (WASM): token_get_all(..., TOKEN_PARSE) lanza ParseError.
import { PHP } from '@php-wasm/universal';
import { loadNodeRuntime } from '@php-wasm/node';
import fs from 'node:fs';

const files = process.argv.slice(2);
const php = new PHP(await loadNodeRuntime('8.3', { emscriptenOptions: { processId: 1 } }));
let bad = 0;
for (const f of files) {
  php.writeFile('/tmp/lint.php', fs.readFileSync(f));
  const r = await php.run({ code: `<?php
try { token_get_all(file_get_contents('/tmp/lint.php'), TOKEN_PARSE); echo "OK"; }
catch (ParseError $e) { echo "ERROR: " . $e->getMessage() . " en la línea " . $e->getLine(); }` });
  const out = r.text.trim();
  console.log(`${out.startsWith('OK') ? 'OK   ' : 'FALLA'} ${f}${out.startsWith('OK') ? '' : ' -> ' + out}`);
  if (!out.startsWith('OK')) bad++;
}
php.exit?.();
process.exit(bad ? 1 : 0);
