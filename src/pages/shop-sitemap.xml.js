// Shop sitemap – rebuilt with every website update, so new / removed products follow automatically.
import { SHOP_LIVE, shopLink, shopDepartments, shopCategories, shopProducts, productsIn, productsInDept } from "../data/shopProducts.js";

export function GET() {
  const today = new Date().toISOString().slice(0, 10);
  const urls = !SHOP_LIVE ? [] : [
    [shopLink("index"), "0.8"],
    [shopLink("help"), "0.4"],
    ...shopDepartments.filter((d) => productsInDept(d.slug).length).map((d) => [shopLink(d.slug), "0.7"]),
    ...shopCategories.filter((c) => productsIn(c.slug).length).map((c) => [shopLink(c.slug), "0.7"]),
    ...shopProducts.filter((p) => !p.sample).map((p) => [shopLink(p.slug), "0.6"]),
  ];
  const body = `<?xml version="1.0" encoding="UTF-8"?>\n<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">\n` +
    urls.map(([u, pr]) => `  <url><loc>${u}</loc><lastmod>${today}</lastmod><changefreq>weekly</changefreq><priority>${pr}</priority></url>`).join("\n") +
    `\n</urlset>\n`;
  return new Response(body, { headers: { "Content-Type": "application/xml; charset=utf-8" } });
}
