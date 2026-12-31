import { build } from 'esbuild';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const currentDir = path.dirname(fileURLToPath(import.meta.url));
const outfile = path.resolve(
    currentDir,
    '../../view/adminhtml/web/js/vendor/codemirror6/codemirror6.bundle.js'
);

await build({
    entryPoints: [path.join(currentDir, 'entry.js')],
    outfile: outfile,
    bundle: true,
    format: 'iife',
    platform: 'browser',
    target: ['es2018'],
    minify: true,
    sourcemap: false,
    legalComments: 'none',
    logLevel: 'info'
});
