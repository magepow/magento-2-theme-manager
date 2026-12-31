import { build } from 'esbuild';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const currentDir = path.dirname(fileURLToPath(import.meta.url));
const outDir = path.resolve(currentDir, '../../view/adminhtml/web/js/vendor/monaco');

fs.mkdirSync(outDir, { recursive: true });

// Output files must use the ".min.js"/".min.css" names so Magento's static
// content deployment skips its legacy JShrink minifier, which cannot parse
// modern JS emitted by esbuild/Monaco.


await build({
    entryPoints: [path.join(currentDir, 'entry.js')],
    outfile: path.join(outDir, 'monaco.bundle.min.js'),
    bundle: true,
    format: 'iife',
    platform: 'browser',
    target: ['es2020'],
    minify: true,
    sourcemap: false,
    legalComments: 'none',
    loader: {
        '.ttf': 'file'
    },
    assetNames: '[name]',
    logLevel: 'info'
});

await build({
    entryPoints: {
        'editor.worker.min': 'monaco-editor/editor/editor.worker.js',
        'json.worker.min': 'monaco-editor/languages/features/json/json.worker.js',
        'css.worker.min': 'monaco-editor/languages/features/css/css.worker.js',
        'html.worker.min': 'monaco-editor/languages/features/html/html.worker.js',
        'ts.worker.min': 'monaco-editor/languages/features/typescript/ts.worker.js'
    },
    outdir: outDir,
    bundle: true,
    format: 'iife',
    platform: 'browser',
    target: ['es2020'],
    minify: true,
    sourcemap: false,
    legalComments: 'none',
    logLevel: 'info'
});

const monacoPackageDir = path.resolve(currentDir, 'node_modules/monaco-editor');

fs.copyFileSync(
    path.join(monacoPackageDir, 'LICENSE'),
    path.join(outDir, 'LICENSE')
);
fs.copyFileSync(
    path.join(monacoPackageDir, 'ThirdPartyNotices.txt'),
    path.join(outDir, 'ThirdPartyNotices.txt')
);
