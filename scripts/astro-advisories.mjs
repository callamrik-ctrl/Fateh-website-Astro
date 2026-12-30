// Astro publishes its own security notices some time before npm audit knows them. This reads that list
// (GitHub: withastro/astro/security-advisories, saved as a file) and compares it with the versions in package-lock.json.
// node scripts/astro-advisories.mjs notices.json count   how many notices fit our versions
// node scripts/astro-advisories.mjs notices.json high    the high and critical ones
// node scripts/astro-advisories.mjs notices.json before  newest release date an update may use: 3 days ago, or the
//                                                        date of the fixed version that a notice itself names
import { execFileSync } from 'node:child_process';
import { readFileSync } from 'node:fs';
import { createRequire } from 'node:module';

const npmRoot = execFileSync('npm', ['root', '-g'], { encoding: 'utf8' }).trim();
const semver = createRequire(`${npmRoot}/npm/`)('semver');
const [file, what] = process.argv.slice(2);
let list = [];
try { list = JSON.parse(readFileSync(file, 'utf8')); } catch { console.error('Astro notices could not be read'); }
if (!Array.isArray(list)) list = [];
const lock = JSON.parse(readFileSync('package-lock.json', 'utf8')).packages;
const versions = (name) => Object.entries(lock).filter(([k]) => k.endsWith(`node_modules/${name}`)).map(([, p]) => p.version);

// Some old notices have a range without an end. The fixed version they name then decides.
const fixedIn = (v, x) => { const p = (v.patched_versions ?? '').match(/\d+\.\d+\.\d+/g); return !!p && semver.gte(x, p.sort(semver.compare).pop()); };

const hits = [], fixes = [];
for (const n of list) {
  if (n.state && n.state !== 'published') continue;
  const parts = (n.vulnerabilities ?? []).filter((v) => v.package?.ecosystem === 'npm' && v.vulnerable_version_range &&
    versions(v.package.name).some((x) => semver.satisfies(x, v.vulnerable_version_range.replace(/,/g, ' ')) && !fixedIn(v, x)));
  if (!parts.length) continue;
  for (const v of parts) console.error(`${n.ghsa_id} (${n.severity}) ${v.package.name} ${versions(v.package.name)}: range "${v.vulnerable_version_range}", fixed in "${v.patched_versions}"`);
  hits.push(n);
  for (const v of parts) for (const x of (v.patched_versions ?? '').match(/\d+\.\d+\.\d+/g) ?? []) fixes.push([v.package.name, x]);
}

if (what === 'count') console.log(hits.length);
if (what === 'high') console.log(hits.filter((n) => ['high', 'critical'].includes(n.severity)).length);
if (what === 'before') {
  let at = Date.now() - 3 * 86400000;
  for (const name of ['astro', '@astrojs/runtime', '@astrojs/vite-plugin-astro']) for (const x of versions(name)) fixes.push([name, x]);   // never older than what we have
  for (const [name, x] of fixes) {
    const major = versions(name).some((h) => semver.satisfies(x, `^${h}`));
    if (!major) continue;   // a fix for another line of versions
    const time = JSON.parse(execFileSync('npm', ['view', name, 'time', '--json'], { encoding: 'utf8' }))[x];
    if (time) at = Math.max(at, Date.parse(time) + 5 * 60000);
  }
  console.log(new Date(at).toISOString());
}
