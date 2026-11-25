// Palette guard (constitution §11): raw colours live only in src/styles/tokens.css.
// Fails on any hex/rgb/hsl literal or old-palette token name anywhere else under src/.
import { readdirSync, readFileSync, statSync } from 'node:fs';
import { join, relative, sep } from 'node:path';

const root = new URL('../src/', import.meta.url).pathname.replace(/^\/([A-Za-z]:)/, '$1');
const ALLOWED = new Set([join('styles', 'tokens.css')]);
const COLOR = /#[0-9a-fA-F]{3,8}\b|\brgba?\(|\bhsla?\(/g;
const OLD_PALETTE = /--(petrol|coral|damson|saffron|orchid|chalk)-/g;
const problems = [];

function walk(directory) {
  for (const name of readdirSync(directory)) {
    const path = join(directory, name);
    if (statSync(path).isDirectory()) {
      walk(path);
      continue;
    }
    if (!/\.(css|tsx?|html)$/.test(name) || /\.test\.tsx?$/.test(name)) continue;
    const rel = relative(root, path);
    const text = readFileSync(path, 'utf8');
    text.split(/\r?\n/).forEach((line, index) => {
      if (!ALLOWED.has(rel) && COLOR.test(line)) problems.push(`${rel.split(sep).join('/')}:${index + 1}: raw colour → use a token`);
      COLOR.lastIndex = 0;
      if (OLD_PALETTE.test(line)) problems.push(`${rel.split(sep).join('/')}:${index + 1}: old palette token`);
      OLD_PALETTE.lastIndex = 0;
    });
  }
}

walk(root);
if (problems.length) {
  console.error(problems.join('\n'));
  process.exit(1);
}
console.log('palette check passed: no raw colours outside src/styles/tokens.css');
