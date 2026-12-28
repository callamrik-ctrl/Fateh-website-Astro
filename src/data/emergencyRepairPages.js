const commonRelated = [
  { title: "Emergency Plumber", href: "emergency-plumber.html", text: "Urgent plumbing help for active leaks, sewer backups, overflowing fixtures, and water damage risk.", link: "View emergency plumber" },
  { title: "Leak Detection", href: "leak-detection.html", text: "Hidden water leaks, ceiling stains, damp drywall, running meters, and pipe leak concerns.", link: "View leak detection" },
  { title: "Pipe Repair", href: "pipe-repair.html", text: "Pipe leak repair, burst pipes, damaged supply lines, frozen pipe concerns, and water pipe repair.", link: "View pipe repair" },
  { title: "Burst Pipe Repair", href: "burst-pipe-repair.html", text: "Burst pipe repair, frozen water pipe leaks, thaw-related leaks, and winter pipe damage.", link: "View burst pipe repair" },
  { title: "Water Service Upgrade", href: "water-service-upgrade.html", text: "Main water line upgrades, low pressure concerns, old service piping, and water supply planning.", link: "View water service upgrade" },
  { title: "Main Drain Backup", href: "main-drain-backup.html", text: "Main drain backing up, basement floor drain backups, sewer backups, and urgent drain service.", link: "View main drain backup" },
  { title: "Drain Cleaning", href: "drain-cleaning.html", text: "Clogged drains, slow drains, recurring blockages, floor drains, and emergency drain cleaning.", link: "One blocked drain? Drain cleaning" },
  { title: "Sewer Line Repair", href: "sewer-line-repair.html", text: "Sewer line repair, sewer repair near me calls, sewer line replacement, and trenchless repair planning.", link: "View sewer repair" },
];

const baseTrust = [
  { title: "Urgency first", text: "We help identify whether the problem needs immediate attention or can be scheduled for the next service window." },
  { title: "Protect the property", text: "Active water, sewage, and unsafe conditions are handled with damage prevention in mind." },
  { title: "Clear repair path", text: "You get practical next steps for repair, inspection, replacement, or emergency service." },
];

const baseServiceArea = {
  eyebrow: "Service coverage",
  title: "Emergency plumber and repair help across Brampton and nearby GTA communities",
  text: "Fateh Plumbing & Electric helps with emergency plumber calls, leak detection, pipe repair, burst pipe repair, water service upgrade planning, and main drain backups from Brampton into nearby service areas.",
  points: ["Brampton", "Mississauga", "Vaughan", "Caledon", "Etobicoke", "Markham"],
};

function makePage(config) {
  return {
    title: config.title,
    description: config.description,
    canonical: config.canonical,
    eyebrow: config.eyebrow,
    h1: config.h1,
    heroText: config.heroText,
    heroImage: config.heroImage || "https://images.unsplash.com/photo-1607472586893-edb57bdc0e39?auto=format&fit=crop&w=900&q=70",
    heroAlt: config.heroAlt || config.h1,
    proof: config.proof,
    trust: config.trust || baseTrust,
    intro: config.intro,
    quickCard: config.quickCard,
    problems: config.problems,
    process: config.process,
    compare: config.compare,
    serviceArea: config.serviceArea || baseServiceArea,
    related: config.related || commonRelated,
    relatedEyebrow: config.relatedEyebrow || "Related emergency and repair services",
    relatedTitle: config.relatedTitle || "Emergency repair service paths",
    proofBand: config.proofBand,
    cta: config.cta,
    faqEyebrow: config.faqEyebrow || "Emergency plumber FAQ",
    faqTitle: config.faqTitle,
    faqs: config.faqs,
    local: config.local || null,
    guide: config.guide || null,
    reviews: config.reviews || null,
  };
}

