// The list of free calculators. Used by the Calculators hub and the "More free calculators" links.
export const calculators = [
  { id: "load", trade: "electrical", slug: "electrical-load-calculator", name: "Electrical Load Calculator", short: "House service size by CEC Rule 8-200, with Ontario Table 39 wire sizes." },
  { id: "vd", trade: "electrical", slug: "voltage-drop-calculator", name: "Voltage Drop Calculator", short: "Volts lost on a long run, and the wire size that stays within 3%." },
  { id: "box", trade: "electrical", slug: "box-fill-calculator", name: "Box Fill Calculator", short: "Pick the box, count the wires, see if it fits (Rule 12-3034)." },
  { id: "conduit", trade: "electrical", slug: "conduit-fill-calculator", name: "Conduit Fill Calculator", short: "How many wires fit in EMT, PVC or rigid conduit." },
  { id: "fixtures", trade: "plumbing", slug: "plumbing-fixture-unit-calculator", name: "Plumbing Fixture Unit Calculator", short: "Add up drainage fixture units and see the drain and stack size." },
  { id: "drain", trade: "plumbing", slug: "drain-pipe-size-calculator", name: "Drain Pipe Size Calculator", short: "Minimum drain and stack size from fixture units and slope." },
  { id: "heater", trade: "plumbing", slug: "water-heater-size-calculator", name: "Water Heater Size Calculator", short: "Tank size, first-hour rating and tankless flow for your home." },
];
