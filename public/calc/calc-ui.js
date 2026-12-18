/* Fateh calculators – page code. Reads the form, shows the result live, and sends the "Email me this result" request. */
(function () {
  "use strict";
  const C = window.FatehCalc;
  const form = document.querySelector("form[data-calc]");
  if (!C || !form) return;
  const kind = form.getAttribute("data-calc");
  const out = document.getElementById("calc-result");
  const emailBtn = document.getElementById("calc-email-open");
  const esc = (s) => String(s).replace(/[&<>"']/g, (c) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c]));
  const num = (name) => { const el = form.elements[name]; if (!el) return 0; const v = parseFloat(String(el.value).replace(/,/g, "")); return isFinite(v) ? v : 0; };
  const val = (name) => { const el = form.elements[name]; return el ? String(el.value) : ""; };
  const checked = (name) => { const el = form.elements[name]; return !!(el && el.checked); };
  const fmt = (n, d = 0) => Number(n).toLocaleString("en-CA", { minimumFractionDigits: d, maximumFractionDigits: d });
  const selText = (name) => { const el = form.elements[name]; return el && el.options ? el.options[el.selectedIndex].text : val(name); };
  let report = null;

  // A result card: big answer, then rows, then notes
  function card(o) {
    const tone = o.tone || "ok";
    let h = '<div class="calc-answer calc-' + tone + '"><span class="calc-answer-label">' + esc(o.label) + '</span><strong>' + esc(o.big) + "</strong>";
    if (o.sub) h += "<span>" + esc(o.sub) + "</span>";
    h += "</div>";
    if (o.rows && o.rows.length) h += '<dl class="calc-rows">' + o.rows.map(([k, v]) => "<div><dt>" + esc(k) + "</dt><dd>" + esc(v) + "</dd></div>").join("") + "</dl>";
    if (o.notes && o.notes.length) h += '<ul class="calc-notes">' + o.notes.map((n) => "<li>" + esc(n) + "</li>").join("") + "</ul>";
    return h;
  }
  function show(html, rep) {
    out.innerHTML = html;
    report = rep;
    if (emailBtn) emailBtn.hidden = !rep;
  }
  function empty(msg) { show('<p class="calc-empty">' + esc(msg) + "</p>", null); }

  /* ---------------- Load calculator ---------------- */
  function runLoad() {
    const unit = val("areaUnit") || "m2";
    const u = unit === "ft2" ? "ft²" : "m²";
    const others = [];
    const inputs = [];
    const waterType = val("waterHeater");
    if (waterType === "tank") others.push({ name: "Electric tank water heater", w: num("waterW") });
    if (checked("dryer")) others.push({ name: "Electric clothes dryer", w: num("dryerW") });
    form.querySelectorAll("[data-other-row]").forEach((row) => {
      const w = parseFloat(row.querySelector("[data-other-w]").value) || 0;
      const n = row.querySelector("[data-other-name]").value.trim() || "Other load";
      if (w > 0) others.push({ name: n, w });
    });
    const hasRange = val("cooking") === "electric";
    const evSel = val("ev");
    const evW = evSel === "custom" ? num("evCustomW") : +evSel || 0;
    const inp = {
      areaUnit: unit, mainArea: num("mainArea"), basementArea: num("basementArea"),
      baseboardKw: num("baseboardKw"), furnaceKw: num("furnaceKw"), heatPumpW: num("heatPumpW"), acW: num("acW"), interlocked: checked("interlocked"),
      rangeW: hasRange ? num("rangeKw") * 1000 : 0, tanklessW: waterType === "tankless" ? num("waterW") : 0,
      spaW: num("spaW") + num("poolW"), evW, evems: checked("evems"), otherLoads: others,
    };
    if (!inp.mainArea) return empty("Enter the floor area of the house to see the result.");
    const r = C.dwellingLoad(inp);
    inputs.push(["Main floors (ground and upper)", fmt(inp.mainArea) + " " + u]);
    if (inp.basementArea) inputs.push(["Basement (counted at 75%)", fmt(inp.basementArea) + " " + u]);
    if (inp.baseboardKw) inputs.push(["Electric heaters (baseboard, wall, floor)", fmt(inp.baseboardKw, 1) + " kW"]);
    if (inp.furnaceKw) inputs.push(["Electric furnace or duct heater", fmt(inp.furnaceKw, 1) + " kW"]);
    if (inp.heatPumpW) inputs.push(["Heat pump", fmt(inp.heatPumpW) + " W"]);
    if (inp.acW) inputs.push(["Air conditioner", fmt(inp.acW) + " W"]);
    if (inp.baseboardKw || inp.furnaceKw || inp.acW || inp.heatPumpW) inputs.push(["Heating and cooling run at the same time", inp.interlocked ? "No (interlocked)" : "Yes"]);
    inputs.push(["Cooking", hasRange ? "Electric range " + fmt(num("rangeKw"), 1) + " kW" : "Gas range or none"]);
    inputs.push(["Water heater", waterType === "tank" ? "Electric tank " + fmt(num("waterW")) + " W" : waterType === "tankless" ? "Electric tankless " + fmt(num("waterW")) + " W" : "Gas or none"]);
    if (checked("dryer")) inputs.push(["Clothes dryer", "Electric " + fmt(num("dryerW")) + " W"]);
    if (num("spaW")) inputs.push(["Hot tub or spa", fmt(num("spaW")) + " W"]);
    if (num("poolW")) inputs.push(["Pool heater (electric)", fmt(num("poolW")) + " W"]);
    if (evW) inputs.push(["EV charger", fmt(evW) + " W" + (inp.evems ? ", with energy management" : "")]);
    others.filter((o) => !/^Electric (tank water heater|clothes dryer)$/.test(o.name)).forEach((o) => inputs.push([o.name, fmt(o.w) + " W"]));

    const rows = r.steps.map((s) => [s.label + " (" + s.rule + ")", fmt(s.w) + " W"]);
    rows.push(["Calculated load", fmt(r.calculatedW) + " W"]);
    if (r.minimumApplies) rows.push(["Code minimum used instead (8-200(1)(b))", fmt(r.minimumW) + " W"]);
    rows.push(["Load in amps at 240 V", fmt(r.amps, 1) + " A"]);
    const t39 = r.ontarioTable39;
    if (t39 && (t39.cu || t39.al)) {
      if (t39.cu) rows.push(["Ontario Table 39 copper (90 °C insulation)", t39.cu.size + (t39.cu.ocp !== r.service ? " (" + t39.cu.ocp + " A row)" : "")]);
      if (t39.al) rows.push(["Ontario Table 39 aluminum (90 °C insulation)", t39.al.size + (t39.al.ocp !== r.service ? " (" + t39.al.ocp + " A row)" : "")]);
    }
    rows.push(["Copper for a " + (r.service || "") + " A service, CEC Table 2 at 75 °C", r.conductors75.cu]);
    rows.push(["Aluminum for a " + (r.service || "") + " A service, CEC Table 4 at 75 °C", r.conductors75.al]);
    const notes = [];
    const existing = +val("existing") || 0;
    let tone = "ok";
    if (existing) {
      if (existing >= r.amps) notes.push("Your existing " + existing + " A service can carry this load (" + fmt(r.amps, 1) + " A).");
      else { notes.push("Your existing " + existing + " A service is too small for this load. You need at least " + (r.service || "a larger") + " A."); tone = "warn"; }
    }
    if (r.minimumApplies) notes.push("The calculated load is under the code minimum, so the minimum of " + (r.minimumW === 24000 ? "100 A (houses 80 m² or more, not counting the basement)" : "60 A (houses under 80 m²)") + " is used.");
    if (inp.evems && evW) notes.push("The EV charger is not added because an energy management system keeps the total load within the service rating (Rule 8-106(11)).");
    notes.push("Ontario Table 39 sizes apply to single dwelling services with 90 °C insulated conductors. Otherwise use the Table 2 or Table 4 size.");
    const big = r.service ? r.service + " A service" : "Over 400 A";
    const label = "Minimum service size";
    show(card({ label, big, sub: fmt(r.demandW) + " W, or " + fmt(r.amps, 1) + " A at 240 V", rows, notes, tone }),
      { title: "Electrical load calculation (single dwelling)", inputs, results: [[label, big]].concat(rows), notes });
  }

  /* ---------------- Voltage drop ---------------- */
  function fillWireSizes() {
    const metal = val("metal") || "cu";
    const sel = form.elements.size;
    if (!sel) return;
    const keep = sel.value;
    sel.innerHTML = C.data.WIRE_ORDER.filter((s) => C.data.R75[metal][s]).map((s) => '<option value="' + s + '">' + C.util.wireLabel(s) + "</option>").join("");
    sel.value = C.data.R75[metal][keep] ? keep : metal === "cu" ? "12" : "6";
  }
  function runVd() {
    const phase = +val("phase") || 1;
    const inp = { metal: val("metal"), size: val("size"), phase, volts: num("volts"), amps: num("amps"), length: num("runLength"), lengthUnit: val("lengthUnit"), limitPct: num("limit") };
    const r = C.voltageDrop(inp);
    if (r.error) return empty(r.error);
    const unit = inp.lengthUnit === "m" ? "m" : "ft";
    const inputs = [["Wire", (inp.metal === "cu" ? "Copper " : "Aluminum ") + r.wire], ["System", phase === 3 ? "Three phase" : "Single phase"], ["Voltage", fmt(inp.volts) + " V"], ["Load", fmt(inp.amps, 1) + " A"], ["One-way length", fmt(inp.length, 1) + " " + unit], ["Allowed drop", r.limit + "%"]];
    const rows = [["Voltage drop", fmt(r.vd, 2) + " V"], ["Voltage drop in percent", fmt(r.pct, 2) + "%"], ["Voltage at the load", fmt(r.endVolts, 1) + " V"]];
    const notes = [];
    if (r.ok) notes.push(r.wire + " stays within " + r.limit + "% for this run.");
    else notes.push("Too much drop. " + (r.suggest ? "Smallest " + (inp.metal === "cu" ? "copper" : "aluminum") + " wire that stays within " + r.limit + "%: " + r.suggest + "." : "Even 500 kcmil is not enough. Use parallel runs or a higher voltage."));
    if (r.suggest && r.ok && r.suggest !== r.wire) notes.push("Smallest wire that would pass for drop only: " + r.suggest + ". The wire must still carry the load (ampacity).");
    notes.push("CEC Rule 8-102: up to 3% on a feeder or branch circuit, and 5% total from the supply to the furthest point.");
    show(card({ label: "Voltage drop", big: fmt(r.pct, 2) + "%", sub: fmt(r.vd, 2) + " V lost, " + fmt(r.endVolts, 1) + " V at the load", rows, notes, tone: r.ok ? "ok" : "bad" }),
      { title: "Voltage drop calculation", inputs, results: rows.concat([["Within " + r.limit + "%", r.ok ? "Yes" : "No"]]), notes });
  }

  /* ---------------- Box fill ---------------- */
  function runBox() {
    const boxId = val("box");
    const conductors = {};
    ["14", "12", "10", "8", "6"].forEach((s) => (conductors[s] = num("w" + s)));
    const inp = { boxId, customMl: num("customMl"), extraMl: num("extraMl"), conductors, devices: num("devices"), studs: num("studs"), connectors: num("connectors"), deepDeviceCm: num("deepCm") };
    const custom = form.querySelector("[data-custom-box]");
    if (custom) custom.hidden = boxId !== "custom";
    if (!boxId) return empty("Pick a box to start.");
    const r = C.boxFill(inp);
    if (r.error) return empty(r.error);
    const inputs = [["Box", r.boxName + " (" + r.boxMl + " mL)"]];
    if (r.extraMl) inputs.push(["Extension ring or raised cover", fmt(r.extraMl) + " mL"]);
    ["14", "12", "10", "8", "6"].forEach((s) => { if (conductors[s]) inputs.push(["No. " + s + " AWG insulated wires", String(conductors[s])]); });
    if (inp.devices) inputs.push(["Switches or receptacles (devices)", String(inp.devices)]);
    if (inp.connectors) inputs.push(["Wire connectors (marrettes)", String(inp.connectors)]);
    if (inp.studs) inputs.push(["Fixture studs or hickeys", String(inp.studs)]);
    if (inp.deepDeviceCm) inputs.push(["Extra device depth past 2.54 cm", fmt(inp.deepDeviceCm, 1) + " cm"]);
    const rows = [["Box space you can use", fmt(r.usableMl, 1) + " mL"], ["Space the wires take", fmt(r.wireMl, 1) + " mL"], ["Space for devices, studs and connectors", fmt(r.deductMl, 1) + " mL (" + r.equivalent + " × " + r.largest + ")"], ["Total space needed", fmt(r.neededMl, 1) + " mL"], ["Largest wire in the box", r.largest + " (" + r.largestMl + " mL each)"]];
    if (r.deepMl) rows.splice(1, 0, ["Taken by deep devices", fmt(r.deepMl, 1) + " mL"]);
    const notes = [];
    if (r.ok) notes.push("This box has room. Spare space: " + fmt(r.spareMl, 1) + " mL.");
    else notes.push("This box is too full by " + fmt(-r.spareMl, 1) + " mL. Use a bigger box, add an extension ring, or take wires out.");
    notes.push("Counted as " + r.totalEquivalent + " conductors of " + r.largest + ". This box fits up to " + r.maxOfLargest + ".");
    notes.push("Bare bonding wires and wires that start and end inside the box are not counted. Clamps and connectors that hold the cable are not counted.");
    show(card({ label: "Box fill", big: r.ok ? "Fits" : "Too full", sub: fmt(r.neededMl, 1) + " mL needed of " + fmt(r.usableMl, 1) + " mL (" + fmt(r.pct, 0) + "%)", rows, notes, tone: r.ok ? "ok" : "bad" }),
      { title: "Box fill calculation", inputs, results: [["Result", r.ok ? "Fits" : "Too full"]].concat(rows), notes });
  }

  /* ---------------- Conduit fill ---------------- */
  function runConduit() {
    const wires = [];
    form.querySelectorAll("[data-wire-row]").forEach((row) => {
      wires.push({ type: row.querySelector("[data-wire-type]").value, size: row.querySelector("[data-wire-size]").value, qty: parseFloat(row.querySelector("[data-wire-qty]").value) || 0 });
    });
    const inp = { conduit: val("conduit"), tradeSize: val("tradeSize"), wires };
    const r = C.conduitFill(inp);
    if (r.error) return empty(r.error);
    const typeName = { t90: "T90 Nylon / TWN75", rw90: "RW90 XLPE" };
    const inputs = [["Conduit", selText("conduit") + (r.tradeSize ? ", " + r.tradeSize : "")]];
    wires.filter((w) => w.qty > 0).forEach((w) => inputs.push([typeName[w.type] + " " + C.util.wireLabel(w.size), "× " + w.qty]));
    const rows = [["Number of wires", String(r.count)], ["Wire area", fmt(r.wireArea, 1) + " mm²"], ["Fill allowed (CEC Table 8)", r.limit + "%"]];
    if (r.pct !== undefined) { rows.push(["Conduit inside area", fmt(r.conduitArea) + " mm²"]); rows.push(["Fill", fmt(r.pct, 1) + "%"]); }
    rows.push(["Smallest conduit that fits", r.smallest || "Over 4 in. (103)"]);
    const notes = [];
    if (r.pct !== undefined) notes.push(r.ok ? r.tradeSize + " fits these wires." : r.tradeSize + " is too small. Use " + (r.smallest || "more than one conduit") + ".");
    notes.push("Fill limits (CEC Table 8): 1 wire 53%, 2 wires 31%, 3 or more wires 40%. Conduit areas are from CEC Table 9. Wire areas are published sizes for T90 Nylon and RW90, so check your wire if it is another type.");
    const big = r.pct !== undefined ? fmt(r.pct, 1) + "% full" : r.smallest || "Too many wires";
    show(card({ label: r.pct !== undefined ? "Conduit fill" : "Smallest conduit", big, sub: r.pct !== undefined ? (r.ok ? "Within the " + r.limit + "% limit" : "Over the " + r.limit + "% limit") : "Fill limit " + r.limit + "%", rows, notes, tone: r.pct === undefined || r.ok ? "ok" : "bad" }),
      { title: "Conduit fill calculation", inputs, results: [["Result", big]].concat(rows), notes });
  }

  /* ---------------- Fixture units ---------------- */
  function runFixtures() {
    const counts = {};
    C.data.FIXTURES.forEach((f) => (counts[f.id] = num("f_" + f.id)));
    const r = C.fixtureUnits({ counts });
    if (!r.rows.length) return empty("Add the fixtures to see the total fixture units.");
    const slope = val("slope") || "1/50";
    const d = C.drainSize({ fu: r.total, slope, toilets: r.toilets });
    const inputs = r.rows.map((x) => [x.name, "× " + x.qty]);
    inputs.push(["Drain slope", selText("slope")]);
    const rows = r.rows.map((x) => [x.name + " (" + x.qty + " × " + x.fu + ")", fmt(x.subtotal, 1) + " FU"]);
    rows.push(["Total fixture units", fmt(r.total, 1) + " FU"]);
    rows.push(["Horizontal drain at this slope", d.horizontal ? d.horizontal.size + " (up to " + d.horizontal.max + " FU)" : "Larger than 8 in."]);
    rows.push(["Stack (vertical)", d.stack ? d.stack.size + " (up to " + d.stack.max + " FU, " + d.stack.storey + " FU from one floor)" : "Larger than 6 in."]);
    const notes = [];
    if (r.toilets) notes.push("A toilet needs at least a 3 in. drain, so nothing smaller than 3 in. is shown.");
    notes.push("Horizontal drains are sized to run at no more than 65% full (OBC 7.4.10.8). Many cities also ask for a 4 in. building sewer. Check with your building department.");
    show(card({ label: "Total fixture units", big: fmt(r.total, 1) + " FU", sub: d.horizontal ? "Horizontal drain: " + d.horizontal.size + " at " + selText("slope") : "", rows, notes }),
      { title: "Plumbing fixture unit calculation", inputs, results: [["Total fixture units", fmt(r.total, 1) + " FU"]].concat(rows.slice(r.rows.length + 1)), notes });
  }

  /* ---------------- Drain size ---------------- */
  function runDrain() {
    const fu = num("fu");
    if (!fu) return empty("Enter the total fixture units.");
    const toilets = val("toilet") === "yes" ? 1 : 0;
    const d = C.drainSize({ fu, slope: val("slope"), toilets });
    const inputs = [["Total fixture units", fmt(fu, 1) + " FU"], ["Slope", selText("slope")], ["Toilet on this drain", toilets ? "Yes" : "No"]];
    const rows = [["Horizontal drain", d.horizontal ? d.horizontal.size + " (up to " + d.horizontal.max + " FU, OBC Table " + d.horizontal.table + ")" : "Larger than 8 in. at this slope"], ["Stack (vertical)", d.stack ? d.stack.size + " (up to " + d.stack.max + " FU)" : "Larger than 6 in."]];
    if (d.stack) rows.push(["Most fixture units from one floor into that stack", d.stack.storey + " FU"]);
    const notes = [];
    if (!d.horizontal && val("slope") !== "1/25") notes.push("Try a steeper slope or a bigger pipe.");
    if (toilets) notes.push("A drain that serves a toilet must be at least 3 in.");
    notes.push("Many cities also ask for a 4 in. building sewer. Check with your building department.");
    show(card({ label: "Minimum horizontal drain", big: d.horizontal ? d.horizontal.size : "Over 8 in.", sub: "At a slope of " + selText("slope"), rows, notes, tone: d.horizontal ? "ok" : "warn" }),
      { title: "Drain pipe size calculation", inputs, results: rows, notes });
  }

  /* ---------------- Water heater ---------------- */
  function runHeater() {
    const inp = { showers: num("showers"), shaves: num("shaves"), sinks: num("sinks"), dishwasher: num("dishwasher"), washerTop: num("washerTop"), washerFront: num("washerFront"),
      simul: { shower: num("sShower"), bathSink: num("sBathSink"), kitchenSink: num("sKitchen"), tub: num("sTub"), dishwasher: num("sDish"), washer: num("sWasher") },
      inletC: val("inletC"), outletC: val("outletC") };
    const r = C.waterHeater(inp);
    if (!r.peakGal && !r.gpm) return empty("Enter how much hot water your busiest hour uses.");
    const inputs = [];
    [["showers", "Showers in the busiest hour"], ["shaves", "Shaves"], ["sinks", "Hand dishwashing or food prep"], ["dishwasher", "Dishwasher loads"], ["washerTop", "Top-load washer loads (hot)"], ["washerFront", "Front-load washer loads (hot)"]].forEach(([k, l]) => { if (num(k)) inputs.push([l, String(num(k))]); });
    const rows = [];
    if (r.peakGal) {
      rows.push(["Peak hour hot water", fmt(r.peakGal) + " US gal (" + fmt(r.peakL) + " L)"]);
      rows.push(["First-hour rating to look for", "At least " + fmt(r.minFhrGal) + " US gal"]);
      rows.push(["Typical gas tank", r.gasTank ? r.gasTank + " US gal" : "Larger than 75 gal, or two heaters"]);
      rows.push(["Typical electric tank", r.elecTank ? r.elecTank + " US gal" : "Larger than 80 gal, or two heaters"]);
    }
    if (r.gpm) {
      inputs.push(["Fixtures running at the same time", fmt(r.gpm, 1) + " US gpm"], ["Cold water in / hot water out", (val("inletC") || 5) + " °C / " + (val("outletC") || 49) + " °C"]);
      rows.push(["Tankless flow needed", fmt(r.gpm, 1) + " US gpm (" + fmt(r.lpm, 1) + " L/min)"]);
      rows.push(["Temperature rise", fmt(r.riseC, 1) + " °C (" + fmt(r.riseF) + " °F)"]);
      rows.push(["Gas tankless output needed", fmt(r.btuOut) + " BTU/h (about " + fmt(r.btuIn95) + " BTU/h input at 95%)"]);
      rows.push(["Electric tankless needed", fmt(r.kwElectric, 1) + " kW"]);
    }
    const notes = ["Pick a heater whose first-hour rating (on the yellow EnerGuide or maker label) is at least your peak hour number.", "Ontario cold water can be 5 °C or colder in winter, so size a tankless heater for winter."];
    if (r.gpm && r.kwElectric > 36) notes.push("This flow needs more than most houses can supply for an electric tankless heater. Gas tankless or a tank is usually the better choice.");
    const big = r.peakGal ? (r.gasTank ? r.gasTank + " gal gas / " + (r.elecTank ? r.elecTank : "80+") + " gal electric" : "Over 75 gal") : fmt(r.gpm, 1) + " gpm tankless";
    show(card({ label: r.peakGal ? "Typical tank size" : "Tankless flow", big, sub: r.peakGal ? "First-hour rating of at least " + fmt(r.minFhrGal) + " US gal" : "", rows, notes }),
      { title: "Water heater size calculation", inputs, results: [["Result", big]].concat(rows), notes });
  }

  const runners = { load: runLoad, vd: runVd, box: runBox, conduit: runConduit, fixtures: runFixtures, drain: runDrain, heater: runHeater };
  const run = runners[kind];
  if (kind === "vd") { fillWireSizes(); form.elements.metal.addEventListener("change", fillWireSizes); }
  if (kind === "vd") {
    form.elements.phase.addEventListener("change", () => { form.elements.volts.value = val("phase") === "3" ? "208" : "120"; });
  }
  if (kind === "conduit") {
    const sizes = C.data.WIRE_ORDER.map((s) => '<option value="' + s + '">' + C.util.wireLabel(s) + "</option>").join("");
    form.querySelectorAll("[data-wire-size]").forEach((sel) => { const d = sel.getAttribute("data-default") || "12"; sel.innerHTML = sizes; sel.value = d; });
  }
  // Show the field that goes with a choice (for example the range rating only for an electric range)
  function toggles() {
    form.querySelectorAll("[data-show-when]").forEach((el) => {
      const [name, values] = el.getAttribute("data-show-when").split("=");
      const field = form.elements[name];
      const v = field && field.type === "checkbox" ? (field.checked ? "on" : "") : val(name);
      el.hidden = !values.split("|").includes(v);
    });
  }
  // Plus / minus buttons on number fields
  form.addEventListener("click", (e) => {
    const b = e.target.closest("[data-step]");
    if (!b) return;
    e.preventDefault();
    const input = b.parentElement.querySelector("input");
    const next = Math.max(0, (parseFloat(input.value) || 0) + (+b.getAttribute("data-step")));
    input.value = next;
    input.dispatchEvent(new Event("input", { bubbles: true }));
  });
  const update = () => { toggles(); try { run(); } catch (err) { empty("Please check the numbers you entered."); } };
  form.addEventListener("input", update);
  form.addEventListener("change", update);
  form.addEventListener("submit", (e) => { e.preventDefault(); update(); out.scrollIntoView({ behavior: "smooth", block: "nearest" }); });
  form.addEventListener("reset", () => setTimeout(update, 0));
  update();

  /* ---------------- Email me this result ---------------- */
  const dlg = document.getElementById("calc-email");
  if (!dlg || !emailBtn) return;
  const ef = dlg.querySelector("form");
  const msg = dlg.querySelector("[data-email-msg]");
  let openedAt = 0;
  emailBtn.addEventListener("click", () => {
    if (!report) return;
    msg.textContent = ""; msg.className = "calc-email-msg";
    ef.hidden = false;
    dlg.querySelector("[data-email-done]").hidden = true;
    openedAt = Date.now();
    if (dlg.showModal) dlg.showModal(); else dlg.setAttribute("open", "");
    setTimeout(() => ef.elements.name.focus(), 50);
  });
  dlg.querySelectorAll("[data-email-close]").forEach((b) => b.addEventListener("click", () => (dlg.close ? dlg.close() : dlg.removeAttribute("open"))));
  ef.addEventListener("submit", async (e) => {
    e.preventDefault();
    const name = ef.elements.name.value.trim();
    const email = ef.elements.email.value.trim();
    if (name.length < 2) { msg.textContent = "Please enter your name."; msg.className = "calc-email-msg bad"; return; }
    if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) { msg.textContent = "Please enter a valid email."; msg.className = "calc-email-msg bad"; return; }
    const btn = ef.querySelector("button[type=submit]");
    btn.disabled = true; msg.textContent = "Sending…"; msg.className = "calc-email-msg";
    try {
      const res = await fetch("/api/calc-email.php", {
        method: "POST", headers: { "Content-Type": "application/json" },
        body: JSON.stringify({ calc: kind, page: location.pathname, name, email, optin: ef.elements.optin.checked, website: ef.elements.website.value, elapsed: Math.round((Date.now() - openedAt) / 1000), report }),
      });
      const data = await res.json().catch(() => ({}));
      if (!res.ok || !data.ok) throw new Error(data.error || "Could not send right now.");
      ef.hidden = true;
      dlg.querySelector("[data-email-done]").hidden = false;
      dlg.querySelector("[data-email-to]").textContent = email;
    } catch (err) {
      msg.textContent = (err && err.message) || "Could not send right now. Please try again."; msg.className = "calc-email-msg bad";
    } finally { btn.disabled = false; }
  });
})();
