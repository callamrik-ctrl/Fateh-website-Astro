// Shop catalogue. Source of truth: Google Sheet "Fateh Shop – Product Catalogue (Website)".
// SHOP_LIVE = false keeps every shop page out of Google (noindex), out of the sitemap and out of the menu.
// Flip to true only after Fateh approves the shop and real products are in.
export const SHOP_LIVE = true;

export const SITE = "https://fatehplumelec.com";
// The shop lives at fatehplumelec.com/shop/ (pages built into dist/shop/).
export const SHOP_ORIGIN = "https://fatehplumelec.com/shop";
export const shopLink = (slug = "index", hash = "") => (slug === "index" ? `${SHOP_ORIGIN}/` : `${SHOP_ORIGIN}/${slug}.html`) + hash;

// Departments: top level of the shop. banner = sample photo until Fateh supplies the final banners.
// New departments typed in the admin panel (Categories tab, column Department) are added automatically below.
const baseDepartments = [
  { slug: "bathroom", name: "Bathroom", intro: "Toilets, bidets, shower panels, faucets and vanities, supplied and installed.", banner: "https://fatehplumelec.com/assets/shop/bathroom-department-banner.webp" },
  { slug: "kitchen", name: "Kitchen", intro: "Kitchen faucets, sinks and garbage disposals, supplied and installed.", banner: "https://fatehplumelec.com/assets/shop/kitchen-department-banner.webp" },
  { slug: "electrical", name: "Electrical & Lighting", intro: "Light fixtures, switches and outlets, installed by our licensed electricians.", banner: "https://fatehplumelec.com/assets/shop/electrical-department-banner.webp" },
];

const baseCategories = [
  { slug: "toilets-toilet-seats", dept: "bathroom", name: "Toilets & Toilet Seats", intro: "Toilets and seats we supply and install." },
  { slug: "bidets", dept: "bathroom", name: "Bidets", intro: "Bidet seats and attachments, installed by our plumbers." },
  { slug: "shower-panels", dept: "bathroom", name: "Shower Panels", intro: "Shower panels and systems, supplied and installed." },
  { slug: "bathroom-faucets", dept: "bathroom", name: "Bathroom Faucets", intro: "Bathroom faucets with professional installation." },
  { slug: "vanities", dept: "bathroom", name: "Vanities", intro: "Bathroom vanities, supplied and installed." },
  { slug: "kitchen-faucets", dept: "kitchen", name: "Kitchen Faucets", intro: "Kitchen faucets with professional installation." },
  { slug: "kitchen-sinks", dept: "kitchen", name: "Kitchen Sinks", intro: "Kitchen sinks, supplied and installed." },
  { slug: "garbage-disposals", dept: "kitchen", name: "Garbage Disposals", intro: "Garbage disposals, supplied and installed." },
  { slug: "light-fixtures", dept: "electrical", name: "Light Fixtures", intro: "Ceiling lights, pot lights and fixtures, installed by licensed electricians." },
  { slug: "switches-outlets", dept: "electrical", name: "Switches & Outlets", intro: "Smart switches, dimmers and outlets, installed by licensed electricians." },
];