export const emergencyRepairPages = {
  emergencyPlumbing: makePage({
    title: "24/7 Emergency Plumber in Brampton | Fateh Plumbing",
    description: "Emergency plumber in Brampton, open 24/7. Call 647-980-9211 for active leaks, sewer backups, overflowing toilets or no water, day, night or weekend.",
    canonical: "https://fatehplumelec.com/emergency-plumber.html",
    eyebrow: "Emergency plumber • Open day and night",
    h1: "24/7 Emergency Plumber in Brampton",
    heroText: "Need an emergency plumber in Brampton right now? Call 647-980-9211, day or night. Tell us what is leaking, backing up or overflowing, and we will tell you what to shut off first while we plan the visit.",
    heroImage: "/assets/service-photos/emergency-plumber-sump-pump-flooded-basement-brampton.webp",
    heroAlt: "Emergency plumber checking a sump pump in a flooded Brampton basement",
    proof: ["Open 24/7", "Licensed & insured", "Brampton based"],
    trust: [
      { title: "Day, night, weekend", text: "Call 647-980-9211 at any hour. Active leaks and backups go ahead of booked work." },
      { title: "Help on the phone first", text: "We tell you which valve to close and what to stop using before anyone is at the door." },
      { title: "You know before we fix", text: "We explain the problem and the repair options before the repair starts." },
    ],
    intro: {
      eyebrow: "Urgent plumbing help",
      title: "When to call an emergency plumber",
      paragraphs: [
        "Call an emergency plumber when water or sewage is moving and you cannot stop it, when nobody in the home can use a toilet or tap, or when water is close to outlets, a furnace or the electrical panel. Those problems get worse by the hour, so they should not wait for a normal booking.",
        "Other problems feel urgent but can often be held until morning. If a closed valve stops the leak and there is a second toilet or sink to use, you can usually wait for the next opening. If you are not sure, call and describe it. We will tell you honestly whether it needs someone tonight.",
        "We take emergency calls from houses, basement apartments, condos, rental homes, restaurants and small businesses in Brampton and nearby GTA communities."
      ],
    },
    quickCard: {
      eyebrow: "Need help now?",
      title: "Call an emergency plumber",
      text: "Have these ready: your address, what you see, and whether you could shut the water off.",
      points: ["Water you cannot stop", "Sewage coming up a drain", "No working toilet or no water"],
    },
    problems: {
      eyebrow: "Emergency plumber calls",
      title: "What we are called out for at night",
      items: [
        { title: "Sewage in the basement", text: "Dirty water from a floor drain, shower or basement toilet means the main line is blocked. Stop using water in the whole house.", href: "main-drain-backup.html", link: "Main drain backup" },
        { title: "Toilet that keeps overflowing", text: "Close the valve behind the toilet, or lift the tank lid and push the flapper down. Do not flush again.", href: "clogged-toilet.html", link: "Clogged toilet" },
        { title: "Water through the ceiling", text: "Close the main valve and stop using the bathroom above. The wet spot is not always under the leak.", href: "leak-detection.html", link: "Leak detection" },
        { title: "Leaking water heater", text: "Close the cold valve on top of the tank. A tank that leaks from its body cannot be repaired and needs replacing.", href: "water-heater-repair.html", link: "Water heater repair" },
        { title: "A pipe has split", text: "Close the main valve first and open the lowest tap. The next steps are on our page for this repair.", href: "burst-pipe-repair.html", link: "Burst pipe repair" },
        { title: "Sump pump stopped in the rain", text: "Check that it still has power. If the pit keeps rising, call before the water reaches the floor.", href: "sump-pump-repair.html", link: "Sump pump repair" },
      ],
    },
    process: {
      eyebrow: "How an emergency call works",
      title: "From your call to a dry floor",
      items: [
        { title: "You call", text: "Tell us what is happening and where. We ask if water or sewage is still moving." },
        { title: "We help you shut it off", text: "On the phone we guide you to the right valve, so the damage stops growing." },
        { title: "We find the cause", text: "The plumber checks the fixture, pipe, drain or tank and shows you what failed." },
        { title: "We fix it or make it safe", text: "With the right parts on the van, the repair is done on the first visit. If a part has to be ordered, we make the home safe and plan the rest with you." },
      ],
    },
    guide: {
      eyebrow: "While you wait",
      title: "What to do in a plumbing emergency",
      intro: "Read the block that fits, then call 647-980-9211. A few calm minutes here can save a floor or a ceiling.",
      blocks: [
        {
          title: "The first 10 minutes",
          steps: [
            "Close the small valve at the fixture. Turn it clockwise.",
            "If it does not hold, or you cannot see where the water comes from, close the main valve.",
            "Keep away from water that touches outlets, cords or the electrical panel. Only switch off a breaker if the floor in front of the panel is dry.",
            "Open the lowest cold tap in the house to empty the pipes.",
            "Move rugs, boxes and furniture, and put a bucket under drips.",
            "Take photos before you clean up. Your insurance company will ask for them."
          ],
        },
        {
          title: "Where is the main water valve?",
          paragraphs: [
            "In most Brampton homes it is in the basement, next to the water meter, where the pipe comes in from the street side. In a condo or an apartment it is often in a closet near the laundry or the water heater.",
            "A round handle turns clockwise until it stops. A lever handle turns a quarter, until it stands across the pipe.",
            "If the valve is stuck or broken, do not force it. The Region of Peel can shut the water off at the street. Their number is 905-791-7800."
          ],
        },
        {
          title: "Emergency, or can it wait until morning?",
          paragraphs: ["<strong>Call now:</strong> water you cannot stop, sewage on the floor, no water in the whole house, water near electrical equipment, a leak through a ceiling, or the only toilet out of order."],
          after: "<strong>It can usually wait:</strong> a dripping tap, a running toilet, one slow drain, a leak that stopped when you closed the valve, or low hot water. You can book these for a normal visit with a <a href=\"brampton-plumber.html\">plumber in Brampton</a>.",
        },
        {
          title: "Sewage coming up a drain",
          paragraphs: [
            "Stop every tap, the dishwasher and the washing machine, and do not flush. All of that water goes into the same blocked pipe and comes up at the lowest drain.",
            "Keep children and pets out of the area and wear gloves and boots. Drain cleaner does not help here and makes the water dangerous for you and for the plumber.",
            "If it happens after heavy rain, or more than once, ask us about a <a href=\"backwater-valve.html\">backwater valve</a> after the line is cleared."
          ],
        },
        {
          title: "No water at all",
          paragraphs: [
            "Ask a neighbour first. If their taps are dry too, the problem is in the street and the Region of Peel handles it.",
            "If only your home has no water, check that the main valve is open. In very cold weather a pipe may be frozen. Do not use a torch on it. Our page on <a href=\"burst-pipe-repair.html\">burst pipe repair</a> explains how to thaw a pipe safely."
          ],
        },
        {
          title: "You smell gas near the water heater",
          paragraphs: ["Do not look for the leak and do not touch switches. Leave the house with everyone in it, then call 911 or your gas company from outside. Call a plumber only after they say it is safe."],
        },
        {
          title: "After the emergency",
          points: [
            "Keep the failed part and the invoice for your insurance claim.",
            "Dry walls and floors quickly. Fans and a dehumidifier help in the first day or two.",
            "Ask what caused it. A second call for the same problem usually means that the cause is deeper in the line.",
            "Show everyone at home where the main valve is and test it twice a year."
          ],
        },
      ],
    },
    compare: {
      eyebrow: "24 hour plumber",
      title: "Nights, weekends and holidays in Brampton",
      paragraphs: [
        "Plumbing does not keep office hours. Drains back up when the family is home for a long weekend, water heaters give out on the first cold morning, and storms fill sump pits at two in the morning. Our line is open 24 hours a day, every day of the week.",
        "Brampton neighbourhoods we reach often include Bramalea, Springdale, Castlemore, Heart Lake, Mount Pleasant and Fletcher's Meadow, along with nearby Mississauga, Caledon and Vaughan. Weather and other emergencies can change how soon someone is with you, so we give you a real time on the phone and not a slogan.",
        "We answer in English, Punjabi and Hindi. That matters when a parent or a tenant has to explain a problem in a hurry."
      ],
      cardTitle: "Tell us when you call",
      points: ["Your address and the best entrance", "What is leaking or backing up", "If you could shut the water off", "If water is near outlets or the panel", "If anyone cannot use a toilet"],
    },
    serviceArea: {
      eyebrow: "Where we come out",
      title: "Emergency plumbing calls across Brampton and nearby",
      text: "We are based at 5 Loomis Rd in Brampton. Tell us your address first and we can say right away how soon a plumber can be there.",
      points: ["Brampton", "Mississauga", "Vaughan", "Caledon", "Etobicoke", "Markham"],
    },
    relatedEyebrow: "Know what is wrong?",
    relatedTitle: "Go straight to the repair",
    related: [
      { title: "Burst Pipe Repair", href: "burst-pipe-repair.html", text: "Split, frozen or thawing pipes: first steps and how the repair is done.", link: "Burst pipe repair in Brampton" },
      { title: "Main Drain Backup", href: "main-drain-backup.html", text: "Sewage from a floor drain or several drains that stop at once.", link: "Main drain backup help" },
      { title: "Leak Detection", href: "leak-detection.html", text: "Water you can see, from a place you cannot.", link: "Leak detection in Brampton" },
      { title: "Pipe Repair", href: "pipe-repair.html", text: "Drips, corrosion and old pipes that need a planned repair.", link: "Pipe repair in Brampton" },
    ],
    proofBand: {
      eyebrow: "Why call Fateh",
      title: "Clear help when the floor is wet",
      text: "In an emergency you need three things: the water off, a straight answer, and a repair that lasts.",
      items: [
        { title: "Red Seal certified", text: "Red Seal is the national standard for skilled trades in Canada." },
        { title: "Plumbing and electrical", text: "Water near power is common in basements. We work in both trades." },
        { title: "6-month warranty", text: "Workmanship warranty on completed plumbing work." },
      ],
    },
    reviews: { title: "People who called us in a hurry", text: "Read what customers from Brampton and the GTA write about our visits on Google." },
    cta: { eyebrow: "Open now", title: "Water moving? Call before it spreads", text: "Call 647-980-9211 at any hour. If you can, close the main valve first and tell us what you see.", button: "Call 647-980-9211" },
    faqEyebrow: "Emergency plumber FAQ",
    faqTitle: "Questions people ask an emergency plumber",
    faqs: [
      { q: "Do you really answer at night and on weekends?", a: "Yes. Fateh Plumbing & Electric takes emergency calls 24 hours a day, 7 days a week, at 647-980-9211." },
      { q: "How fast can an emergency plumber get to me in Brampton?", a: "We are based in Brampton and often come the same day you call. Leaks and backups go first. Weather, traffic and other emergencies change the time, so we tell you a real time on the phone." },
      { q: "What counts as a plumbing emergency?", a: "Water you cannot stop, sewage coming up, no water in the whole home, no working toilet, or water near electrical equipment. A leak that stops when you close a valve can usually wait for a normal visit." },
      { q: "Should I shut off the water before I call?", a: "Yes, if you can do it safely. Close the valve at the fixture, or the main valve beside the water meter. If the floor near the electrical panel is wet, stay away and call us first." },
      { q: "What if my main water valve does not close?", a: "Do not force it. The Region of Peel can shut the water off at the street: 905-791-7800. Then we can replace the valve and make the repair." },
      { q: "Will you fix everything on the first visit?", a: "If the parts are on the van, yes. If a part must be ordered or a wall has to dry first, we stop the leak, make the home safe and tell you what comes next." },
      { q: "Can a tenant call you?", a: "Yes. A tenant can call to stop the damage. Please tell the landlord too, because the owner normally has to approve the repair." },
    ],
  }),

  leakDetection: makePage({
    local: {
      "eyebrow": "Leak detection plumber in Brampton",
      "title": "Finding and fixing water leaks in Brampton homes",
      "paragraphs": [
        "Not every leak drips where you can see it. In Brampton homes we often find leaks behind finished basement walls, under bathroom floors, inside kitchen cabinets, around water heaters and on supply lines that run through ceilings. A small hidden leak can soak drywall and flooring for weeks before a stain appears.",
        "Many neighbourhoods such as Springdale, Castlemore and Mount Pleasant have homes with finished basements and second units, so a leak upstairs can show up on a basement ceiling. Older areas like Bramalea and Peel Village can have ageing pipes, valves and fittings that start to weep with age. Cold Brampton winters also put pipes in garages and outside walls at risk of splitting.",
        "We trace the water back to the source, whether that is a fixture, a supply pipe, a drain or a valve, then repair it. If the leak comes from a cracked or corroded line, we can move straight to <a href=\"pipe-repair.html\" style=\"font-weight:700;color:#2563eb;\">pipe repair</a>. If water is spreading fast, call our <a href=\"emergency-plumber.html\" style=\"font-weight:700;color:#2563eb;\">emergency plumber</a> line.",
        "Signs worth a call include a water bill that suddenly goes up, a meter that keeps turning when every tap is off, a musty smell in the basement, bubbling paint, warped baseboards, or a ceiling stain that slowly grows. Taking a photo of the stain or meter and noting when it started helps us narrow down the source faster. Fixing a small leak early is far less disruptive than replacing soaked drywall, flooring and insulation later.",
        "Our licensed and insured plumbers have served Brampton for 10+ years. Call 647-980-9211 for a free on-site assessment, and tell us where you see water, how fast it is moving and whether you can shut it off."
      ],
      "points": [
        "Ceiling stains and damp drywall",
        "Leaks under sinks, vanities and tubs",
        "Water heater and valve leaks",
        "Running water meter with fixtures off",
        "Repair once the source is found"
      ]
    },
    title: "Leak Detection & Repair Brampton | Fateh Plumbing",
    description: "Leak detection in Brampton for hidden pipe leaks, water leak repair, ceiling stains, damp walls, running meters, and urgent plumbing leak service.",
    canonical: "https://fatehplumelec.com/leak-detection.html",
    eyebrow: "Leak detection",
    h1: "Leak Detection & Repair in Brampton",
    heroText: "Water stain on the ceiling, damp drywall, a running meter, or water appearing where it should not? Fateh Plumbing & Electric helps find and repair plumbing leaks in Brampton.",
    heroAlt: "Plumber checking pipework for water leak detection",
    proof: ["Leak detection", "Water leak repair", "Pipe leak repair"],
    intro: {
      eyebrow: "Water leak detection",
      title: "Find the leak before the damage spreads",
      paragraphs: [
        "Some leaks are obvious. Others show up as ceiling stains, bubbling paint, damp flooring, cabinet damage, moldy smell, or a water meter moving when fixtures are off. Leak detection starts by narrowing down whether the source is a fixture, supply pipe, drain, water heater, valve, or hidden line.",
        "Fateh Plumbing & Electric helps with leak detection in Brampton, water leak repair, leak detection near me calls, water leak detection services, pipe leak repair, plumbing leak repair, and urgent leak concerns.",
        "For general household water guidance, customers can review <a href=\"https://www.peelregion.ca/water/\" target=\"_blank\" rel=\"noopener\">Peel Region water resources</a> while arranging plumbing service."
      ],
    },
    quickCard: {
      eyebrow: "Leak happening now?",
      title: "Call for leak detection",
      text: "Tell us where water is showing, whether it is spreading, and whether you can shut it off.",
      points: ["Hidden water leak", "Ceiling stains", "Running water meter"],
    },
    problems: {
      eyebrow: "Leak symptoms",
      title: "Common signs of a plumbing leak",
      items: [
        { title: "Ceiling stain or drip", text: "Water above finished rooms can come from bathroom plumbing, pipe leaks, drains, or a water heater area.", href: "emergency-plumber.html", link: "Emergency plumber" },
        { title: "Damp wall or soft flooring", text: "Moisture behind drywall or under flooring can point to a hidden supply or drain leak.", href: "pipe-repair.html", link: "Pipe repair" },
        { title: "Water meter keeps moving", text: "A meter that moves when fixtures are off can suggest a hidden leak in the plumbing system.", href: "contact.html", link: "Request leak check" },
        { title: "Cabinet or vanity damage", text: "Leaks under sinks can damage cabinets, floors, and nearby drywall before they become obvious.", href: "faucet-repair.html", link: "Faucet repair" },
        { title: "Basement water", text: "Basement water can come from plumbing, drains, sump pump trouble, or foundation water entry.", href: "basement-plumbing.html", link: "Basement plumbing" },
        { title: "Water heater area wet", text: "Moisture near the tank can come from valves, fittings, drain pan, tank condition, or nearby pipework.", href: "water-heater-repair.html", link: "Water heater repair" },
      ],
    },
    process: {
      eyebrow: "How service works",
      title: "From water stain to repair plan",
      items: [
        { title: "Share the symptoms", text: "Tell us where water appears, when it happens, and whether the leak is active." },
        { title: "Control the water", text: "If safe, shutoff steps can help reduce damage before inspection." },
        { title: "Trace the source", text: "The technician checks likely fixtures, pipes, drains, valves, and nearby plumbing." },
        { title: "Repair the cause", text: "The next step may be pipe repair, fixture repair, valve replacement, or drain service." },
      ],
    },
    compare: {
      eyebrow: "Leak source",
      title: "Not every water stain comes from the same place",
      paragraphs: [
        "A ceiling stain below a bathroom might be a toilet seal, tub drain, faucet supply, shower valve, water line, or drain pipe. A wet basement might be plumbing, a sump pump issue, sewer backup, or foundation water entry.",
        "Finding the correct source helps avoid opening the wrong area or replacing the wrong part. The repair should match the leak, not just the visible stain."
      ],
      cardTitle: "Helpful details to share",
      points: ["Where water appears", "Whether it is active now", "Any recent fixture use", "Photos of stains or wet areas"],
    },
    proofBand: {
      eyebrow: "Why call Fateh",
      title: "Leak repair starts with finding the right source",
      text: "Hidden leaks can damage finished areas, so diagnosis and shutoff matter before the repair is planned.",
      items: [
        { title: "Symptom-based checks", text: "Ceilings, walls, cabinets, basements, and meters are reviewed differently." },
        { title: "Emergency awareness", text: "Active leaks are treated as priority when water is spreading." },
        { title: "Repair connection", text: "Leak detection can connect directly to pipe, fixture, valve, or drain repair." },
      ],
    },
    cta: { eyebrow: "Book leak service", title: "Need leak detection in Brampton?", text: "Call Fateh Plumbing & Electric for leak detection, water leak repair, hidden pipe leaks, and urgent plumbing leak service.", button: "Call 647-980-9211" },
    faqTitle: "Common leak detection questions",
    faqs: [
      { q: "What are signs of a hidden plumbing leak?", a: "Ceiling stains, damp drywall, soft flooring, moldy smell, a running meter, higher water bills, or unexplained water can point to a hidden leak." },
      { q: "Is water leak repair an emergency?", a: "It can be urgent if water is spreading, dripping through a ceiling, near electrical areas, or damaging finished spaces." },
      { q: "Can leak detection find a pipe leak behind a wall?", a: "Leak detection helps narrow down likely sources, but access may still be needed to confirm and repair the pipe." },
      { q: "Should I use fixtures before the leak is checked?", a: "If the leak appears after using a fixture, avoid using that fixture until it is inspected." },
      { q: "Can basement water be a plumbing leak?", a: "Yes. Basement water can come from plumbing, drains, sump pump problems, sewer backups, or foundation water entry." },
      { q: "Do you provide leak detection in Brampton?", a: "Yes. Fateh Plumbing & Electric helps with leak detection and water leak repair in Brampton and nearby areas." },
    ],
  }),

  pipeRepair: makePage({
    title: "Pipe Repair & Replacement in Brampton | Fateh Plumbing",
    description: "Pipe repair in Brampton for leaking, corroded and old copper, PEX, Poly-B, Kitec and drain pipes. We show you the options: repair one spot or replace.",
    canonical: "https://fatehplumelec.com/pipe-repair.html",
    eyebrow: "Pipe repair and replacement",
    h1: "Pipe Repair in Brampton",
    heroText: "Pipe repair in Brampton for drips, pinhole leaks, green or rusty joints and old pipes that keep failing. We find the bad section, repair it, and tell you honestly if the rest of the line is worth keeping.",
    heroImage: "/assets/service-photos/bathroom-sink-drain-trap-repair-brampton.webp",
    heroAlt: "Plumber repairing the drain pipe under a bathroom sink",
    proof: ["Copper, PEX and drain pipes", "Repair or replace", "6-month warranty"],
    trust: [
      { title: "One spot or the whole line", text: "You see both options, with what each one means for the next years." },
      { title: "Small openings", text: "We find the leak first, so that walls are opened only where it is needed." },
      { title: "Tested before we go", text: "The water is turned back on and the joints are checked while we are there." },
    ],
    intro: {
      eyebrow: "Leaking or old pipes",
      title: "A small pipe leak is easier to fix than what it does to the house",
      paragraphs: [
        "Most pipe problems start quietly: a green crust on a copper joint, a damp cabinet, a brown ring on the ceiling, a water bill that is higher than last time. The pipe itself is often a short repair. The wet drywall, floor and insulation around it are the expensive part, so it pays to act early.",
        "Fateh Plumbing & Electric repairs water supply pipes and drain pipes in houses, basement apartments, condos and small businesses in Brampton. We repair single leaks, replace bad sections, and plan a full pipe replacement when old pipes leak again and again.",
        "Is water spraying or is the pipe split? Close the main valve and go to <a href=\"burst-pipe-repair.html\">burst pipe repair</a>. Can you see water but no pipe? Start with <a href=\"leak-detection.html\">leak detection</a>."
      ],
    },
    quickCard: {
      eyebrow: "Pipe leaking?",
      title: "Book a pipe repair",
      text: "Send or tell us what the pipe looks like, where it is, and if the leak stops when you close a valve.",
      points: ["Drips and pinhole leaks", "Corroded joints and valves", "Old pipe replacement"],
    },
    problems: {
      eyebrow: "What you may see",
      title: "Signs that a pipe needs repair",
      items: [
        { title: "Green or white crust on copper", text: "Water is slowly getting out at that spot. It may be dry to the touch and still be leaking.", href: "leak-detection.html", link: "Leak detection" },
        { title: "Wet cabinet under a sink", text: "It can be the trap, a supply hose, the shut-off valve or the tap above it.", href: "faucet-repair.html", link: "Faucet repair" },
        { title: "Brown or rusty water", text: "If only the hot side is brown, look at the water heater. If both are, old steel pipe is often the reason.", href: "water-heater-repair.html", link: "Water heater repair" },
        { title: "Weak pressure in the whole home", text: "Old pipes close up from the inside. A half-open valve or a small line from the street does the same.", href: "water-service-upgrade.html", link: "Water service upgrade" },
        { title: "Smell or damp near a drain pipe", text: "A cracked drain or a loose joint leaks only when somebody uses water, so it is easy to miss.", href: "drain-cleaning.html", link: "Drain cleaning" },
        { title: "Banging or rattling pipes", text: "Loose pipes and sudden pressure changes wear out joints over time.", href: "contact.html", link: "Ask about pipe noise" },
      ],
    },
    process: {
      eyebrow: "How a pipe repair works",
      title: "From leak to tested pipe",
      items: [
        { title: "Find the exact spot", text: "We check the pipe, the joints and the valves around the wet area, with the water on and off." },
        { title: "Show you the options", text: "A new fitting, a new section, or a new line. We say which one we would choose and why." },
        { title: "Shut off and repair", text: "We close the water, cut out the bad part and join new pipe that fits the old material." },
        { title: "Test and explain", text: "We turn the water on, check every joint, and show you what was changed." },
      ],
    },
    guide: {
      eyebrow: "Know your pipes",
      title: "Which pipe do you have, and what usually goes wrong?",
      intro: "Look under a sink, beside the water meter or at the water heater. The colour and the feel of the pipe tell you a lot.",
      blocks: [
        {
          title: "Copper",
          paragraphs: ["Orange-brown metal that turns dark with age. Copper lasts for decades, but it can get pinhole leaks and weak solder joints. One leak is a simple repair: we cut out the spot and put in new pipe. Several pinholes in a few years mean that the wall of the pipe is getting thin, and a new line is the better choice."],
        },
        {
          title: "Galvanized steel",
          paragraphs: ["Grey, heavy and threaded at the joints. It is found in older homes. It rusts from the inside, so the first signs are weak pressure and brown water, not a leak. A repair at one joint often starts a leak at the next one. We normally suggest replacing the section, or the whole run when it is easy to reach."],
        },
        {
          title: "Grey plastic: Poly-B",
          paragraphs: ["Poly-B was used in Canadian homes from about 1978 to the mid-1990s. It is bendable grey pipe, sometimes marked PB2110. Chlorine in the water and heat make it brittle from the inside, so it can look fine and still fail. Some insurers ask about it or charge more. If you have it, plan the replacement before a leak plans it for you."],
        },
        {
          title: "Orange and blue: Kitec",
          paragraphs: ["Kitec was installed between 1995 and 2007, and many homes in the newer parts of the GTA were built in those years. Hot lines are orange, cold lines are blue, and the brass fittings are the weak point. Orange or blue alone does not prove that it is Kitec, so look for the name on the pipe or ask us to check."],
        },
        {
          title: "PEX and drain pipes",
          paragraphs: [
            "Red, blue or white PEX is today's normal choice. The pipe is strong. When it leaks, it is mostly at a fitting or where a nail or screw went in.",
            "Drains are black ABS plastic in most homes and cast iron in older ones. ABS cracks at glued joints. Cast iron rusts through along the bottom. A leaking drain is not under pressure, so it drips only when water is used."
          ],
        },
        {
          title: "Repair one spot, or replace the pipe?",
          paragraphs: ["<strong>Repair</strong> makes sense when it is the first leak, the pipe around it is sound, and the damage has a clear reason, like a screw or a loose joint."],
          after: "<strong>Replace</strong> makes sense when leaks keep coming back, the pipe is Poly-B, Kitec or rusty steel, the pressure is weak everywhere, or a wall is already open for a renovation. New pipe is much less work before the tiles and drywall go back on.",
        },
        {
          title: "What you can do before we arrive",
          steps: [
            "Close the valve nearest to the leak, or the main valve beside the water meter.",
            "Open a tap below the leak so that the pressure drops.",
            "Put a bucket or a tray under it and dry the area, so we can see where new water appears.",
            "Take a photo of the pipe and of any printing on it.",
            "Do not tighten an old joint hard. That is how a drip becomes a flood."
          ],
        },
        {
          title: "Is it your pipe or the Region's?",
          paragraphs: [
            "In Peel, the homeowner looks after the water pipe from the property line into the house and all pipes inside. The Region of Peel looks after the part on the street side and the water meter.",
            "Changing or adding plumbing can need a building permit from the City of Brampton. If you plan more than a repair, ask the Building Division first at 905-874-2401."
          ],
        },
      ],
    },
    compare: {
      eyebrow: "Pipe replacement",
      title: "Planning a pipe replacement in a Brampton home",
      paragraphs: [
        "A full replacement sounds bigger than it is. In a home with an unfinished basement, most of the main lines are in plain view and can be changed first. The pipes up to bathrooms and the kitchen come next, often through small openings behind cabinets or closets.",
        "It is smart to do it together with other work. If you are renovating a bathroom or <a href=\"basement-plumbing.html\">finishing a basement</a>, the walls are open anyway. If the pressure is weak at every tap, we also check the line that comes in from the street, because new pipes inside cannot fix a small <a href=\"water-service-upgrade.html\">water service</a>.",
        "We work so that you have water again at the end of the day wherever that is possible, and we tell you before the work starts when the water will be off."
      ],
      cardTitle: "Helpful details to share",
      points: ["The age of the home, if you know it", "Colour and material of the pipe", "Where it leaks, and since when", "Earlier leaks or repairs", "A photo of the pipe"],
    },
    serviceArea: {
      eyebrow: "Service coverage",
      title: "Pipe repair across Brampton and nearby communities",
      text: "We repair pipes in older homes around Downtown Brampton, Peel Village and Bramalea and in newer ones in Springdale, Castlemore, Mount Pleasant and Credit Valley.",
      points: ["Brampton", "Mississauga", "Vaughan", "Caledon", "Etobicoke", "Markham"],
    },
    relatedEyebrow: "Close to this repair",
    relatedTitle: "Not sure that it is the pipe?",
    related: [
      { title: "Leak Detection", href: "leak-detection.html", text: "When you see the water, but not where it comes from.", link: "Leak detection in Brampton" },
      { title: "Burst Pipe Repair", href: "burst-pipe-repair.html", text: "A pipe that has split or frozen, with water running.", link: "Burst pipe repair in Brampton" },
      { title: "Water Service Upgrade", href: "water-service-upgrade.html", text: "A small or old line from the street that gives weak pressure.", link: "Water service upgrade" },
      { title: "Sewer Line Repair", href: "sewer-line-repair.html", text: "Damaged drain pipe under the floor or in the yard.", link: "Sewer line repair" },
    ],
    proofBand: {
      eyebrow: "Why call Fateh",
      title: "The right repair, not the biggest one",
      text: "You get a clear answer: what failed, what we can repair today, and what can wait.",
      items: [
        { title: "Red Seal certified", text: "Plumbing work by a Red Seal certified trade." },
        { title: "Free on-site assessment", text: "We look at the pipe and explain the price before any work starts." },
        { title: "Workmanship warranty", text: "6 months on completed plumbing work." },
      ],
    },
    reviews: { title: "What customers say after the repair", text: "Read what people in Brampton and the GTA write about our plumbing work on Google." },
    cta: { eyebrow: "Book pipe repair", title: "Found a drip or a rusty joint?", text: "Tell us where it is and what the pipe looks like. We will help you decide between a small repair and a new section.", button: "Call 647-980-9211" },
    faqEyebrow: "Pipe repair FAQ",
    faqTitle: "Common questions about pipe repair",
    faqs: [
      { q: "Can you repair just the leaking part of a pipe?", a: "Often, yes. If the pipe around the leak is sound, we cut out the bad section and join new pipe. If it leaks in several places, replacing the line is the better choice." },
      { q: "How long does a pipe repair take?", a: "A leak that is easy to reach is usually a single visit. A pipe behind tiles or in a ceiling takes longer, because the wall has to be opened first." },
      { q: "Do you have to open the wall?", a: "Only if the pipe is behind it. We find the spot first, so the opening is as small as possible. Close the wall only after the repair is tested and dry." },
      { q: "How do I know if I have Poly-B or Kitec pipes?", a: "Poly-B is grey, bendable plastic, used from about 1978 to the mid-1990s. Kitec is orange and blue with brass fittings, used from 1995 to 2007. Send us a photo and we will tell you what it looks like." },
      { q: "Is repair tape or epoxy a real fix?", a: "No. It can slow a drip until we arrive, but it does not hold pressure for long, and it can hide a leak that is getting worse." },
      { q: "Do you repair drain pipes too?", a: "Yes. We repair ABS and cast iron drain pipes under sinks, in basements and behind walls. For a pipe under the floor or in the yard, see our sewer line repair page." },
      { q: "Why does my copper pipe have green spots?", a: "Green or white crust shows where water has slowly come out and dried. It is an early sign of a leak and a good time to repair it." },
    ],
  }),

  burstPipeRepair: makePage({
    title: "Burst Pipe Repair in Brampton, 24/7 | Fateh Plumbing",
    description: "Burst pipe repair in Brampton, 24/7. Shut the main valve, then call 647-980-9211. We repair split and frozen pipes and check the line before we leave.",
    canonical: "https://fatehplumelec.com/burst-pipe-repair.html",
    eyebrow: "Burst and frozen pipes",
    h1: "Burst Pipe Repair in Brampton",
    heroText: "Burst pipe? Close the main water valve now, then call 647-980-9211. We repair split and frozen pipes in Brampton homes and businesses, replace the damaged section, and test it before the wall is closed.",
    heroImage: "/assets/service-photos/new-construction-plumbing-rough-in-brampton.webp",
    heroAlt: "Plumber checking water pipes with a pressure gauge",
    proof: ["Open 24/7", "Copper and PEX", "Tested under pressure"],
    trust: [
      { title: "Water off first", text: "We help you find the main valve on the phone, before anyone is on the way." },
      { title: "New pipe, not a patch", text: "The split section is cut out and replaced with new pipe." },
      { title: "The cause as well", text: "We look for why it burst, so that it does not happen again next winter." },
    ],
    intro: {
      eyebrow: "Split or frozen pipe",
      title: "Stop the water, then save the house",
      paragraphs: [
        "A pipe under pressure does not drip when it splits. It runs, inside a wall or above a ceiling, until somebody closes the main valve. That is why the first five minutes matter more than anything that comes later.",
        "In Brampton most burst pipes come from the cold. Water expands when it freezes, the pressure between the ice and the closed tap goes up, and the pipe opens at its weakest point. You often notice nothing until the ice melts and the water starts to run.",
        "Cold is not the only reason. Old copper with thin walls, plastic pipes like Poly-B and Kitec, very high water pressure, and a screw from a new shelf can all open a pipe in July. If yours is only dripping, our page on <a href=\"pipe-repair.html\">pipe repair</a> is the better place to start."
      ],
    },
    quickCard: {
      eyebrow: "Pipe burst?",
      title: "Call for burst pipe repair",
      text: "Close the main valve beside the water meter. Then tell us which room is wet and if the pipe can be seen.",
      points: ["Split copper or plastic pipe", "Pipe that leaks after thawing", "Frozen pipe with no water"],
    },
    problems: {
      eyebrow: "How a burst pipe shows itself",
      title: "Signs of a burst pipe you cannot see",
      items: [
        { title: "Pressure drops at every tap", text: "Water is leaving the line before it reaches you. Close the main valve and check the basement ceiling.", href: "leak-detection.html", link: "Leak detection" },
        { title: "Hissing or running water in a wall", text: "Turn off every tap and listen. If you still hear it, water is running where it should not.", href: "leak-detection.html", link: "Find the leak" },
        { title: "The water meter keeps turning", text: "With all taps closed it should stand still. If it moves, you have a leak on your side.", href: "leak-detection.html", link: "Check for hidden leaks" },
        { title: "A bulge in the ceiling or paint", text: "Water is collecting above it. Stay out from under it and put a bucket below before you call.", href: "emergency-plumber.html", link: "Emergency plumber" },
        { title: "One tap dry on a freezing day", text: "The pipe to that tap may be frozen and not yet split. This is the best moment to act.", href: "contact.html", link: "Ask about a frozen pipe" },
        { title: "Garage or outside tap leaks in spring", text: "The pipe froze in winter and opened behind the wall. You see it at the first use of the hose.", href: "pipe-repair.html", link: "Pipe repair" },
      ],
    },
    process: {
      eyebrow: "The repair",
      title: "How we repair a burst pipe",
      items: [
        { title: "Shut off and drain", text: "We make sure the line is closed and empty, so that the work area stays dry." },
        { title: "Find every split", text: "A frozen pipe can open in more than one place. We check the whole cold stretch, not only the wet spot." },
        { title: "Replace the section", text: "We cut back to sound pipe and join new copper or PEX with fittings that match." },
        { title: "Pressure on, wall open", text: "We test with the water on and look at each joint before anything is closed up." },
      ],
    },
    guide: {
      eyebrow: "Burst pipe guide",
      title: "What to do, step by step",
      intro: "For homeowners, tenants and anyone who has just come home to water on the floor.",
      blocks: [
        {
          title: "Pipe burst: do this now",
          steps: [
            "Close the main water valve. It is usually in the basement beside the water meter.",
            "Do not walk through water that touches outlets, cords or the panel. If the panel is dry and easy to reach, switch off power to the wet rooms.",
            "Open the cold taps, the lowest one first, to empty the pipes. Then flush the toilets once.",
            "If the hot side has burst, turn the water heater to pilot or off, so that it does not heat an empty tank.",
            "Catch what still drips, move what you can, and lift furniture off the floor.",
            "Take photos and short videos before you clean. Then call us at 647-980-9211."
          ],
        },
        {
          title: "Frozen, but not burst yet",
          paragraphs: ["If a tap gives only a trickle on a very cold day, you may still save the pipe."],
          steps: [
            "Open the frozen tap a little, so that melting water has a way out.",
            "Warm the pipe with a hair dryer, a warm towel or a small heater at a safe distance. Start at the tap and work back.",
            "Never use a torch, a barbecue lighter or boiling water. That starts fires and cracks pipes.",
            "Watch the pipe while it thaws. If it leaks, close the main valve."
          ],
          after: "If the frozen part is inside a wall or you cannot find it, call before it lets go.",
        },
        {
          title: "Where pipes burst in Brampton homes",
          points: [
            "Pipes to an outside tap that was not shut off and drained in the fall",
            "The garage ceiling, below a bedroom or bathroom",
            "Kitchen sinks on an outside wall, with the cabinet doors closed",
            "Cold rooms and unheated corners of the basement",
            "Bathrooms over a porch or a bay window",
            "Rental units and houses that stood empty over the holidays"
          ],
        },
        {
          title: "How long will the water be off?",
          paragraphs: [
            "Only as long as the repair takes, if the pipe can be reached. A split in an open basement ceiling is quick to replace. A pipe behind tiles or in a finished ceiling needs an opening first.",
            "When the damaged line serves only one part of the house, we can often cap it. Then the rest of the home has water while the wall dries and the final repair is planned."
          ],
        },
        {
          title: "Will insurance pay for a burst pipe?",
          paragraphs: [
            "Many home policies cover water damage that is sudden and accidental. They often do not cover a slow leak that was there for months, and there can be special rules for frozen pipes when nobody was home, like keeping the heat on or having someone check the house.",
            "Only your insurance company can tell you what your policy covers. Call them early, keep the broken piece of pipe and the invoice, and ask us to write on it what failed and what was replaced."
          ],
        },
        {
          title: "Dry it properly",
          paragraphs: ["Wet drywall and insulation hold water long after the floor looks dry. Open the area, run fans and a dehumidifier, and lift wet carpet. Do not close the wall until it is dry and the new pipe has been tested. For a large amount of water, a water damage company can dry the house with stronger equipment while we do the plumbing."],
        },
        {
          title: "Before next winter",
          points: [
            "Close the inside valve for each outside tap in the fall, then open the tap outside to drain it.",
            "Take the hose off. A connected hose keeps water in the pipe.",
            "Insulate pipes in the garage, the cold room and along outside walls.",
            "On very cold nights, open the sink cabinet doors and let a tap run in a thin stream.",
            "Keep the heat on when you travel, and ask someone to check the house.",
            "Test the main valve twice a year, so that it turns when you need it."
          ],
          after: "There is more in our article on <a href=\"/blog/frozen-pipes-brampton.html\">frozen pipes in Brampton</a>.",
        },
      ],
    },
    compare: {
      eyebrow: "Repair or replace",
      title: "When one burst is a warning for the whole line",
      paragraphs: [
        "A single split in a cold corner is a local problem. We replace that piece, and then we move or insulate the pipe so that it stays warm.",
        "It is different when the pipe itself is worn out. Copper with several pinholes, grey Poly-B and orange and blue Kitec can burst again a metre further along. In that case we show you the pipe we took out and explain what a <a href=\"pipe-repair.html\">pipe replacement</a> would include. You decide, and nothing has to be settled on the night of the leak."
      ],
      cardTitle: "Tell us when you call",
      points: ["Is the main valve closed?", "Which room is wet?", "Can you see the pipe?", "Was that area very cold?", "Is water near outlets or the panel?"],
    },
    serviceArea: {
      eyebrow: "Service coverage",
      title: "Burst pipe repair across Brampton and nearby communities",
      text: "From Bramalea and Heart Lake to Springdale, Castlemore and Mount Pleasant. Call with your address and we will tell you how soon we can be there.",
      points: ["Brampton", "Mississauga", "Vaughan", "Caledon", "Etobicoke", "Markham"],
    },
    relatedEyebrow: "Next to this repair",
    relatedTitle: "Other help you may need",
    related: [
      { title: "Emergency Plumber", href: "emergency-plumber.html", text: "Sewage, overflowing toilets and other problems that cannot wait.", link: "24/7 emergency plumber in Brampton" },
      { title: "Pipe Repair", href: "pipe-repair.html", text: "Drips, corroded joints and replacement of old pipes.", link: "Pipe repair in Brampton" },
      { title: "Leak Detection", href: "leak-detection.html", text: "Find water behind walls, floors and ceilings.", link: "Leak detection in Brampton" },
      { title: "Water Service Upgrade", href: "water-service-upgrade.html", text: "The line from the street and a main valve that does not close.", link: "Water service upgrade" },
    ],
    proofBand: {
      eyebrow: "Why call Fateh",
      title: "A pipe that holds, and a reason why it broke",
      text: "A clamp stops the water for a while. A repair replaces the pipe and deals with the cause.",
      items: [
        { title: "Open 24/7", text: "Pipes burst at night and on weekends. Our line is open then too." },
        { title: "Licensed and insured", text: "Red Seal certified plumbing work in your home." },
        { title: "6-month warranty", text: "Workmanship warranty on the completed repair." },
      ],
    },
    reviews: { title: "What customers say about our repairs", text: "Read what people in Brampton and the GTA write about us on Google." },
    cta: { eyebrow: "Main valve closed?", title: "Call now and we will take it from there", text: "Tell us which room is wet and whether you can see the pipe. We are open 24 hours, every day.", button: "Call 647-980-9211" },
    faqEyebrow: "Burst pipe FAQ",
    faqTitle: "Common questions about burst pipe repair",
    faqs: [
      { q: "What should I do first when a pipe bursts?", a: "Close the main water valve beside the water meter. Stay away from water near outlets or the panel. Then open the lowest tap to drain the pipes, take photos, and call 647-980-9211." },
      { q: "Can a burst pipe be repaired, or must it be replaced?", a: "The split piece is replaced, not patched. The rest of the line can stay if it is in good shape. If the pipe is thin, corroded, Poly-B or Kitec, we will show you why a longer replacement makes sense." },
      { q: "Does a frozen pipe always burst?", a: "No. Many frozen pipes thaw without damage. The risk is highest when the tap is closed and the pressure has nowhere to go, so open the tap and warm the pipe gently." },
      { q: "Why did my pipe start to leak only after the thaw?", a: "The ice split the pipe and also plugged it. When it melted, the water had a way out. Close the main valve and look for a second split nearby." },
      { q: "Can I use tape or a clamp on a burst pipe?", a: "Only to slow the water until the main valve is closed. A pipe that has split under pressure needs a new section." },
      { q: "Do you come out at night for a burst pipe in Brampton?", a: "Yes. We take calls 24 hours a day at 647-980-9211. Closing the main valve before you call keeps the damage small." },
      { q: "How do I stop pipes from freezing?", a: "Drain outside taps in the fall, insulate pipes in cold areas, keep cabinet doors open on very cold nights, and keep the heat on when you are away." },
    ],
  }),

  mainDrainBackup: makePage({
    title: "Main Drain Backup Brampton | Fateh Plumbing",
    description: "Main drain backup Brampton service for sewer smell, basement backups, and slow whole-home drainage. 24/7 emergency help.",
    canonical: "https://fatehplumelec.com/main-drain-backup.html",
    eyebrow: "Main drain backup",
    h1: "Main Drain Backup Brampton",
    heroText: "Dirty water coming up from a basement floor drain, tub, toilet, or laundry drain can point to a main drain backup or sewer line concern that needs fast attention.",
    heroAlt: "Emergency plumber helping with main drain backup",
    proof: ["Main drain backup", "Basement drain backup", "Sewer backup help"],
    intro: {
      eyebrow: "Basement main drain backup",
      title: "When the main drain backs up, stop using water and call for help",
      paragraphs: [
        "A main drain backup can push dirty water or sewage into lower-level fixtures such as basement floor drains, tubs, showers, toilets, and laundry areas. It can come from a blockage, grease, roots, damaged sewer pipe, heavy use, or a sewer line issue.",
        "Fateh Plumbing & Electric helps with main drain backup, basement main drain backup, main drain backing up in basement, main sewer line backup, main plumbing line backed up, plumbing main line backup, and emergency drain service in Brampton.",
        "If sewage or dirty water is backing up, stop using toilets, sinks, showers, laundry, and dishwasher until the drain is checked.",
        "For municipal water and wastewater information, customers can also review <a href=\"https://www.peelregion.ca/water/\" target=\"_blank\" rel=\"noopener\">Peel Region water resources</a>."
      ],
    },
    quickCard: {
      eyebrow: "Drain backing up?",
      title: "Call before using more water",
      text: "Tell us which lower fixtures are backing up and whether sewage or standing water is present.",
      points: ["Main sewer line backup", "Basement floor drain", "Emergency drain service"],
    },
    problems: {
      eyebrow: "Backup signs",
      title: "Common main drain backup symptoms",
      items: [
        { title: "Basement floor drain backing up", text: "Water from a floor drain can point to main drain or sewer line trouble.", href: "basement-plumbing.html", link: "Basement plumbing" },
        { title: "Toilet bubbles or gurgles", text: "Gurgling fixtures can happen when the main line is restricted or air is trapped.", href: "clogged-toilet.html", link: "Clogged toilet" },
        { title: "Tub or shower fills with dirty water", text: "Lower fixtures may show the first signs of a main sewer line backup.", href: "drain-cleaning.html", link: "Drain cleaning" },
        { title: "Several drains slow at once", text: "Multiple slow drains can suggest a main plumbing line backup instead of one fixture clog.", href: "sewer-line-repair.html", link: "Sewer line repair" },
        { title: "Sewer odour", text: "Odour near drains or lower fixtures may be tied to backup, trap, vent, or sewer line issues.", href: "sewer-camera-inspection.html", link: "Camera inspection" },
        { title: "Backup keeps returning", text: "Recurring backups may need camera inspection or sewer line repair planning.", href: "sewer-camera-inspection.html", link: "Inspect the line" },
      ],
    },
    process: {
      eyebrow: "How service works",
      title: "From backed-up drain to a clear next step",
      items: [
        { title: "Stop water use", text: "Using more fixtures can push more water into the backed-up line." },
        { title: "Identify affected fixtures", text: "We ask which drains are backing up and whether sewage or dirty water is visible." },
        { title: "Clear or inspect", text: "The next step may be drain clearing, sewer camera inspection, or sewer line repair planning." },
        { title: "Prevent repeat backups", text: "Recurring problems may need deeper inspection, repair, or replacement options." },
      ],
    },
    compare: {
      eyebrow: "Drain vs sewer",
      title: "Main drain backup is different from one clogged sink",
      paragraphs: [
        "One clogged sink or toilet may be a fixture-level blockage. A main drain backup affects multiple fixtures or lower-level drains and can involve the sewer line.",
        "The repair path may start with emergency drain cleaning, but recurring backups can require sewer camera inspection or sewer line repair."
      ],
      cardTitle: "Helpful details to share",
      points: ["Which fixtures are backing up", "Dirty water or clear water", "Basement floor drain involved", "Has this happened before?"],
    },
    proofBand: {
      eyebrow: "Why call Fateh",
      title: "Main drain backups need the right order of service",
      text: "A backup may need immediate clearing, but repeat backups should be checked for deeper sewer line causes.",
      items: [
        { title: "Urgent support", text: "Dirty water and sewage backups are treated as priority plumbing concerns." },
        { title: "Drain and sewer view", text: "We connect main drain symptoms with sewer line repair and camera inspection when needed." },
        { title: "Basement protection", text: "Lower fixtures, floor drains, and laundry areas are reviewed carefully." },
      ],
    },
    cta: { eyebrow: "Book main drain service", title: "Main drain backing up in Brampton?", text: "Call Fateh Plumbing & Electric for main drain backup, basement drain backup, sewer backup help, and emergency drain service.", button: "Call 647-980-9211" },
    faqTitle: "Common main drain backup questions",
    faqs: [
      { q: "What should I do if the main drain backs up?", a: "Stop using water, avoid flushing toilets or running laundry, keep away from sewage, and call for plumbing service." },
      { q: "Why is my basement floor drain backing up?", a: "It may be a main drain blockage, sewer line restriction, roots, grease buildup, or a damaged sewer line." },
      { q: "Is main drain backup an emergency?", a: "Yes, especially when sewage or dirty water is entering the basement or lower fixtures." },
      { q: "Can drain cleaning fix a main drain backup?", a: "Often it can restore flow, but recurring backups may need sewer camera inspection or sewer line repair." },
      { q: "Why do multiple drains back up at once?", a: "Multiple fixtures backing up together can point to a main plumbing line or sewer line issue." },
      { q: "Do you help with main drain backup in Brampton?", a: "Yes. Fateh Plumbing & Electric helps with main drain backup and sewer backup concerns in Brampton and nearby areas." },
    ],
  }),
};
