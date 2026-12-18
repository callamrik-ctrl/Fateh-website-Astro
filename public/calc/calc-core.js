/* Fateh Plumbing & Electric – calculator maths (no page code here, so it can be tested on its own).
   Every result is an estimate. Final sizing is done by a licensed contractor and the inspector. */
(function (root, factory) {
  if (typeof module === "object" && module.exports) module.exports = factory();
  else root.FatehCalc = factory();
})(typeof self !== "undefined" ? self : this, function () {
  "use strict";

  const FT2_PER_M2 = 10.7639;
  const FT_PER_M = 3.28084;
  const round = (n, d = 0) => { const f = Math.pow(10, d); return Math.round(n * f) / f; };

  /* ---------------- Electrical: single dwelling load (CEC Rule 8-200) ---------------- */
  // Standard service / breaker sizes used for a house
  const SERVICE_SIZES = [60, 100, 125, 150, 200, 225, 320, 400];

  // CEC Table 2 (copper) and Table 4 (aluminum), 75 °C column, not more than 3 conductors in a raceway or cable
  const AMPACITY_75 = {
    cu: [["14 AWG", 20], ["12 AWG", 25], ["10 AWG", 35], ["8 AWG", 50], ["6 AWG", 65], ["4 AWG", 85], ["3 AWG", 100], ["2 AWG", 115], ["1 AWG", 130], ["1/0 AWG", 150], ["2/0 AWG", 175], ["3/0 AWG", 200], ["4/0 AWG", 230], ["250 kcmil", 255], ["300 kcmil", 285], ["350 kcmil", 310], ["400 kcmil", 335], ["500 kcmil", 380], ["600 kcmil", 420], ["750 kcmil", 475]],
    al: [["12 AWG", 20], ["10 AWG", 30], ["8 AWG", 40], ["6 AWG", 50], ["4 AWG", 65], ["3 AWG", 75], ["2 AWG", 90], ["1 AWG", 100], ["1/0 AWG", 120], ["2/0 AWG", 135], ["3/0 AWG", 155], ["4/0 AWG", 180], ["250 kcmil", 205], ["300 kcmil", 230], ["350 kcmil", 250], ["400 kcmil", 270], ["500 kcmil", 310], ["600 kcmil", 340], ["750 kcmil", 385]],
  };

  // Ontario Electrical Safety Code amendment: Rule 4-004 26) and Table 39 (90 °C insulated service conductors, single dwellings).
  // The calculated load may be up to 5% over the "max load" column.
  const OESC_TABLE_39 = [
    { ocp: 100, cu: "3 AWG", cuMax: 100, al: "2 AWG", alMax: 90 },
    { ocp: 125, cu: "2 AWG", cuMax: 115, al: "1/0 AWG", alMax: 120 },
    { ocp: 200, cu: "2/0 AWG", cuMax: 175, al: "4/0 AWG", alMax: 180 },
    { ocp: 225, cu: "3/0 AWG", cuMax: 200, al: "250 kcmil", alMax: 205 },
    { ocp: 400, cu: "500 kcmil", cuMax: 380, al: "700 kcmil", alMax: 375 },
  ];

  function minConductor(metal, amps) {
    const row = AMPACITY_75[metal].find(([, a]) => a >= amps);
    return row ? row[0] : "Parallel conductors needed";
  }

  function table39(ocp, amps) {
    // Only the row for this exact overcurrent rating counts, and only when the calculated load
    // is within that row's max load (plus the 5% the table note allows). Otherwise use CEC Table 2 / Table 4.
    const row = OESC_TABLE_39.find((r) => r.ocp === ocp);
    const pick = (key) => {
      if (!row) return { size: null, reason: "Table 39 has no " + ocp + " A row" };
      if (amps > row[key + "Max"] * 1.05 + 1e-9) return { size: null, reason: "the load is more than " + row[key + "Max"] + " A + 5% for " + row[key] };
      return { size: row[key], ocp: row.ocp, max: row[key + "Max"] };
    };
    return { cu: pick("cu"), al: pick("al") };
  }

  /**
   * in: {
   *   areaUnit: "m2"|"ft2", mainArea (ground + upper floors), basementArea (basement more than 1.8 m high),
   *   baseboardKw (room heaters), furnaceKw (electric furnace / duct heater / thermal storage),
   *   heatPumpW (heat pump, W), acW (air conditioner only, W), interlocked (true = heating and cooling never run at the same time),
   *   ranges: [W, ...] (electric ranges; the first one is the range, more ranges count as other loads) or rangeW, tanklessW (tankless water heaters), spaW (hot tub/spa/pool heater/steamer),
   *   evW (EV charger), evems (true = EV load controlled by an energy management system),
   *   otherLoads: [{ name, w }]  (each load over 1500 W not listed above: dryer, tank water heater, 2nd range, sauna ...)
   * }
   */
  const n0 = (x) => Math.round(x).toLocaleString("en-CA");
  function areaText(inp) {
    const ft = inp.areaUnit === "ft2", u = ft ? " sq ft" : " m²";
    const m = Math.max(0, +inp.mainArea || 0), b = Math.max(0, +inp.basementArea || 0);
    const tot = m + 0.75 * b;
    const parts = [];
    if (m) parts.push(n0(m) + u);
    if (b) parts.push(n0(b) + u + " basement × 75% = " + n0(0.75 * b) + u);
    let t = parts.join(" + ");
    if (m && b) t += ", total " + n0(tot) + u;
    if (ft) t += " (" + round(tot / FT2_PER_M2, 1) + " m²)";
    return t || "0" + u;
  }
  function dwellingLoad(inp) {
    const toM2 = (v) => (inp.areaUnit === "ft2" ? (+v || 0) / FT2_PER_M2 : +v || 0);
    const main = Math.max(0, toM2(inp.mainArea));
    const base = Math.max(0, toM2(inp.basementArea));
    const living = main + 0.75 * base; // Rule 8-110
    const steps = [];

    // (a)(i) and (ii) basic load
    let basic = living > 0 ? 5000 : 0;
    if (living > 90) basic += 1000 * Math.ceil((living - 90) / 90 - 1e-9);
    steps.push({ key: "basic", label: "Basic load: " + areaText(inp), w: basic, rule: "8-200(1)(a)(i)-(ii)" });

    // (a)(iii) heating and air conditioning
    const bb = Math.max(0, +inp.baseboardKw || 0) * 1000;
    const furnace = Math.max(0, +inp.furnaceKw || 0) * 1000;
    const bbDemand = Math.min(bb, 10000) + 0.75 * Math.max(0, bb - 10000); // Rule 62-118(3)
    // A heat pump heats and cools, so it counts on both sides. It never does both at once, so it is only added once.
    const hp = Math.max(0, +inp.heatPumpW || 0);
    const ac = Math.max(0, +inp.acW || 0);
    const heat = bbDemand + furnace + hp;
    const cool = ac + hp;
    let heatCool;
    if (inp.interlocked) heatCool = Math.max(heat, cool); // Rule 8-106(3)
    else heatCool = heat + ac;
    if (heat || cool) steps.push({ key: "heat", label: inp.interlocked ? "Heating or cooling, whichever is larger" : "Heating plus cooling", w: heatCool, rule: "8-200(1)(a)(iii), 62-118(3), 8-106(3)" });

    // (a)(iv) range: the first electric range. Any more ranges count with the other loads in (vii).
    const ranges = (inp.ranges || (inp.rangeW ? [inp.rangeW] : [])).map((w) => Math.max(0, +w || 0)).filter((w) => w > 0);
    const range = ranges.length ? ranges[0] : 0;
    const extraRanges = ranges.slice(1);
    const hasRange = range > 0;
    const rangeDemand = hasRange ? 6000 + 0.4 * Math.max(0, range - 12000) : 0;
    if (hasRange) steps.push({ key: "range", label: "Electric range", w: rangeDemand, rule: "8-200(1)(a)(iv)" });

    // (a)(v) tankless water heaters, pool / hot tub / spa / steamer heaters at 100%
    const v = Math.max(0, +inp.tanklessW || 0) + Math.max(0, +inp.spaW || 0);
    if (v) steps.push({ key: "v", label: "Tankless water heater, hot tub, pool or spa heater", w: v, rule: "8-200(1)(a)(v)" });

    // (a)(vi) EV charger at 100%, unless an energy management system controls it (Rules 8-106 and 8-500, EVEMS)
    const ev = Math.max(0, +inp.evW || 0);
    if (ev) steps.push({ key: "ev", label: inp.evems ? "EV charger (controlled by energy management, not added)" : "EV charger", w: inp.evems ? 0 : ev, rule: inp.evems ? "8-106, 8-500" : "8-200(1)(a)(vi)" });

    // (a)(vii) other loads over 1500 W
    const others = (inp.otherLoads || []).map((o) => Math.max(0, +o.w || 0)).concat(extraRanges).filter((w) => w > 1500);
    const otherTotal = others.reduce((s, w) => s + w, 0);
    let otherDemand = 0;
    if (hasRange) otherDemand = 0.25 * otherTotal;
    else otherDemand = Math.min(otherTotal, 6000) + 0.25 * Math.max(0, otherTotal - 6000);
    if (otherTotal) steps.push({ key: "other", label: hasRange ? "Other loads over 1500 W at 25% (range present)" : "Other loads over 1500 W (first 6000 W at 100%, rest at 25%)", w: otherDemand, rule: "8-200(1)(a)(vii)" });

    const calcW = steps.reduce((s, x) => s + x.w, 0);
    // (b) minimum: 100 A (24 000 W) if 80 m² or more not counting the basement, else 60 A (14 400 W)
    const minW = main >= 80 ? 24000 : 14400;
    const demandW = Math.max(calcW, minW);
    const amps = demandW / 240;
    const service = SERVICE_SIZES.find((s) => s >= amps - 1e-9) || null;
    return {
      livingM2: round(living, 1),
      steps,
      calculatedW: round(calcW),
      minimumW: minW,
      minimumApplies: minW > calcW,
      demandW: round(demandW),
      amps: round(amps, 1),
      service,
      conductors75: service ? { cu: minConductor("cu", service), al: minConductor("al", service) } : { cu: "Over 400 A", al: "Over 400 A" },
      ontarioTable39: service && service >= 100 ? table39(service, calcW / 240) : { cu: null, al: null },
    };
  }

  /**
   * The whole house, built from a list of appliances, for the step-by-step form.
   * in: { areaUnit, mainArea, basementArea (counted with the house), interlocked, evems, suite (true = a basement unit), suiteArea,
   *       items: [{ kind: "ac"|"hp"|"bb"|"furnace"|"range"|"other"|"tankless"|"spa"|"ev", w, qty, unit: "house"|"suite" }] }
   * Single dwelling: Rule 8-200(1) on everything together.
   * House + basement unit: Rules 8-200(2) and 8-202(3): each unit without heat and cooling (EV stays in its unit); the heavier at 100% and the other at 65%;
   * then heating (62-118(3)), cooling at 100% (8-106(3) if interlocked) and EV at 100% added once. The larger answer is used.
   */
  function toSingleInput(base, items) {
    const sum = (k) => items.filter((i) => i.kind === k).reduce((t, i) => t + i.w * i.qty, 0);
    const ranges = [];
    const otherLoads = [];
    for (const i of items) {
      for (let n = 0; n < i.qty; n++) {
        if (i.kind === "range") ranges.push(i.w);
        if (i.kind === "other") otherLoads.push({ w: i.w });
      }
    }
    return Object.assign({}, base, {
      baseboardKw: sum("bb") / 1000, furnaceKw: sum("furnace") / 1000, heatPumpW: sum("hp"), acW: sum("ac"),
      ranges, tanklessW: sum("tankless"), spaW: sum("spa"), evW: sum("ev"), otherLoads,
    });
  }
  function homeLoad(inp) {
    const items = (inp.items || []).map((i) => ({ kind: i.kind, w: Math.max(0, +i.w || 0), qty: Math.max(0, Math.floor(+i.qty || 0)), unit: i.unit || "house", name: i.name || "" })).filter((i) => i.w > 0 && i.qty > 0);
    const base = { areaUnit: inp.areaUnit, interlocked: !!inp.interlocked, evems: !!inp.evems };
    const toM2 = (v) => (inp.areaUnit === "ft2" ? (+v || 0) / FT2_PER_M2 : +v || 0);
    // Single dwelling (everything as one unit)
    const single = dwellingLoad(toSingleInput(Object.assign({}, base, { mainArea: inp.mainArea, basementArea: (+inp.basementArea || 0) + (inp.suite ? +inp.suiteArea || 0 : 0) }), items));
    if (!inp.suite) return Object.assign({ method: "single" }, single);

    // Two dwelling units: the house and the basement unit
    const unitOnly = (unit, mainArea, basementArea) => {
      const its = items.filter((i) => i.unit === unit && !["bb", "furnace", "hp", "ac"].includes(i.kind));
      const r = dwellingLoad(toSingleInput(Object.assign({}, base, { mainArea, basementArea }), its));
      return r.calculatedW;
    };
    const houseW = unitOnly("house", inp.mainArea, inp.basementArea || 0);
    const suiteW = unitOnly("suite", 0, inp.suiteArea || 0);
    const big = Math.max(houseW, suiteW), small = Math.min(houseW, suiteW);
    const units = big + 0.65 * small;
    const sum = (k) => items.filter((i) => i.kind === k).reduce((t, i) => t + i.w * i.qty, 0);
    const bb = sum("bb");
    const heat = Math.min(bb, 10000) + 0.75 * Math.max(0, bb - 10000) + sum("furnace") + sum("hp");
    const cool = sum("ac") + sum("hp");
    const heatCool = inp.interlocked ? Math.max(heat, cool) : heat + sum("ac");
    const twoUnitW = units + heatCool;
    const steps = [
      { key: "u1", label: "House unit: " + areaText({ areaUnit: inp.areaUnit, mainArea: inp.mainArea, basementArea: inp.basementArea || 0 }) + ", with its own appliances", w: round(houseW), rule: "8-200(1)(a)" },
      { key: "u2", label: "Basement unit: " + areaText({ areaUnit: inp.areaUnit, mainArea: 0, basementArea: inp.suiteArea || 0 }) + ", with its own appliances", w: round(suiteW), rule: "8-200(1)(a)" },
      { key: "units", label: "Units together, without heating and cooling: larger at 100%, other at 65%", w: round(units), rule: "8-200(2), 8-202(3)(a)" },
    ];
    if (heatCool) steps.push({ key: "heat", label: inp.interlocked ? "Heating or cooling, whichever is larger" : "Heating plus cooling", w: round(heatCool), rule: "8-202(3)(b)-(c), 62-118(3), 8-106(3)" });
    const mainM2 = toM2(inp.mainArea);
    const minW = mainM2 >= 80 ? 24000 : 14400;
    const useTwo = twoUnitW >= single.calculatedW;
    const calcW = Math.max(twoUnitW, single.calculatedW);
    const demandW = Math.max(calcW, minW);
    const amps = demandW / 240;
    const service = SERVICE_SIZES.find((x) => x >= amps - 1e-9) || null;
    return {
      method: "two-units", livingM2: single.livingM2, steps: useTwo ? steps : single.steps, twoUnitW: round(twoUnitW), singleW: single.calculatedW, usedTwo: useTwo,
      calculatedW: round(calcW), minimumW: minW, minimumApplies: minW > calcW, demandW: round(demandW), amps: round(amps, 1), service,
      conductors75: service ? { cu: minConductor("cu", service), al: minConductor("al", service) } : { cu: "Over 400 A", al: "Over 400 A" },
      ontarioTable39: service && service >= 100 ? table39(service, calcW / 240) : { cu: null, al: null },
    };
  }

  /* ---------------- Electrical: voltage drop ---------------- */
  // DC resistance at 75 °C in ohms per 1000 ft (uncoated copper, aluminum) – published conductor data
  const R75 = {
    cu: { "14": 3.07, "12": 1.93, "10": 1.21, "8": 0.764, "6": 0.491, "4": 0.308, "3": 0.245, "2": 0.194, "1": 0.154, "1/0": 0.122, "2/0": 0.0967, "3/0": 0.0766, "4/0": 0.0608, "250": 0.0515, "300": 0.0429, "350": 0.0367, "400": 0.0321, "500": 0.0258 },
    al: { "12": 3.18, "10": 2.0, "8": 1.26, "6": 0.808, "4": 0.508, "3": 0.403, "2": 0.319, "1": 0.253, "1/0": 0.201, "2/0": 0.159, "3/0": 0.126, "4/0": 0.1, "250": 0.0847, "300": 0.0707, "350": 0.0605, "400": 0.0529, "500": 0.0424 },
  };
  const WIRE_ORDER = ["14", "12", "10", "8", "6", "4", "3", "2", "1", "1/0", "2/0", "3/0", "4/0", "250", "300", "350", "400", "500"];
  const wireLabel = (s) => (+s >= 250 ? s + " kcmil" : s + " AWG");

  /** in: { metal: "cu"|"al", size, phase: 1|3, volts, amps, length, lengthUnit: "m"|"ft", limitPct } */
  function voltageDrop(inp) {
    const r = R75[inp.metal] && R75[inp.metal][inp.size];
    if (!r) return { error: "Pick a wire size." };
    const ft = inp.lengthUnit === "m" ? (+inp.length || 0) * FT_PER_M : +inp.length || 0;
    const I = +inp.amps || 0;
    const V = +inp.volts || 0;
    if (ft <= 0 || I <= 0 || V <= 0) return { error: "Enter the voltage, load in amps and one-way length." };
    const k = +inp.phase === 3 ? Math.sqrt(3) : 2;
    const vd = (k * I * r * ft) / 1000;
    const pct = (vd / V) * 100;
    const limit = +inp.limitPct || 3;
    // smallest wire of the same metal that stays within the limit
    let suggest = null;
    for (const s of WIRE_ORDER) {
      const rr = R75[inp.metal][s];
      if (!rr) continue;
      if (((k * I * rr * ft) / 1000 / V) * 100 <= limit) { suggest = s; break; }
    }
    return { vd: round(vd, 2), pct: round(pct, 2), endVolts: round(V - vd, 1), ok: pct <= limit, limit, suggest: suggest ? wireLabel(suggest) : null, wire: wireLabel(inp.size) };
  }

  /* ---------------- Electrical: box fill (CEC Rule 12-3034, Tables 22 and 23) ---------------- */
  const BOX_ML_PER_CONDUCTOR = { "14": 24.6, "12": 28.7, "10": 36.9, "8": 45.1, "6": 73.7 }; // Table 22 (shown to people)
  // The same Table 22 values in cubic inches. The maths uses these so the answer matches the conductor counts in Table 23 exactly.
  const ML_PER_IN3 = 16.387064;
  const BOX_IN3_PER_CONDUCTOR = { "14": 1.5, "12": 1.75, "10": 2.25, "8": 2.75, "6": 4.5 };
  // Metal boxes: CEC Table 23 sizes. Plastic boxes: common sizes; the volume stamped inside the box is what counts.
  const BOXES = [
    { id: "dev-15", group: "metal", name: "Metal device box", size: "3 × 2 × 1-1/2 in.", ml: 131, in3: 8, shape: "device" },
    { id: "dev-2", group: "metal", name: "Metal device box", size: "3 × 2 × 2 in.", ml: 163, in3: 10, shape: "device" },
    { id: "dev-25", group: "metal", name: "Metal device box", size: "3 × 2 × 2-1/2 in.", ml: 204, in3: 12.5, shape: "device" },
    { id: "dev-3", group: "metal", name: "Metal device box", size: "3 × 2 × 3 in.", ml: 245, in3: 15, shape: "device" },
    { id: "oct-15", group: "metal", name: "Metal octagon box", size: "4 × 1-1/2 in.", ml: 245, in3: 15, shape: "octagon" },
    { id: "oct-21", group: "metal", name: "Metal octagon box", size: "4 × 2-1/8 in.", ml: 344, in3: 21, shape: "octagon" },
    { id: "sq-15", group: "metal", name: "Metal 4 in. square box", size: "1-1/2 in. deep", ml: 344, in3: 21, shape: "square" },
    { id: "sq-21", group: "metal", name: "Metal 4 in. square box", size: "2-1/8 in. deep", ml: 491, in3: 30, shape: "square" },
    { id: "sq11-15", group: "metal", name: "Metal 4-11/16 in. square box", size: "1-1/2 in. deep", ml: 491, in3: 30, shape: "square-large" },
    { id: "sq11-21", group: "metal", name: "Metal 4-11/16 in. square box", size: "2-1/8 in. deep", ml: 688, in3: 42, shape: "square-large" },
    { id: "round-05", group: "metal", name: "Metal pancake box", size: "4 × 1/2 in.", ml: 81, in3: 5, shape: "round" },
    { id: "pl-1g18", group: "plastic", name: "Plastic 1-gang box", size: "18 cu in", ml: 295, in3: 18, shape: "p1" },
    { id: "pl-1g22", group: "plastic", name: "Plastic 1-gang box, deep", size: "22.5 cu in", ml: 369, in3: 22.5, shape: "p1" },
    { id: "pl-2g", group: "plastic", name: "Plastic 2-gang box", size: "32 cu in", ml: 524, in3: 32, shape: "p2" },
    { id: "pl-3g", group: "plastic", name: "Plastic 3-gang box", size: "53 cu in", ml: 869, in3: 53, shape: "p3" },
    { id: "pl-round", group: "plastic", name: "Plastic round ceiling box", size: "20 cu in", ml: 328, in3: 20, shape: "pround" },
  ];

  /**
   * in: { boxId | customMl, extraMl (ring / extension), conductors: {"14": n, "12": n, ...} (insulated conductors that enter
   *       the box and are connected or pass through), devices, studs, connectors (number of wire connectors / marrettes),
   *       deepDeviceCm (total extra depth of devices deeper than 2.54 cm, in cm) }
   */
  function boxFill(inp) {
    const box = BOXES.find((b) => b.id === inp.boxId);
    const custom = inp.boxId === "custom";
    const boxMl = custom ? Math.max(0, +inp.customMl || 0) : box ? box.ml : 0;
    const boxExactMl = custom ? boxMl : box ? box.in3 * ML_PER_IN3 : 0;
    const extra = Math.max(0, +inp.extraMl || 0);
    if (!boxMl) return { error: "Pick a box or type the volume marked on it." };
    const vol = (s) => BOX_IN3_PER_CONDUCTOR[s] * ML_PER_IN3;
    let wireMl = 0, count = 0, largest = null;
    for (const s of Object.keys(BOX_IN3_PER_CONDUCTOR)) {
      const n = Math.max(0, Math.floor(+((inp.conductors || {})[s]) || 0));
      if (n) { wireMl += n * vol(s); count += n; if (largest === null || vol(s) > vol(largest)) largest = s; }
    }
    if (!count) return { error: "Enter how many wires come into the box." };
    const big = vol(largest);
    const devices = Math.max(0, Math.floor(+inp.devices || 0));
    const studs = Math.max(0, Math.floor(+inp.studs || 0));
    const connectors = Math.max(0, Math.floor(+inp.connectors || 0));
    const connectorPairs = Math.floor(connectors / 2);
    const equivalent = 2 * devices + studs + connectorPairs;
    const deductMl = big * equivalent;
    const deepMl = 32 * Math.max(0, +inp.deepDeviceCm || 0);
    const usable = boxExactMl + extra - deepMl;
    const needed = wireMl + deductMl;
    const ok = usable > 0 && needed <= usable + 0.01;
    // Biggest number of conductors of the largest size that would fit (same as Table 23 when every wire is one size)
    const maxOfLargest = usable > 0 ? Math.floor((usable + 0.01) / big) : 0;
    const shown = (v) => round(v, 1);
    return {
      boxMl, extraMl: extra, usableMl: shown(usable), neededMl: shown(needed), wireMl: shown(wireMl), deductMl: shown(deductMl), deepMl: shown(deepMl),
      conductorCount: count, largest: largest + " AWG", largestMl: BOX_ML_PER_CONDUCTOR[largest], equivalent, connectorPairs, devices, studs,
      totalEquivalent: count + equivalent, maxOfLargest,
      pct: usable > 0 ? round((needed / usable) * 100, 1) : null, ok, spareMl: shown(usable - needed),
      boxName: custom ? "Box marked " + boxMl + " mL" : box.name + " " + box.size,
    };
  }

  /* ---------------- Electrical: conduit fill (CEC Table 8 fill limits) ---------------- */
  // Conductor cross-section areas in mm² (published wire data). "t90" = T90 Nylon / TWN75 type (nylon jacket), "rw90" = RW90 XLPE (no jacket)
  const WIRE_AREA_MM2 = {
    t90: { "14": 6.258, "12": 8.581, "10": 13.61, "8": 23.61, "6": 32.71, "4": 53.16, "3": 62.77, "2": 74.71, "1": 100.8, "1/0": 119.7, "2/0": 143.4, "3/0": 172.8, "4/0": 208.8, "250": 256.1, "300": 297.3, "350": 338.2, "400": 378.3, "500": 456.3 },
    rw90: { "14": 8.968, "12": 11.68, "10": 15.68, "8": 28.19, "6": 38.06, "4": 52.52, "3": 62.06, "2": 73.94, "1": 98.97, "1/0": 117.7, "2/0": 141.3, "3/0": 170.5, "4/0": 206.3, "250": 251.9, "300": 292.6, "350": 333.3, "400": 373.0, "500": 450.6 },
  };
  // Inside area (100%) in mm² by metric trade size, from the CEC Table 9 values for EMT and rigid PVC (40% column × 2.5)
  const CEC40 = {
    emt: { "16": 74.4, "21": 132.03, "27": 215.65, "35": 376, "41": 515.2, "53": 852.8, "63": 1513.2, "78": 2280.4, "91": 2980.4, "103": 3801.2 },
    pvc: { "16": 66.8, "21": 122.8, "27": 202.8, "35": 316.8, "41": 456, "53": 810.8, "63": 1180.4, "78": 1824, "91": 2455.2, "103": 3148 },
  };
  const CONDUIT_AREA_MM2 = {};
  for (const t of Object.keys(CEC40)) { CONDUIT_AREA_MM2[t] = {}; for (const k of Object.keys(CEC40[t])) CONDUIT_AREA_MM2[t][k] = CEC40[t][k] * 2.5; }
  const TRADE_SIZES = [["16", "1/2 in. (16)"], ["21", "3/4 in. (21)"], ["27", "1 in. (27)"], ["35", "1-1/4 in. (35)"], ["41", "1-1/2 in. (41)"], ["53", "2 in. (53)"], ["63", "2-1/2 in. (63)"], ["78", "3 in. (78)"], ["91", "3-1/2 in. (91)"], ["103", "4 in. (103)"]];
  const fillLimit = (n) => (n === 1 ? 53 : n === 2 ? 31 : 40);

  /** in: { conduit: "emt"|"pvc", tradeSize, wires: [{ type: "t90"|"rw90", size, qty }] } */
  function conduitFill(inp) {
    const areas = CONDUIT_AREA_MM2[inp.conduit];
    if (!areas) return { error: "Pick a conduit type." };
    let wireArea = 0, n = 0;
    for (const w of inp.wires || []) {
      const a = WIRE_AREA_MM2[w.type] && WIRE_AREA_MM2[w.type][w.size];
      const q = Math.max(0, Math.floor(+w.qty || 0));
      if (a && q) { wireArea += a * q; n += q; }
    }
    if (!n) return { error: "Add at least one wire." };
    const limit = fillLimit(n);
    const pctOf = (size) => (wireArea / areas[size]) * 100;
    const smallest = TRADE_SIZES.find(([s]) => pctOf(s) <= limit);
    const res = { wireArea: round(wireArea, 1), count: n, limit, smallest: smallest ? smallest[1] : null };
    if (inp.tradeSize && areas[inp.tradeSize]) {
      const pct = pctOf(inp.tradeSize);
      res.tradeSize = TRADE_SIZES.find(([s]) => s === inp.tradeSize)[1];
      res.conduitArea = areas[inp.tradeSize];
      res.pct = round(pct, 1);
      res.ok = pct <= limit;
    }
    return res;
  }

  /* ---------------- Plumbing: drainage fixture units (Ontario Building Code Table 7.4.9.3) ---------------- */
  const FIXTURES = [
    { id: "bathgroup", name: "Bathroom group (toilet with tank, sink and tub or shower in one room)", fu: 6, pipe: "3 in. (toilet)" },
    { id: "wc", name: "Toilet (with tank)", fu: 4, pipe: "3 in." },
    { id: "wcfv", name: "Toilet (flush valve, commercial)", fu: 6, pipe: "3 in." },
    { id: "lav", name: "Bathroom sink (lavatory)", fu: 1, pipe: "1-1/4 in." },
    { id: "tub", name: "Bathtub (with or without shower)", fu: 1.5, pipe: "1-1/2 in." },
    { id: "shower", name: "Shower (one head)", fu: 1.5, pipe: "1-1/2 in." },
    { id: "bidet", name: "Bidet", fu: 1, pipe: "1-1/4 in." },
    { id: "kitchen", name: "Kitchen sink (single or double)", fu: 1.5, pipe: "1-1/2 in." },
    { id: "dw", name: "Dishwasher (own drain, not through the sink)", fu: 1, pipe: "1-1/2 in." },
    { id: "washer", name: "Clothes washer (home)", fu: 1.5, pipe: "2 in. trap" },
    { id: "laundry", name: "Laundry tub (1 or 2 compartments)", fu: 1.5, pipe: "1-1/2 in." },
    { id: "fd2", name: "Floor drain (2 in. trap)", fu: 2, pipe: "2 in." },
    { id: "fd3", name: "Floor drain (3 in. trap)", fu: 3, pipe: "3 in." },
    { id: "urinal", name: "Urinal (wall, washout)", fu: 1.5, pipe: "1-1/2 in." },
    { id: "macerator", name: "Macerating toilet system (up-flush)", fu: 4, pipe: "3/4 in. discharge" },
  ];

  // Horizontal drain size limits: Table 7.4.10.7 (under 3 in.) and Table 7.4.10.8 (by slope)
  const SMALL_HORIZONTAL = [["1-1/4 in.", 2], ["1-1/2 in.", 4], ["2 in.", 6]];
  const HORIZONTAL = {
    // size: { slope: max fixture units }
    "3 in.": { "1/50": 27, "1/25": 36 },
    "4 in.": { "1/100": 180, "1/50": 240, "1/25": 300 },
    "5 in.": { "1/133": 380, "1/100": 390, "1/50": 480, "1/25": 670 },
    "6 in.": { "1/133": 600, "1/100": 700, "1/50": 840, "1/25": 1300 },
    "8 in.": { "1/200": 1400, "1/133": 1500, "1/100": 1600, "1/50": 2250, "1/25": 3370 },
  };
  // Stack size limits: Table 7.4.10.6 [total, from any one storey]
  const STACK = [["1-1/4 in.", 2, 2], ["1-1/2 in.", 8, 5], ["2 in.", 24, 10], ["3 in.", 102, 18], ["4 in.", 540, 100], ["5 in.", 1400, 250], ["6 in.", 2900, 500]];

  /** in: { counts: { fixtureId: qty } } */
  function fixtureUnits(inp) {
    const rows = [];
    let total = 0, toilets = 0;
    for (const f of FIXTURES) {
      const q = Math.max(0, Math.floor(+((inp.counts || {})[f.id]) || 0));
      if (!q) continue;
      rows.push({ name: f.name, qty: q, fu: f.fu, subtotal: round(q * f.fu, 1), pipe: f.pipe });
      total += q * f.fu;
      if (["bathgroup", "wc", "wcfv", "macerator"].includes(f.id)) toilets += q;
    }
    total = round(total, 1);
    return { rows, total, toilets, drain: drainSize({ fu: total, slope: "1/50", toilets }) };
  }

  /** in: { fu, slope: "1/100"|"1/50"|"1/25", toilets } */
  function drainSize(inp) {
    const fu = Math.max(0, +inp.fu || 0);
    const slope = inp.slope || "1/50";
    const toilets = Math.max(0, +inp.toilets || 0);
    let horizontal = null;
    if (!toilets) { const s = SMALL_HORIZONTAL.find(([, max]) => fu <= max); if (s) horizontal = { size: s[0], max: s[1], table: "7.4.10.7" }; }
    if (!horizontal) {
      for (const size of Object.keys(HORIZONTAL)) {
        const max = HORIZONTAL[size][slope];
        if (max !== undefined && fu <= max) { horizontal = { size, max, table: "7.4.10.8" }; break; }
      }
    }
    let stack = null;
    for (const [size, max, storey] of STACK) {
      if (toilets && (size === "1-1/4 in." || size === "1-1/2 in." || size === "2 in.")) continue;
      if (fu <= max) { stack = { size, max, storey }; break; }
    }
    return { fu, slope, toilets, horizontal, stack };
  }

  /* ---------------- Plumbing: water heater size ---------------- */
  // Hot water per use in US gallons (energy.gov peak hour demand method)
  const HOT_WATER_USE = { shower: 20, shave: 2, sink: 3, dishwasher: 7, washerTop: 25, washerFront: 15 };
  const L_PER_USGAL = 3.78541;
  // Typical fixture flow rates (US gpm) for tankless sizing
  const FLOW_GPM = { shower: 2.0, bathSink: 0.5, kitchenSink: 1.5, tub: 4.0, dishwasher: 1.0, washer: 2.0 };

  /** in: { showers, shaves, sinks, dishwasher, washerTop, washerFront, simul: { shower, bathSink, kitchenSink, tub, dishwasher, washer }, inletC, outletC } */
  function waterHeater(inp) {
    const n = (k) => Math.max(0, +inp[k] || 0);
    const peak = n("showers") * HOT_WATER_USE.shower + n("shaves") * HOT_WATER_USE.shave + n("sinks") * HOT_WATER_USE.sink + n("dishwasher") * HOT_WATER_USE.dishwasher + n("washerTop") * HOT_WATER_USE.washerTop + n("washerFront") * HOT_WATER_USE.washerFront;
    const simul = inp.simul || {};
    let gpm = 0;
    for (const k of Object.keys(FLOW_GPM)) gpm += Math.max(0, +simul[k] || 0) * FLOW_GPM[k];
    const inletC = inp.inletC === "" || inp.inletC === undefined ? 5 : +inp.inletC;
    const outletC = inp.outletC === "" || inp.outletC === undefined ? 49 : +inp.outletC;
    const riseC = Math.max(0, outletC - inletC);
    const riseF = riseC * 1.8;
    const btuOut = 500 * gpm * riseF; // 8.33 lb/gal × 60 min × 1 BTU/lb°F
    // Typical tank sizes (US gal) whose usual first-hour rating covers the peak hour. Always check the label.
    const pickTank = (list) => { if (peak <= 0) return null; const r = list.find(([max]) => peak <= max); return r ? r[1] : null; };
    const gasTank = pickTank([[65, 40], [80, 50], [95, 60], [125, 75]]);
    const elecTank = pickTank([[50, 40], [60, 50], [75, 60], [90, 80]]);
    return {
      peakGal: round(peak, 1), peakL: round(peak * L_PER_USGAL), minFhrGal: round(peak), gasTank, elecTank,
      gpm: round(gpm, 2), lpm: round(gpm * L_PER_USGAL, 1), riseC: round(riseC, 1), riseF: round(riseF),
      btuOut: round(btuOut, -2), btuIn95: round(btuOut / 0.95, -2), kwElectric: round(btuOut / 3412.14, 1),
    };
  }

  return {
    dwellingLoad, homeLoad, voltageDrop, boxFill, conduitFill, fixtureUnits, drainSize, waterHeater,
    data: { BOX_IN3_PER_CONDUCTOR, SERVICE_SIZES, AMPACITY_75, OESC_TABLE_39, R75, WIRE_ORDER, BOX_ML_PER_CONDUCTOR, BOXES, WIRE_AREA_MM2, CONDUIT_AREA_MM2, TRADE_SIZES, FIXTURES, HORIZONTAL, STACK, HOT_WATER_USE, FLOW_GPM },
    util: { round, wireLabel, FT2_PER_M2, FT_PER_M },
  };
});