// price = our product price, install = standard installation price (CAD, before HST).
// photos: file names under /assets/shop/<slug>/ (WebP). Empty = "Photo coming soon".
const baseProducts = [
  {
    slug: "bidet-seat-elongated",
    sample: true,
    category: "bidets",
    name: "Electric bidet seat, elongated",
    brand: "[Brand]",
    model: "[Model #]",
    sku: "[SKU]",
    short: "Heated electric bidet seat with warm water wash and dryer. Fits most elongated toilets.",
    features: ["Heated seat", "Warm water wash", "Air dryer", "Remote control"],
    finish: "White",
    size: "Elongated",
    warranty: "1 year manufacturer",
    returns: "Returnable if unopened",
    price: 339,
    install: 120,
    installIncludes: ["Removing your old toilet seat (it stays at your property)", "Installing the bidet seat and water connection", "Leak test and showing you how it works"],
    needsOutlet: true,
    photos: ["bidet-seat-elongated-1.webp", "bidet-seat-elongated-2.webp"],
  },
  {
    slug: "pull-down-kitchen-faucet-black",
    sample: true,
    category: "kitchen-faucets",
    name: "Pull-down kitchen faucet, matte black",
    brand: "[Brand]",
    model: "[Model #]",
    sku: "[SKU]",
    short: "Single-handle pull-down kitchen faucet with two spray modes.",
    features: ["Pull-down sprayer", "2 spray modes", "Single handle", "Deck plate included"],
    finish: "Matte black",
    size: "Fits 1 or 3-hole sinks",
    warranty: "Limited lifetime manufacturer",
    returns: "Returnable if unopened",
    price: 219,
    install: 120,
    installIncludes: ["Removing your old faucet (it stays at your property)", "Installing and connecting the new faucet", "Leak test"],
    photos: ["pull-down-kitchen-faucet-black-1.webp", "pull-down-kitchen-faucet-chrome-2.webp"],
  },
  {
    slug: "shower-panel-rain-massage",
    sample: true,
    category: "shower-panels",
    name: "Shower panel with rain head and body jets",
    brand: "[Brand]",
    model: "[Model #]",
    sku: "[SKU]",
    short: "Stainless steel shower panel with rain head, hand shower and massage jets.",
    features: ["Rain head", "Hand shower", "Body jets", "Thermostatic valve"],
    finish: "Brushed nickel",
    size: "Approx. 60 in tall",
    warranty: "1 year manufacturer",
    returns: "Returnable if unopened",
    price: 489,
    install: 300,
    installIncludes: ["Removing your old shower head and trim (they stay at your property)", "Mounting and connecting the shower panel", "Leak test"],
    photos: ["shower-panel-rain-massage-1.webp"],
  },
  {
    slug: "two-piece-elongated-toilet",
    sample: true, category: "toilets-toilet-seats",
    name: "Two-piece elongated toilet, white",
    brand: "[Brand]", model: "[Model #]", sku: "[SKU]",
    short: "Comfort-height two-piece toilet with an elongated bowl and dual flush.",
    features: ["Elongated bowl", "Comfort height", "Dual flush", "Soft-close seat included"],
    finish: "White", size: "12 in rough-in",
    warranty: "Manufacturer warranty", returns: "Returnable if unopened",
    price: 329, install: 220,
    installIncludes: ["Removing your old toilet (it stays at your property)", "Installing and connecting the new toilet", "Leak test"],
    photos: [],
  },
  {
    slug: "single-handle-bathroom-faucet-chrome",
    sample: true, category: "bathroom-faucets",
    name: "Single-handle bathroom faucet, chrome",
    brand: "[Brand]", model: "[Model #]", sku: "[SKU]",
    short: "Single-handle bathroom sink faucet with pop-up drain.",
    features: ["Single handle", "Pop-up drain included", "Ceramic disc cartridge"],
    finish: "Chrome", size: "Single hole or 4 in centreset",
    warranty: "Limited lifetime manufacturer", returns: "Returnable if unopened",
    price: 149, install: 120,
    installIncludes: ["Removing your old faucet (it stays at your property)", "Installing the faucet and pop-up drain", "Leak test"],
    photos: [],
  },
  {
    slug: "bathroom-vanity-30-inch-white",
    sample: true, category: "vanities",
    name: "30 in bathroom vanity with top, white",
    brand: "[Brand]", model: "[Model #]", sku: "[SKU]",
    short: "30 inch freestanding vanity with countertop and undermount sink.",
    features: ["Soft-close doors", "Countertop and sink included", "Faucet not included"],
    finish: "White", size: "30 in W x 22 in D",
    warranty: "Manufacturer warranty", returns: "Special order, no returns",
    price: 649, install: 350,
    installIncludes: ["Removing your old vanity (it stays at your property)", "Setting and levelling the new vanity", "Connecting the drain and water supply"],
    photos: [],
  },
  {
    slug: "double-bowl-kitchen-sink-stainless",
    sample: true, category: "kitchen-sinks",
    name: "Double-bowl kitchen sink, stainless steel",
    brand: "[Brand]", model: "[Model #]", sku: "[SKU]",
    short: "Drop-in double-bowl stainless steel kitchen sink.",
    features: ["18-gauge stainless", "Double bowl", "Sound dampening pads"],
    finish: "Stainless steel", size: "33 in x 22 in",
    warranty: "Manufacturer warranty", returns: "Returnable if unopened",
    price: 299, install: 250,
    installIncludes: ["Removing your old sink (it stays at your property)", "Installing the new sink and drain", "Reconnecting the faucet and leak test"],
    photos: [],
  },
  {
    slug: "garbage-disposal-3-4-hp",
    sample: true, category: "garbage-disposals",
    name: "Garbage disposal, 3/4 HP",
    brand: "[Brand]", model: "[Model #]", sku: "[SKU]",
    short: "3/4 HP continuous-feed garbage disposal with quiet grind.",
    features: ["3/4 HP motor", "Continuous feed", "Quiet grind"],
    finish: "Black", size: "Standard 3-bolt mount",
    warranty: "Manufacturer warranty", returns: "Returnable if unopened",
    price: 249, install: 180,
    installIncludes: ["Removing your old disposal if there is one (it stays at your property)", "Mounting and connecting the new disposal", "Testing for leaks and operation"],
    needsOutlet: true,
    photos: [],
  },
  {
    slug: "led-flush-mount-ceiling-light",
    sample: true, category: "light-fixtures",
    name: "LED flush-mount ceiling light, 13 in",
    brand: "[Brand]", model: "[Model #]", sku: "[SKU]",
    short: "Slim LED flush-mount ceiling light with selectable colour temperature.",
    features: ["Integrated LED", "3 colour temperatures", "Dimmable"],
    finish: "White", size: "13 in diameter",
    warranty: "Manufacturer warranty", returns: "Returnable if unopened",
    price: 89, install: 129,
    installIncludes: ["Removing your old fixture (it stays at your property)", "Installing and connecting the new light", "Testing the circuit"],
    electrical: true,
    photos: [],
  },
  {
    slug: "smart-dimmer-switch-wifi",
    sample: true, category: "switches-outlets",
    name: "Smart Wi-Fi dimmer switch",
    brand: "[Brand]", model: "[Model #]", sku: "[SKU]",
    short: "Wi-Fi dimmer switch that works with phone apps and voice assistants.",
    features: ["Works with Alexa and Google", "App schedules", "No hub needed"],
    finish: "White", size: "Single-pole or 3-way",
    warranty: "Manufacturer warranty", returns: "Returnable if unopened",
    price: 59, install: 99,
    installIncludes: ["Removing your old switch (it stays at your property)", "Installing the smart dimmer (neutral wire required)", "Testing that it works"],
    electrical: true,
    photos: [],
  },
];

