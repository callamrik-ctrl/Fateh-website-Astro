// Shop catalogue. Source of truth: Google Sheet "Fateh Shop – Product Catalogue (Website)".
// SHOP_LIVE = false keeps every shop page out of Google (noindex), out of the sitemap and out of the menu.
// Flip to true only after Fateh approves the shop and real products are in.
export const SHOP_LIVE = false;

export const SITE = "https://fatehplumelec.com";

// Departments: top level of the shop. banner = sample photo until Fateh supplies the final banners.
export const shopDepartments = [
  { slug: "bathroom", name: "Bathroom", intro: "Toilets, bidets, shower panels, faucets and vanities, supplied and installed.", banner: "/assets/service-photos/bidet-installation-brampton.webp" },
  { slug: "kitchen", name: "Kitchen", intro: "Kitchen faucets, sinks and garbage disposals, supplied and installed.", banner: "/assets/service-photos/kitchen-sink-installation-brampton.webp" },
  { slug: "electrical", name: "Electrical & Lighting", intro: "Light fixtures, switches and outlets, installed by our licensed electricians.", banner: "/assets/service-photos/electrical-panel-upgrade-brampton.webp" },
];

export const shopCategories = [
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
    installIncludes: ["Removing and disposing of your old faucet", "Installing and connecting the new faucet", "Leak test and clean-up"],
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
    installIncludes: ["Removing your old shower head and trim", "Mounting and connecting the shower panel", "Leak test and clean-up"],
    photos: ["shower-panel-rain-massage-1.webp"],
  },
];

export const money = (n) => "$" + Number(n).toLocaleString("en-CA", { minimumFractionDigits: 2, maximumFractionDigits: 2 });
export const catOf = (slug) => shopCategories.find((c) => c.slug === slug);
export const deptOf = (slug) => shopDepartments.find((d) => d.slug === slug);
export const catsIn = (dept) => shopCategories.filter((c) => c.dept === dept);
export const productsInDept = (dept) => shopProducts.filter((p) => catOf(p.category)?.dept === dept);
export const productsIn = (slug) => shopProducts.filter((p) => p.category === slug);
export const photoUrl = (p, file) => `/assets/shop/${p.slug}/${file}`;
