// Longer texts for single service pages, shown by ServiceGuide.astro.
const link = (href, text) => `<a href="${href}">${text}</a>`;

export const serviceGuides = {
  commercial: {
    eyebrow: "Commercial plumbing guide",
    title: "What to know about the plumbing in your building",
    intro: "Every kind of business has its own weak spot. Find yours, then call 647-980-9211 and tell us what you see.",
    blocks: [
      {
        title: "Restaurants, bakeries and takeout",
        paragraphs: [
          "Grease goes down the sink warm and turns solid a few metres further, where the pipe is cold. That is why the kitchen drain runs fine on Monday and stands still on Saturday night. A grease interceptor catches most of it, but only while there is room left inside. A common rule is to clean it when a quarter of it is full.",
          `The Region of Peel has a wastewater by-law for every business that drains into the sewer, and its inspectors do visit. We help with ${link("grease-trap-cleaning.html", "grease trap cleaning")}, ${link("grease-trap-installation.html", "a new grease trap")} and the ${link("restaurant-plumbing.html", "restaurant plumbing")} around it.`,
        ],
      },
      {
        title: "Shops and offices",
        paragraphs: [
          "Here it is usually the washroom. One toilet that runs all day can use more water than the rest of the unit together, and nobody reports it because everyone thinks somebody else did. Check the washrooms once a week, listen for running water, and look under the sink in the staff kitchen.",
          "Find out where the shut-off valve for your unit is before you need it. In a plaza it can be above the ceiling, in the back room, or in the unit next door.",
        ],
      },
      {
        title: "Condos and rental buildings",
        paragraphs: [
          "Water runs down. A stain in unit 304 can start in 504, and the person who has the leak often does not know it. We follow it from the wet spot up, and we need somebody who can open doors.",
          `If you look after several units, read our page on ${link("property-management-plumbing.html", "property management plumbing")}. For planned visits, there are ${link("maintenance-contracts.html", "maintenance contracts")}.`,
        ],
      },
      {
        title: "Backflow devices in Peel",
        paragraphs: [
          "A backflow preventer stops used or dirty water from being pulled back into the drinking water. The Region of Peel's by-law covers industrial, commercial and institutional buildings and apartment buildings, and the devices have to be tested every year.",
          `If you got a letter about it, do not leave it on the desk, because it has a deadline. Our ${link("backflow-prevention.html", "backflow prevention")} page is the place to start.`,
        ],
      },
      {
        title: "Before we shut the water off",
        points: [
          "Tell us your quiet hours. Early morning or after closing is often better than noon.",
          "Warn the neighbours if the valve serves more than your unit.",
          "Fill a few pails and a kettle, so that staff can wash their hands and make tea.",
          "Switch off dishwashers, ice machines and coffee machines that fill by themselves.",
          "Have someone there who can say yes to the quote.",
        ],
      },
      {
        title: "What to send us for a quote",
        points: [
          "The address, the unit number and where to park",
          "What the business does and when it is open",
          "Photos of the fixture, the pipe and the label on the equipment",
          "How long the problem has been there and what was tried already",
          "Rules from the landlord or the plaza, if there are any",
        ],
      },
    ],
  },

  commercialEmergency: {
    eyebrow: "Commercial emergency guide",
    title: "The first half hour in a shop, restaurant or office",
    intro: "Print this and put it beside the phone. The person who finds the water is rarely the one who knows the building.",
    blocks: [
      {
        title: "Water you can see",
        steps: [
          "Close the valve at the fixture. If that does not help, close the valve for your unit.",
          "If water comes from the ceiling, call the unit above or the property manager. Your own valve will not stop it.",
          "Keep customers and staff out of the wet area. Wet tile is how people get hurt.",
          "Stay away from water that touches cords, outlets or equipment that is plugged in.",
          "Lift boxes, paper and stock off the floor, then call 647-980-9211.",
        ],
      },
      {
        title: "Sewage or a floor drain that comes up",
        paragraphs: [
          "Stop every tap, toilet, dishwasher and washing machine in the unit. All of it runs into the same blocked pipe and comes up at the lowest drain, which is usually the kitchen floor or the staff washroom.",
          "A kitchen cannot prepare food with sewage on the floor. Close that area, keep food away from it and do not try to wash it down the same drain. When the line is clear, clean and disinfect before you open again. If you are not sure whether you may open, ask your public health inspector.",
        ],
      },
      {
        title: "No water, or no hot water",
        paragraphs: [
          "Ask next door first. If they are dry too, it is the building or the street, and your landlord or the Region of Peel has to deal with it. If it is only you, look for a valve that somebody closed during other work. It happens more than you would think.",
          "For a restaurant or a salon, no hot water can mean a closed day. Tell us that it is a business when you call, and read us the label on the water heater.",
        ],
      },
      {
        title: "Have this ready when you call",
        points: [
          "The street address, unit number and which door is open",
          "What is leaking or blocked, and since when",
          "Whether you could shut the water off",
          "Whether other units are affected",
          "The name and number of the landlord or property manager",
        ],
      },
      {
        title: "Stop it now, repair it properly after",
        paragraphs: [
          "Sometimes the right repair needs a part or a quiet hour. Then the first visit makes things safe: the broken branch is capped, the line is opened, or one washroom is taken out of use so that the others can stay open. We tell you what is temporary and what still has to be done, and plan the second visit around your opening hours.",
          "Take photos before anything is cleaned up and keep the broken part. Your insurance company and your landlord will both ask.",
        ],
      },
      {
        title: "Fewer of these calls next year",
        paragraphs: [
          `If the same drain has blocked twice, it will do it again. A ${link("sewer-camera-inspection.html", "camera inspection")} shows whether it is grease, a sagging pipe or something that fell in. For kitchens, regular ${link("grease-trap-cleaning.html", "grease trap cleaning")} prevents most of it, and with ${link("maintenance-contracts.html", "planned maintenance")} we look at the weak spots before they fail.`,
        ],
      },
    ],
  },

  maintenance: {
    eyebrow: "Plumbing maintenance guide",
    title: "What a planned plumbing visit looks at",
    intro: "A maintenance contract is simple. We come at an agreed time, look at the same list, fix what is small and tell you what is coming.",
    blocks: [
      {
        title: "On the list",
        points: [
          "Toilets: running, loose, or slow to fill",
          "Taps and sinks: drips, weak flow, wet cabinets",
          "Drains: speed, smell, and floor drains that have dried out",
          "Shut-off valves: do they still turn?",
          "Water heater: age, leaks, relief valve, noise",
          "Pipes you can see: rust, green spots, old repairs",
          "Sump pump and its float before the spring rain",
        ],
      },
      {
        title: "How often is enough?",
        paragraphs: [
          "It depends on what happens in the building. A busy kitchen needs somebody at the drains and the grease trap several times a year. An office with two washrooms may be fine with one good visit. For apartment buildings, spring and fall make sense: before the rain and before the frost.",
          "We suggest a rhythm after we have seen the place, not before. If a visit finds nothing twice in a row, we may tell you to space them out.",
        ],
      },
      {
        title: "Things that have a date",
        paragraphs: [
          `Some plumbing jobs are not a matter of taste. In Peel, backflow devices in commercial and apartment buildings must be tested every year. Grease interceptors have to be cleaned before they are full. We can plan both together with the other visits. More on that under ${link("backflow-prevention.html", "backflow prevention")} and ${link("grease-trap-cleaning.html", "grease trap cleaning")}.`,
        ],
      },
      {
        title: "What you know after each visit",
        paragraphs: [
          "You hear what we checked, what we repaired on the spot, and what should be done next. We sort it in three groups: now, this year, and keep an eye on it. That makes a budget much easier than a surprise in January.",
          "Bigger repairs are never done in passing. You get a quote first and you decide.",
        ],
      },
      {
        title: "What it does not replace",
        paragraphs: [
          `A pipe can still burst the day after we looked at it. For that there is the ${link("commercial-emergency.html", "commercial emergency")} line, day and night, at the same number. The difference is that we already know your building, where the valves are and who has the keys.`,
        ],
      },
      {
        title: "To get started",
        points: [
          "A list of the addresses and units",
          "The problems you had in the last two years",
          "Who may approve a repair, and up to which size",
          "Times when the water can be shut off",
          "The date of the last backflow test and grease trap cleaning, if they apply",
        ],
      },
    ],
  },

  propertyManagement: {
    eyebrow: "For property managers and landlords",
    title: "Plumbing calls when other people live there",
    intro: "The repair is often the easy part. Getting in, finding the source and telling everyone what happens next takes longer. This is how we do it.",
    blocks: [
      {
        title: "When a tenant calls",
        paragraphs: [
          "Ask three things before you call us: is water still running, can they close the valve behind the toilet or under the sink, and is it the only toilet or tap in the unit? With those answers we can tell you whether somebody has to go now or tomorrow is fine.",
          "Send us the tenant's number and we can agree on the time directly. You do not have to sit between two phones.",
        ],
      },
      {
        title: "Which unit does the leak come from?",
        paragraphs: [
          "Water runs along pipes and joists before it drops, so the wet ceiling is seldom right below the leak. We look at what is above, ask who used water and when, and test one fixture at a time. If it only leaks when somebody showers, it is the drain or the tile. If it never stops, it is a supply pipe.",
          `Hidden leaks are a job of their own. See ${link("leak-detection.html", "leak detection")}.`,
        ],
      },
      {
        title: "Your OK before the work",
        paragraphs: [
          "Tell us once how you want it: call for everything, or go ahead with small things and call for the rest. We stop when a job gets bigger than what you agreed to. The only exception is water that has to be shut off right away.",
          "After the visit you hear what was wrong, what was done and whether the tenant should change something, like wipes in the toilet or grease in the sink.",
        ],
      },
      {
        title: "Between two tenants",
        paragraphs: ["An empty unit is the best time for plumbing. Nobody is in the way and the water can stay off. Go through this before the new keys are handed over:"],
        points: [
          "Every shut-off valve turns and closes",
          "No drip under the sinks, no movement in the toilets",
          "Tub and shower drain at normal speed",
          "New caulking where water stands",
          "Hot water comes at a normal temperature",
          "The hoses of the washing machine are not cracked or bulging",
        ],
      },
      {
        title: "Same problem, third time",
        paragraphs: [
          `If units on one side of a building keep blocking, the problem is in the shared pipe and not in the kitchen of the person who complains. Clearing it again from the same sink only buys a few weeks. We suggest a ${link("sewer-camera-inspection.html", "camera inspection")} of the line, or a planned cleaning for the whole stack.`,
        ],
      },
      {
        title: "Plazas and mixed buildings",
        paragraphs: [
          "A nail salon, a dentist and a takeout next to each other use water in very different ways, but they share one drain. Keep a simple list of which unit has which valve, who may enter after hours, and when each backflow device was tested last.",
          `For regular visits across several addresses, look at our ${link("maintenance-contracts.html", "maintenance contracts")}.`,
        ],
      },
    ],
  },

  tankless: {
    eyebrow: "Tankless repair guide",
    title: "What your tankless water heater is trying to tell you",
    intro: "Most tankless problems show up in the same few ways. Some you can check yourself in two minutes.",
    blocks: [
      {
        title: "Check these first",
        steps: [
          "Read the code on the display and take a photo of it. The number means something different on every brand.",
          "Is the unit getting power? It needs electricity even if it burns gas. Check the plug and the breaker.",
          "Try another hot tap. If only one tap is cold, the problem is that tap and not the heater.",
          "Look at the vent outside. Snow, ice or a bird's nest can shut the unit down.",
          "Switch it off and on again once. If the same code comes back, leave it and call.",
        ],
        after: "If you smell gas, do none of this. Leave the house and call 911 or the gas company from outside.",
      },
      {
        title: "Hot, then cold, then hot",
        paragraphs: [
          "The unit only lights when enough water runs through it. A tap that is barely open, or a shower head full of scale, can fall below that point, and the burner goes out in the middle of your shower. Open the tap further and see whether it stays hot.",
          "A short cold splash when you reopen the tap is normal. It is water that was waiting in the pipe. If the temperature keeps jumping while the water runs, a sensor, the flow or scale is the likely reason, and that is worth a visit.",
        ],
      },
      {
        title: "Scale builds up inside",
        paragraphs: [
          "Brampton water is moderately hard. Inside a tankless heater it runs through a very narrow, very hot passage, and that is exactly where the minerals settle. The heater gets louder, the water gets less hot, and one day it shows an error.",
          `Flushing the unit takes the scale out again. How often depends on the water and on how much you use, so look in the manual for your model. If you have to do it all the time, a ${link("water-softener.html", "water softener")} may cost you less trouble.`,
        ],
      },
      {
        title: "Weaker in winter?",
        paragraphs: [
          "The water that comes into the house in January is far colder than in July. The heater has to work harder, so it can serve fewer taps at the same time. Two showers in August may be fine and one and a half in February is the limit. That is a matter of size, not a fault. If it was always too small, we tell you before you pay for a repair that cannot help.",
        ],
      },
      {
        title: "Repair it or replace it?",
        paragraphs: [
          "Sensors, igniters, fans and valves can usually be changed. A heat exchanger that leaks is another matter. On an old unit it often costs so much that a new one is the better choice. We ask for the model and the age first, because parts for some older units are hard to get.",
          "Check the warranty papers too. Many makers cover the heat exchanger much longer than the other parts, and some want to see that the unit was flushed.",
        ],
      },
      {
        title: "Is it yours, or rented?",
        paragraphs: [
          "Many water heaters in Ontario are rented. Look for a sticker on the unit or a line on your gas or utility bill. If it is a rental, call that company first, since repairs are normally part of what you pay every month.",
          `If you have a heater with a tank, the signs and the repairs are different. Those are on our ${link("water-heater-repair.html", "water heater repair")} page.`,
        ],
      },
    ],
  },

  panel: {
    eyebrow: "Panel installation guide",
    title: "Electrical panel installation: how the job really goes",
    intro: "You searched for a panel installation near you and want to know what happens in your house. Here it is, in the order it happens.",
    blocks: [
      {
        title: "Do you need a new panel at all?",
        paragraphs: [
          "Maybe not. If there is enough power but no free space for another breaker, a subpanel can do it. If one breaker keeps tripping, the fault is often on that circuit. A new panel makes sense when the service is too small for the house, when the panel is a fuse box, or when it is rusty, burnt or so old that breakers for it are hard to find.",
          `Try the ${link("electrical-load-calculator.html", "electrical load calculator")} with your own appliances. It gives you a first idea before we come.`,
        ],
      },
      {
        title: "60, 100 or 200 amps",
        paragraphs: [
          "A 60 amp service is from a time with one stove and no air conditioner. 100 amps still works for many townhouses and smaller homes. 200 amps is common for larger houses with electric cooking, air conditioning, a second kitchen or a car charger.",
          "The number is on the main breaker, the big one at the top or the side. Photograph it, together with the label inside the door, and send it with your question.",
        ],
      },
      {
        title: "Who does what",
        points: [
          "The work is reported to the Electrical Safety Authority (ESA). A licensed electrical contractor files it, and we arrange that with an ESA/ECRA licensed contractor.",
          "The power company, Alectra in Brampton, disconnects the house and connects it again after ESA has approved the work.",
          "We plan the panel, the circuits and the day with you.",
        ],
        after: "Because of the power company, the date has to be booked ahead. A larger service can take a few weeks to plan.",
      },
      {
        title: "The day itself",
        steps: [
          "The power goes off in the morning. Plan to be without it for most of the day.",
          "The old panel comes out and each cable is checked and marked.",
          "The new panel goes in, and the circuits are connected one by one.",
          "The work is inspected, and the power comes back.",
          "We test the circuits and label them, so that you know what is what.",
        ],
        after: "Charge your phones the night before, keep the fridge closed and tell anyone who works from home.",
      },
      {
        title: "Where a panel may go",
        paragraphs: [
          "Not everywhere. There has to be about a metre of free space in front of it, and it may not sit in a bathroom or a clothes closet. In many older Brampton basements somebody has built shelves or a cold room around it. If yours has to move, tell us early, because longer cables change the job.",
        ],
      },
      {
        title: "Do these at the same time",
        paragraphs: [
          `While the panel is open, a few extras are easy: ${link("surge-protection.html", "surge protection")} for the whole house, a circuit for a future ${link("ev-charger-installation.html", "EV charger")}, or one for the basement you want to finish. Later, each of them is a new visit.`,
          "If all you have is a warm or buzzing panel today, do not plan anything. Leave it closed and call 647-980-9211.",
        ],
      },
    ],
  },

  electricalRepair: {
    eyebrow: "Electrical repair guide",
    title: "Find your problem before you call",
    intro: "These are the usual electrical repairs in a house, what is behind them, and what you can safely check yourself.",
    blocks: [
      {
        title: "Dead outlet",
        paragraphs: [
          "Look for an outlet with test and reset buttons first. One of those can protect several others, also in another room. The bathroom outlet that died may be waiting for a reset in the garage or the basement. Press reset, then check the breakers.",
          "If that does not bring it back, a wire has often come loose behind the outlet, or behind the one before it. That is a small repair, but do not leave it, because a loose wire gets hot.",
        ],
      },
      {
        title: "Breaker that trips",
        paragraphs: [
          "Switch it fully off first and then on. A tripped breaker sits in the middle, and pushing it straight back does nothing. If it trips again, unplug everything on that circuit and try once more.",
          "Holds now? Then plug things in one at a time until you find the guilty one. Trips with nothing plugged in? Then it is the wiring or the breaker, and that is where your part ends and ours begins.",
        ],
      },
      {
        title: "Lights that flicker",
        paragraphs: [
          "One lamp: change the bulb, then suspect the switch or the socket. A whole room: probably a loose connection on that circuit. LED bulbs on an old dimmer also flicker, and there it is the dimmer that has to go.",
          "Lights in the whole house that get brighter and dimmer by themselves are serious. It can be a bad connection where the power enters. Switch off computers and televisions and call right away.",
        ],
      },
      {
        title: "Half the house is dark",
        paragraphs: [
          "Your home gets its power on two lines. If one of them fails, about half of the outlets stop, and the stove or dryer may run without heat. No breaker has tripped, so it looks strange. The fault can be in your panel or outside, on the side of the power company. Call Alectra to ask about an outage, and call us to check the panel.",
        ],
      },
      {
        title: "Loose, warm or crackling",
        paragraphs: [
          "A plug that falls out by itself means that the outlet is worn. A cover that feels warm, a brown mark or a crackling switch means more than that. Stop using it, switch off its breaker and have it replaced. A dimmer may be slightly warm. It should never be hot.",
          `If you see sparks or smoke, do not read on. Go to our ${link("emergency-electrician.html", "emergency electrician")} page or call 647-980-9211.`,
        ],
      },
      {
        title: "Homes from the sixties and seventies",
        paragraphs: [
          "Parts of Bramalea and other older areas of Brampton have aluminum wiring. An outlet made only for copper will work on it for a while and then loosen. So when we repair one, we check what kind of wire is behind it and use the parts that belong to it.",
          `If the same problem comes back in one room after another, repairs stop making sense at some point. Then we talk about ${link("house-rewiring.html", "rewiring")}, room by room.`,
        ],
      },
      {
        title: "How the visit goes",
        steps: [
          "You show us what stopped working and tell us when it started.",
          "We test the outlet, the switch and the circuit, and look at the breaker.",
          "You hear what is wrong and what the repair costs before we start.",
          "We repair it, switch it on and test it with you.",
        ],
        after: "Have more than one thing on the list? Tell us when you book, so that we bring the right parts.",
      },
    ],
  },

  drain: {
    eyebrow: "Blocked drain guide",
    title: "Blocked drain in Brampton? Find out where it is stuck",
    intro: "Open the other taps in the house for a moment and listen. What you hear and see tells us where to start.",
    blocks: [
      {
        title: "Only one drain is slow",
        paragraphs: [
          "Then the blockage is close, usually within a metre or two of the sink, tub or shower. In the bathroom it is hair and soap. In the kitchen it is grease, rice and coffee grounds. In the laundry it is lint.",
          "You can try this: lift the stopper out and clean it, take the trap apart with a pail under it, or use a plunger with a wet cloth in the overflow hole. Hot water and dish soap help against fresh grease. They do nothing against hair.",
        ],
      },
      {
        title: "Two or more drains at once",
        paragraphs: [
          `Now the blocked drain is further along, in the pipe they share. The toilet gurgles when the washer empties, or water stands in the shower when somebody uses the sink. Stop using water and read our page on a ${link("main-drain-backup.html", "main drain backup")}.`,
        ],
      },
      {
        title: "Why we ask you to skip the drain cleaner",
        paragraphs: [
          "If the pipe is fully blocked, the liquid stays on top of the clog and eats at the trap, the chrome and later at the hands of the person who opens it. If you have already used some, tell us before we start. We will not be annoyed, but we do need gloves and glasses.",
        ],
      },
      {
        title: "How we clear it",
        steps: [
          "We ask which drains are slow and since when.",
          "We open the nearest access: the trap, a cleanout or the drain itself.",
          "A cable goes through the pipe and pulls the clog out or breaks it up.",
          "We run plenty of water and watch whether it keeps up.",
          "If it blocks again soon, we suggest a camera, so that nobody has to guess.",
        ],
      },
      {
        title: "Blocked again after a month",
        paragraphs: [
          `That is not bad luck. Older streets have clay or cast iron pipes, and tree roots find the joints. In newer homes it can be a pipe with a low spot, or a basement kitchen that was tied into a line that was never meant for it. A ${link("sewer-camera-inspection.html", "sewer camera inspection")} shows which one you have. Then you pay for one repair and not for five cleanings.`,
        ],
      },
      {
        title: "A smell, but the water runs",
        paragraphs: [
          "Pour a jug of water into every drain that nobody uses: the floor drain, the guest shower, the old laundry tub. The water in the trap dries up in winter and lets sewer air into the room. If the smell is gone by the next morning, that was all it was.",
        ],
      },
      {
        title: "Keep it open",
        points: [
          "Wipe pans with paper before you wash them",
          "Put a small strainer in the shower and empty it",
          "No wipes in the toilet, even if the package says flushable",
          "Once a week, fill the kitchen sink with hot water and let it go all at once",
          "Tell the people in the basement unit the same",
        ],
      },
    ],
  },
};
