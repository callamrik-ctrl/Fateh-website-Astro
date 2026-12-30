#!/usr/bin/env bash
# The work of .github/workflows/package-safety.yml. Writes result=... to $GITHUB_OUTPUT and the new files to out/.
#   clean         nothing to do
#   minor         something small is left that has no safe fix yet (no message)
#   stuck         something high or critical is left (one GitHub issue)
#   update        new package files to save; update-stuck: to save, and something high is still left
# $1 = file with Astro's own security notices
set -e
notices=$1
say() { echo "$1" | tee -a "$GITHUB_STEP_SUMMARY"; }
result() { echo "result=$1" >> "$GITHUB_OUTPUT"; exit 0; }
scan() { npm audit --package-lock-only --json > "$1" || true; }
num() { node -e 'const v=JSON.parse(require("fs").readFileSync(process.argv[1])).metadata.vulnerabilities; console.log(process.argv[2]==="high"?v.high+v.critical:v.total)' "$1" "$2"; }
all()  { echo $(( $(num "$1" all)  + $(node scripts/astro-advisories.mjs "$notices" count) )); }
high() { echo $(( $(num "$1" high) + $(node scripts/astro-advisories.mjs "$notices" high) )); }
entries() { node -e 'console.log(Object.keys(JSON.parse(require("fs").readFileSync(process.argv[1])).packages).length)' "$1"; }

rm -rf /tmp/old /tmp/new /tmp/old-dist; mkdir -p /tmp/old /tmp/new
cp package.json package-lock.json /tmp/old/
scan before.json
total=$(all before.json); bad=$(high before.json)
say "Known problems now: $total"
stuck() {
  say "$1"
  if [ "$total" = 0 ]; then result clean; elif [ "$bad" = 0 ]; then result minor; else result stuck; fi
}

# 1. Astro itself stays on the newest 7.x that is at least 3 days old. Its fixes come out before the notices do.
when=$(node scripts/astro-advisories.mjs "$notices" before)
npm update astro --package-lock-only --ignore-scripts --before="$when" || cp /tmp/old/* .
scan after.json

# 2. The ordinary fix, 3. if something is left, the first fixed version of that package itself
if [ "$(num after.json all)" != 0 ]; then
  cp package-lock.json /tmp/step.json; left=$(num after.json all)
  npm audit fix --package-lock-only --ignore-scripts --before="$when" || true
  cp /tmp/old/package.json package.json; scan after.json
  if [ "$(num after.json all)" -ge "$left" ]; then cp /tmp/step.json package-lock.json; scan after.json; fi
fi
if [ "$(num after.json all)" != 0 ]; then
  node scripts/package-overrides.mjs after.json
  npm install --package-lock-only --ignore-scripts --before="$when" || cp /tmp/old/* .
  scan after.json
fi

if cmp -s package-lock.json /tmp/old/package-lock.json; then stuck "No newer safe version to take."; fi
left=$(all after.json); say "After the update: $left"
if [ "$left" -gt "$total" ] || { [ "$total" != 0 ] && [ "$left" = "$total" ]; }; then stuck "The update would not help."; fi
if [ "$(entries package-lock.json)" -lt "$(( $(entries /tmp/old/package-lock.json) - 40 ))" ]; then stuck "The update would drop packages, so it was not saved."; fi

cp package.json package-lock.json /tmp/new/
cp /tmp/old/* .
npm ci --ignore-scripts && npm run build && mv dist /tmp/old-dist
cp /tmp/new/* .
{ npm ci --ignore-scripts && npm run build; } || stuck "The site does not build with the update."
if ! node scripts/compare-builds.mjs /tmp/old-dist dist > compare.txt; then cat compare.txt; stuck "The update would change pages, so it was not saved."; fi
say "$(cat compare.txt)"
mkdir -p out && cp /tmp/new/* out/
if [ "$(high after.json)" = 0 ]; then result update; else result update-stuck; fi