// ---- Live data from the Google Sheet + Drive photos (src/data/shop-sync.json, refreshed by the "Sync shop" GitHub Action).
// The sheet wins for names, wording, prices and photos; the lists above only fill gaps (and are the fallback if the sync file is empty).
import sync from "./shop-sync.json";
const filled = (v) => v !== undefined && v !== null && v !== "" && !(Array.isArray(v) && v.length === 0);
const syncCats = (sync.categories || []).filter((c) => c.show && c.slug).sort((a, b) => (a.order || 99) - (b.order || 99));
export const shopCategories = syncCats.length
  ? syncCats.map((c) => ({ ...(baseCategories.find((b) => b.slug === c.slug) || {}), slug: c.slug, dept: c.dept, name: c.name, ...(c.intro ? { intro: c.intro } : {}) }))
  : baseCategories;
// Departments: the three above plus any new one used by a shown category (added in the admin panel)
export const shopDepartments = [...baseDepartments];
for (const c of syncCats) if (c.dept && !shopDepartments.some((x) => x.slug === c.dept))
  shopDepartments.push({ slug: c.dept, name: c.deptName || c.dept, intro: `${c.deptName || c.dept}, supplied and installed by our licensed team.`, banner: baseDepartments[0].banner });
const syncProducts = (sync.products || []).filter((p) => p.slug && p.name && p.price != null && p.install != null && shopCategories.some((c) => c.slug === p.category));
export const shopProducts = syncProducts.length
  ? syncProducts.filter((p) => p.show).map((p) => {
      const b = baseProducts.find((x) => x.slug === p.slug) || { sample: false, installIncludes: [] };
      const out = { ...b, slug: p.slug };   // products added in the admin panel have no base entry
      for (const k of ["category", "name", "brand", "model", "short", "features", "finish", "size", "warranty", "returns", "price", "install", "installIncludes", "sku", "variants", "featured"]) if (filled(p[k])) out[k] = p[k];
      out.photos = p.photos?.length ? p.photos.map((f) => f.file) : (b.photos || []);
      out.features = out.features || [];
      out.installIncludes = out.installIncludes?.length ? out.installIncludes
        : ["Removing your old one (it stays at your property)", `Installing and connecting the new ${String(out.name || "product").split(/[–,(]/)[0].trim()}`, "Testing that everything works"];
      if (out.electrical === undefined && shopCategories.find((c) => c.slug === out.category)?.dept === "electrical") out.electrical = true;
      return out;
    })
  : baseProducts;

