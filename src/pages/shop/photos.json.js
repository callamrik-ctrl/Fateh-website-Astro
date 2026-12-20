// Photo list for the shop admin panel (/shop/admin/): product ID -> its website photos, in order.
// Built from src/data/shop-sync.json with every website update. Holds no prices or private data.
import sync from "../../data/shop-sync.json";

export function GET() {
  const out = {};
  for (const p of sync.products || []) {
    if (!p.slug || !p.photos?.length) continue;
    out[p.slug] = p.photos.map((f) => ({ url: `/assets/shop/${p.slug}/${f.file}`, file: f.file, ...(f.id ? { id: f.id } : {}) }));
  }
  return new Response(JSON.stringify(out), { headers: { "Content-Type": "application/json; charset=utf-8" } });
}
