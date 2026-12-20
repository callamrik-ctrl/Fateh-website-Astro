// Shop sync: pulls the product sheet + Drive photos (via fatehplumelec.com/shop/api/export.php) into the site.
// Writes src/data/shop-sync.json and public/assets/shop/<slug>/*.webp. Run by .github/workflows/shop-sync.yml.
// Local use: node scripts/sync-shop.mjs [--export file.json] [--photos dir-with-<driveId>-files]
import fs from "node:fs";
import path from "node:path";
import sharp from "sharp";

const ROOT = path.resolve(path.dirname(new URL(import.meta.url).pathname), "..");
const OUT = path.join(ROOT, "src/data/shop-sync.json");
const ASSETS = path.join(ROOT, "public/assets/shop");
const API = process.env.SHOP_API || "https://fatehplumelec.com/shop/api";
const arg = (n) => { const i = process.argv.indexOf(n); return i > 0 ? process.argv[i + 1] : null; };

const slugify = (s) => String(s).toLowerCase().replace(/&/g, " ").replace(/[^a-z0-9]+/g, "-").replace(/^-|-$/g, "");
const deptSlug = (s) => ({ "bathroom": "bathroom", "kitchen": "kitchen", "electrical-lighting": "electrical", "electrical": "electrical" })[slugify(s)] || slugify(s);

// fatehplumelec.com sometimes doesn't answer GitHub for a few seconds; try again before giving up.
async function fetchRetry(url, opts, tries = 5) {
  for (let i = 1; ; i++) {
    try { return await fetch(url, { ...opts, signal: AbortSignal.timeout(60000) }); }
    catch (e) {
      if (i >= tries) throw e;
      console.log(`Could not reach ${url} (${e.cause?.code || e.message}), trying again in ${15 * i}s...`);
      await new Promise((res) => setTimeout(res, 15000 * i));
    }
  }
}

async function getJson() {
  if (arg("--export")) return JSON.parse(fs.readFileSync(arg("--export"), "utf8"));
  const r = await fetchRetry(`${API}/export.php`, { headers: { "User-Agent": "fateh-shop-sync" } });
  if (!r.ok) throw new Error(`export.php HTTP ${r.status}`);
  return r.json();
}
async function getPhoto(id, url) {
  // Our own product photos kept in this repository (public/assets/shop-src/...): read from disk, no download needed
  const own = url && url.match(/^https:\/\/fatehplumelec\.com\/(assets\/shop-src\/[a-z0-9\/._-]+)$/i);
  if (own && !own[1].includes("..") && fs.existsSync(path.join(ROOT, "public", own[1]))) return fs.readFileSync(path.join(ROOT, "public", own[1]));
  if (url) { const r = await fetchRetry(url, { headers: { "User-Agent": "Mozilla/5.0 fateh-shop-sync" } }); if (!r.ok) throw new Error(`link ${url}: HTTP ${r.status}`); return Buffer.from(await r.arrayBuffer()); }
  const dir = arg("--photos");
  if (dir && fs.existsSync(path.join(dir, id))) return fs.readFileSync(path.join(dir, id));
  const r = await fetchRetry(`${API}/photo.php?id=${encodeURIComponent(id)}`, { headers: { "User-Agent": "fateh-shop-sync" } });
  if (!r.ok) throw new Error(`photo ${id}: HTTP ${r.status}`);
  return Buffer.from(await r.arrayBuffer());
}

const prev = fs.existsSync(OUT) ? JSON.parse(fs.readFileSync(OUT, "utf8")) : { products: [], categories: [] };
const prevBySlug = Object.fromEntries(prev.products.map((p) => [p.slug, p]));
let data;
try { data = await getJson(); }
catch (e) {
  // GitHub sometimes can't reach fatehplumelec.com for a few minutes. Skip this run (nothing is changed);
  // the next scheduled run tries again. Shown as a warning on the run instead of a failure email.
  console.log(`::warning::Could not reach the shop sheet (${e.cause?.code || e.message}). Nothing changed; the next run will try again.`);
  process.exit(0);
}
if (!data.ok) { console.log("Sheet not reachable, nothing changed:", data.error); process.exit(0); }
const photosOk = !data.photo_error;
if (!photosOk) console.log("Photos skipped (kept as they are):", data.photo_error);