export const money = (n) => "$" + Number(n).toLocaleString("en-CA", { minimumFractionDigits: 2, maximumFractionDigits: 2 });
export const catOf = (slug) => shopCategories.find((c) => c.slug === slug);
export const deptOf = (slug) => shopDepartments.find((d) => d.slug === slug);
export const catsIn = (dept) => shopCategories.filter((c) => c.dept === dept);
export const productsInDept = (dept) => shopProducts.filter((p) => catOf(p.category)?.dept === dept);
export const productsIn = (slug) => shopProducts.filter((p) => p.category === slug);
// Shown wherever a product has no photo yet
export const NO_PHOTO = `${SITE}/assets/shop/product-photos-coming-soon.webp?v=2`;
export const photoUrl = (p, file) => `${SITE}/assets/shop/${p.slug}/${file}`;

// Simple line icons for categories that have no product photo yet.
const ICONS = {
  "toilets-toilet-seats": '<path d="M7 3h10v6H7zM5 9h14c0 4-3 7-7 7s-7-3-7-7zM9 16l-1 5h8l-1-5"/>',
  "bidets": '<ellipse cx="12" cy="13" rx="7" ry="5"/><path d="M5 13h14M10 7h4v3"/>',
  "shower-panels": '<path d="M7 21V5a2 2 0 0 1 2-2h1M10 3h6M13 6v2M11 10v2M15 10v2M13 13v2"/>',
  "bathroom-faucets": '<path d="M5 21h14M12 21v-8M8 13h8M12 9V5M12 5h5v3"/>',
  "vanities": '<rect x="4" y="9" width="16" height="12" rx="1"/><path d="M4 13h16M12 13v8M9 5h6M12 5v4"/>',
  "kitchen-faucets": '<path d="M6 21h12M10 21v-9a5 5 0 0 1 10 0v2M8 12h4"/>',
  "kitchen-sinks": '<path d="M3 10h18v3a6 6 0 0 1-6 6H9a6 6 0 0 1-6-6zM12 10V6h4"/>',
  "garbage-disposals": '<rect x="7" y="7" width="10" height="13" rx="2"/><path d="M9 3h6v4M10 12h4"/>',
  "light-fixtures": '<path d="M12 3v4M6 11a6 6 0 0 1 12 0zM9 14l-1 2M12 15v2M15 14l1 2"/>',
  "switches-outlets": '<rect x="6" y="3" width="12" height="18" rx="2"/><rect x="10" y="7" width="4" height="10" rx="1"/>',
};
export const catIconSvg = (slug) => `<svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="#0072ce" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">${ICONS[slug] ?? '<rect x="4" y="4" width="16" height="16" rx="3"/>'}</svg>`;
export const catThumb = (catSlug) => { const list = productsIn(catSlug).filter((q) => q.photos.length); const x = list.find((q) => q.featured) || list[0]; return x ? photoUrl(x, x.photos[0]) : null; };

// Filters on listing pages: finish groups and brand label (unknown brands are hidden on the site).
export const finishGroup = (f) => {
  const s = String(f || "").toLowerCase();
  if (/black/.test(s) && /white/.test(s)) return "White";
  if (/black/.test(s)) return "Black";
  if (/gold|brass/.test(s)) return "Gold";
  if (/nickel/.test(s)) return "Brushed Nickel";
  if (/stainless/.test(s)) return "Stainless Steel";
  if (/chrome/.test(s)) return "Chrome";
  if (/white/.test(s)) return "White";
  if (/grey|gray|wood/.test(s)) return "Wood / Grey";
  return "";
};
export const brandLabel = (p) => (p.brand && !/^\[|example/i.test(p.brand) ? p.brand : "");
