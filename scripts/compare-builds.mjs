// Compares two finished builds of the site: node scripts/compare-builds.mjs OLD_FOLDER NEW_FOLDER
// Ends with an error when any page or file is different. Used by .github/workflows/package-safety.yml.
import { readdirSync, readFileSync } from 'node:fs';
import { join, relative } from 'node:path';

const [oldDir, newDir] = process.argv.slice(2);
const list = (d) => readdirSync(d, { recursive: true, withFileTypes: true }).filter((e) => e.isFile()).map((e) => relative(d, join(e.parentPath, e.name))).sort();
// The review boxes get a new random id (rbxxxxxx) in every build: number them so only real changes count
const plain = (s) => { const ids = new Map(); return s.replace(/\brb[a-z0-9]{4,8}\b/g, (m) => { if (!ids.has(m)) ids.set(m, `ID${ids.size}`); return ids.get(m); }); };

const a = list(oldDir), b = list(newDir), bad = [];
for (const f of a) if (!b.includes(f)) bad.push(`missing: ${f}`);
for (const f of b) if (!a.includes(f)) bad.push(`new: ${f}`);
for (const f of a.filter((x) => b.includes(x))) {
  const x = readFileSync(join(oldDir, f)), y = readFileSync(join(newDir, f));
  if (x.equals(y) || (f.endsWith('.html') && plain(x.toString()) === plain(y.toString()))) continue;
  bad.push(`changed: ${f}`);
}
if (a.length < 100) bad.push(`only ${a.length} files in the old build, that can't be right`);
console.log(bad.length ? `${bad.length} differences\n${bad.slice(0, 30).join('\n')}` : `Same: ${a.length} files`);
process.exit(bad.length ? 1 : 0);