const products = [];
for (const p of data.products) {
  const old = prevBySlug[p.slug];
  let photos = old?.photos ?? [];
  // Photos uploaded in the admin panel (id s + 10 hex) are handled even when Google Drive can't be read.
  const fromPanel = (id) => /^[su][0-9a-f]{10}$/.test(String(id));   // s = admin panel upload, u = "Photo links" column
  const list = photosOk ? p.photos : p.photos.filter((f) => fromPanel(f.id));
  if (photosOk || list.length) {
    photos = [];
    const dir = path.join(ASSETS, p.slug);
    for (const f of list) {
      const file = `${p.slug}-${String(f.id).replace(/[^a-zA-Z0-9]/g, "").slice(0, 10).toLowerCase()}.webp`;
      const was = old?.photos?.find((x) => x.file === file);
      if (!fs.existsSync(path.join(dir, file)) || (was && f.md5 && was.md5 !== f.md5)) {
        try {
          const buf = await sharp(await getPhoto(f.id, f.url)).rotate()
            .resize({ width: 1200, height: 1200, fit: "inside", withoutEnlargement: true })
            .flatten({ background: "#ffffff" }).webp({ quality: 82 }).toBuffer();
          fs.mkdirSync(dir, { recursive: true });
          fs.writeFileSync(path.join(dir, file), buf);
          console.log("photo added:", p.slug, f.name, "->", file);
        } catch (e) { console.log("photo failed:", p.slug, f.name, e.message); continue; }
      }
      photos.push({ file, md5: f.md5 || "", id: String(f.id) });   // id: lets the admin panel pick this photo for a colour
    }
    if (!photosOk) {
      // Drive not readable: keep the Drive photos from last time, after the panel photos.
      for (const o of old?.photos ?? []) if (!photos.some((x) => x.file === o.file) && !o.file.startsWith(`${p.slug}-s`) && !o.file.startsWith(`${p.slug}-u`)) photos.push(o);
    } else {
      // Remove photos this sync added earlier that are no longer in Drive or the panel (hand-placed files are left alone).
      for (const o of old?.photos ?? []) {
        if (!photos.some((x) => x.file === o.file) && fs.existsSync(path.join(dir, o.file))) { fs.unlinkSync(path.join(dir, o.file)); console.log("photo removed:", o.file); }
      }
    }
  }
  products.push({
    slug: p.slug, show: !!p.show, category: slugify(p.category), name: p.name, brand: p.brand, model: p.model,
    short: p.short, features: p.features, finish: p.finish, size: p.size, warranty: p.warranty, returns: p.returns,
    price: p.price, install: p.install, ...(p.featured ? { featured: true } : {}), ...(p.installIncludes?.length ? { installIncludes: p.installIncludes } : {}), photos,
    ...(p.sku ? { sku: p.sku } : {}),
    // Colours: each may point at one of the product's photos (by its id) – turned into that photo's file name here.
    ...(p.variants?.length ? { variants: p.variants.map((v) => ({ ...v, photo: v.photo ? `${p.slug}-${String(v.photo).replace(/[^a-zA-Z0-9]/g, "").slice(0, 10).toLowerCase()}.webp` : "" })) } : {}),
  });
}
const categories = (data.categories || []).map((c) => ({ slug: slugify(c.name), name: c.name, dept: deptSlug(c.dept), deptName: c.dept, show: c.show, order: c.order, intro: c.intro }));
const next = JSON.stringify({ products, categories }, null, 2) + "\n";
if (fs.existsSync(OUT) && fs.readFileSync(OUT, "utf8") === next) console.log("No changes.");
else { fs.writeFileSync(OUT, next); console.log("shop-sync.json updated:", products.length, "products"); }
