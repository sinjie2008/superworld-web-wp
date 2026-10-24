import { build } from 'esbuild';
import * as sass from 'sass';
import { mkdir, writeFile, access } from 'node:fs/promises';
import { fileURLToPath } from 'node:url';
import path from 'node:path';

const root = fileURLToPath(new URL('../', import.meta.url));
const output = path.join(root, 'assets/dist');
await mkdir(output, { recursive: true });
for (const [source, name] of [['index.js', 'parts'], ['components.js', 'components'], ['forms.js', 'forms']]) {
    const entry = path.join(root, 'assets/js', source);
    try { await access(entry); } catch { continue; }
    await build({ entryPoints: [entry], outfile: path.join(output, name + '.js'),
        bundle: true, minify: true, target: ['es2020'], legalComments: 'none' });
}
for (const name of ['catalog', 'components', 'forms']) {
    const entry = path.join(root, 'assets/scss', name + '.scss');
    try { await access(entry); } catch { continue; }
    const result = sass.compile(entry, { style: 'compressed', silenceDeprecations: ['mixed-decls', 'color-functions', 'global-builtin', 'import'] });
    await writeFile(path.join(output, name + '.css'), result.css);
}
console.log('Built Superworld component assets.');
