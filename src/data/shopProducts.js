// Shop catalogue. Source of truth: Google Sheet "Fateh Shop – Product Catalogue (Website)".
// SHOP_LIVE = false keeps every shop page out of Google (noindex), out of the sitemap and out of the menu.
// Flip to true only after Fateh approves the shop and real products are in.
export const SHOP_LIVE = false;

export const SITE = "https://fatehplumelec.com";

export const shopCategories = [
  { slug: "toilets-toilet-seats", name: "Toilets & Toilet Seats", intro: "Toilets and seats we supply and install." },
  { slug: "bidets", name: "Bidets", intro: "Bidet seats and attachments, installed by our plumbers." },
  { slug: "shower-panels", name: "Shower Panels", intro: "Shower panels and systems, supplied and installed." },
  { slug: "kitchen-faucets", name: "Kitchen Faucets", intro: "Kitchen faucets with professional installation." },
  { slug: "bathroom-faucets", name: "Bathroom Faucets", intro: "Bathroom faucets with professional installation." },
  { slug: "vanities", name: "Vanities", intro: "Bathroom vanities, supplied and installed." },
];

// price = our product price, install = standard installation price (CAD, before HST).
// photos: file names under /assets/shop/<slug>/ (WebP). Empty = "Photo coming soon".
export const shopProducts = [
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
    installIncludes: ["Removing your old toilet seat", "Installing the bidet seat and water connection", "Leak test and showing you how it works"],
    needsOutlet: true,
    photos: [],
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
    installIncludes: ["Removing and disposing of your old faucet", "Installing and connecting the new faucet", "Leak test and clean-up"],
    photos: [],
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
    installIncludes: ["Removing your old shower head and trim", "Mounting and connecting the shower panel", "Leak test and clean-up"],
    photos: [],
  },
];

export const money = (n) => "$" + Number(n).toLocaleString("en-CA", { minimumFractionDigits: 2, maximumFractionDigits: 2 });
export const catOf = (slug) => shopCategories.find((c) => c.slug === slug);
export const productsIn = (slug) => shopProducts.filter((p) => p.category === slug);
export const photoUrl = (p, file) => `/assets/shop/${p.slug}/${file}`;
