import fs from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import * as sass from 'sass';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const source = path.join(root, 'assets/native/scss');
const output = path.join(root, 'assets/native/css');
await fs.mkdir(output, { recursive: true });
for (const name of await fs.readdir(source)) {
    if (!name.endsWith('.scss') || name.startsWith('_')) continue;
    const result = sass.compile(path.join(source, name), { style: 'expanded' });
    await fs.writeFile(path.join(output, name.replace(/\.scss$/, '.css')), result.css);
}
process.stdout.write('Native widget styles built.\n');
