// Used by .github/workflows/package-safety.yml when "npm audit fix" alone can't solve a problem, because a package in
// between still asks for the old version. For each problem package it picks the first fixed version that is at least
// 3 days old and writes it under "overrides" in package.json. node scripts/package-overrides.mjs audit.json
import { execFileSync } from 'node:child_process';
import { readFileSync, writeFileSync } from 'node:fs';
import { createRequire } from 'node:module';

const npmRoot = execFileSync('npm', ['root', '-g'], { encoding: 'utf8' }).trim();
const semver = createRequire(`${npmRoot}/npm/`)('semver');
const audit = JSON.parse(readFileSync(process.argv[2], 'utf8'));
const pkg = JSON.parse(readFileSync('package.json', 'utf8'));
const lock = JSON.parse(readFileSync('package-lock.json', 'utf8')).packages;
const cutoff = Date.now() - 3 * 86400000;
let changed = 0;

for (const [name, v] of Object.entries(audit.vulnerabilities)) {
  const bad = v.via.filter((x) => typeof x === 'object' && x.name === name).map((x) => x.range);
  if (!bad.length || pkg.dependencies?.[name]) continue;   // the site's own direct packages are left to a person
  const have = Object.entries(lock).filter(([k]) => k.endsWith(`node_modules/${name}`)).map(([, p]) => p.version).sort(semver.compare).pop();
  const time = JSON.parse(execFileSync('npm', ['view', name, 'time', '--json'], { encoding: 'utf8' }));
  const pick = Object.keys(time).filter((x) => semver.valid(x) && !semver.prerelease(x) && semver.gt(x, have) && Date.parse(time[x]) < cutoff && !bad.some((r) => semver.satisfies(x, r))).sort(semver.compare)[0];
  if (!pick) { console.log(`${name}: no fixed version yet`); continue; }
  pkg.overrides = { ...pkg.overrides, [name]: `^${pick}` };
  changed++;
  console.log(`${name}: ${have} -> ${pick}`);
}
if (changed) writeFileSync('package.json', JSON.stringify(pkg, null, 2) + '\n');
