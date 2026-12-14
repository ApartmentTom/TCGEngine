(() => {
    'use strict';

    window.createFaBRoguelikeEvents = function (content, random = Math.random) {
        const legacy = content.legacy;
        const roll = (min, max) => min + Math.floor(random() * (max - min + 1));
        const pick = (items, count) => {
            const pool = [...items];
            return Array.from({length: Math.min(count, pool.length)}, () => pool.splice(roll(0, pool.length - 1), 1)[0]);
        };
        const event = (id, details = {}) => ({kind: 'event', id, ...details});
        const selection = (mode, stock, reroll = null) => ({kind: 'cards', mode, stock: [...new Set(stock)], reroll});
        const add = (items) => items.map(id => selection('add', [id]));
        const heal = (run, amount, cap = 99) => Math.max(run.health, Math.min(run.health + amount, cap));
        const hurt = (run, amount) => Math.max(1, run.health - amount);
        const leave = ['Leave', () => ({})];
        const rewardSlots = ['Class', 'Class', 'Talent', 'Generic'];
        const shopSlots = ['Class', 'Class', 'Talent', 'Equipment:Common', 'Equipment', 'Generic', 'Generic', 'Power'];
        const openingQuery = {slots: ['Power', 'Power', 'Power'], rarity: 'Common', opening: true};
        const canCollect = (run, id) => {
            if (id === 'rogue604') return !run.powers.includes(id);
            if (id === 'rogue611') return !run.powers.some(power => /^rogue61[1-6]$/.test(power));
            return true;
        };

        function cardPool(run, type, rarity, slot, any) {
            const tag = run.allWeapons ? 'AllWeps' : legacy.backgroundTags[run.background];
            if (type === 'Talent' && !any && !['fai', 'lexi', 'aurora', 'vynnset', 'fang', 'boltyn', 'prism', 'enigma', 'zen', 'nuu', 'oscilio', 'verdance', 'florian', 'briar', 'oldhim', 'iyslander', 'chane', 'levia'].includes(run.hero)) type = 'Class';
            if (type === 'Power') {
                return Object.entries(legacy.powers).filter(([, row]) => row.offered && (!rarity || row.rarity === rarity)).map(([id]) => id);
            }
            return legacy.pools[type].filter(([, ...tags]) => {
                if (rarity && !tags.includes(rarity)) return false;
                if (type === 'Equipment') return (!slot || tags.includes(slot)) && (any || tags.includes('Generic') || tags.some(item => item.toLowerCase() === run.hero));
                return any || type === 'Generic' || tags.includes(tag);
            }).map(([id]) => id);
        }

        function sample(run, slots, rarity = '', any = false, opening = false) {
            const stock = [];
            let chance = run.majesticChance;
            for (const entry of slots) {
                const [type, specified, slot] = entry.split(':');
                let tier = specified || rarity;
                if (!tier && type !== 'Equipment') {
                    const die = roll(1, 100);
                    if (type === 'Power') tier = die >= 95 ? 'Majestic' : die >= 75 ? 'Rare' : 'Common';
                    else if (die <= chance) { tier = 'Majestic'; chance = 1; }
                    else if (die >= 75) { tier = 'Rare'; chance += 3; }
                    else { tier = 'Common'; chance += 1; }
                }
                const exclude = id => content.cardNames[id] && !stock.includes(id)
                    && (!opening || id !== 'rogue604')
                    && canCollect(run, id);
                const candidates = cardPool(run, type, tier, slot, any).filter(exclude);
                const fallback = candidates.length || opening ? candidates : cardPool(run, type, '', slot, any).filter(exclude);
                if (fallback.length) stock.push(pick(fallback, 1)[0]);
            }
            run.majesticChance = chance;
            return stock;
        }

        function offer(run, query) {
            if (query.mode) return selection(query.mode, pick([...new Set(run.deck)], query.all ? run.deck.length : 4), query);
            return selection('add', sample(run, query.slots, query.rarity, query.any, query.opening), query.reroll === false ? null : query);
        }

        function openingOffer(run) {
            return {...offer(run, openingQuery), mandatory: true, openingReward: true};
        }

        const handSlots = ['Hand', 'Off-Hand', 'Two hands'];

        function equipGear(gear, card, replace = true) {
            const slot = content.gearSlots[card];
            if (!slot) return gear;
            let next;
            if (slot === 'Two hands') {
                next = gear.filter(id => !handSlots.includes(content.gearSlots[id]));
            } else if (handSlots.includes(slot)) {
                next = gear.filter(id => content.gearSlots[id] !== 'Two hands'
                    && (slot !== 'Off-Hand' || content.gearSlots[id] !== 'Off-Hand'));
                const held = next.filter(id => handSlots.includes(content.gearSlots[id]));
                if (held.length >= 2) next.splice(next.lastIndexOf(held.at(-1)), 1);
            } else {
                next = gear.filter(id => content.gearSlots[id] !== slot);
            }
            return replace || next.length === gear.length ? [...next, card] : gear;
        }

        function take(run, card) {
            if (!canCollect(run, card)) return run;
            if (legacy.powers[card]) return {...run, powers: [...run.powers, card]};
            if (content.gearSlots[card]) {
                return {...run, inventory: [...run.inventory, card],
                    gear: run.battle ? run.gear : equipGear(run.gear, card, false)};
            }
            return {...run, deck: [...run.deck, card]};
        }

        function choose(run, frame, card) {
            if (card === 'skip' || frame.mode === 'pitchCard') return run;
            if (frame.mode === 'add') return take(run, card);
            if (frame.mode === 'duplicate') return {...run, deck: [...run.deck, card, card]};
            if (frame.mode === 'copy') return {...run, deck: [...run.deck, card]};
            const deck = [...run.deck];
            if (frame.mode === 'pitchColor') {
                const index = deck.indexOf(frame.original);
                if (index >= 0 && content.pitchVariants?.[frame.original]?.includes(card)) deck[index] = card;
                return {...run, deck};
            }
            if (frame.mode === 'removeAll') return {...run, deck: deck.filter(id => id !== card)};
            const index = deck.indexOf(card);
            if (index >= 0) deck.splice(index, 1);
            return {...run, deck};
        }

        function crossroads(run) {
            const die = roll(1, 100);
            const ids = pick(legacy.eventTiers[die > 90 ? 2 : die > 70 ? 1 : 0], 2);
            if (run.cleansed) ids.unshift(238);
            return {kind: 'crossroads', ids};
        }

        // A themed shop passes its own stock slots, name, text and discount.
        function market(run, id, themed = null) {
            if (themed) return {id, stock: sample(run, themed.slots), removing: false, name: themed.name, text: themed.text, discount: themed.discount ?? 0};
            const slots = {211: Array(6).fill('Equipment'), 213: Array(4).fill('Power')}[id] || shopSlots;
            return {id, stock: sample(run, slots), removing: false};
        }

        function price(id, card, discount = 0) {
            const base = content.prices[card];
            if (discount) return Math.max(1, base - discount);
            return id === 211 ? base / 2 : base - ({213: 2, 230: 1}[id] || 0);
        }

        // One small themed shop per land, offered as an alternative stop before the round 5 fight.
        const landShop = (name, art, text, slots, discount, browse) => ({
            name, art, text,
            choices: run => [
                [browse, () => ({market: market(run, 'stall', {name, text, slots, discount})})],
                ['Keep moving', () => outcome('You leave the stall behind.', {}, null)]
            ]
        });

        const outcome = (text, changes = {}, art) => ({...changes, feedback: {text, art}});
        const recover = (run, amount, intro, changes = {}) => {
            const health = heal(run, amount);
            const recovered = health - run.health;
            return outcome(`${intro} ${recovered ? `You recover ${recovered} life.` : 'Your life is already full.'}`, {...changes, health});
        };
        const regionalEvents = {
            forward_camp: {
                name: 'Scarborough’s Forward Camp',
                art: 'seek_horizon_red',
                text: 'A field medic tends the expedition’s wounded. Scarborough has left his notes beside a trail map.',
                scoutingResult: 'Scarborough’s notes reveal what to expect on the trails',
                choices: run => [
                    ['Pay 2 gold to recover 5 life', () => recover(run, 5, 'The field medic dresses your wounds for 2 gold.', {gold: run.gold - 2}), run.gold >= 2],
                    ['Study the expedition notes', () => ({scouted: true, feedback: {scouting: true}})]
                ]
            },
            bloodroot_ford: {
                name: 'Bloodroot Ford',
                art: 'barraging_brawnhide_red',
                text: 'The water will wash your scent away. On the dry bank, a dropped pack lies among the tracks.',
                choices: run => [
                    ['Wade across and wash away your scent', () => outcome('The current washes away your scent. If you fight the Brawnhide, its first attack has 2 less power.', {washedScent: true})],
                    ['Search for supplies on the dry bank', () => roll(1, 3) === 1
                        ? outcome('The pack is empty. You leave the bank without any supplies.', {}, null)
                        : outcome('You find 3 gold in the abandoned pack.', {gold: run.gold + 3}, 'gold')]
                ]
            },
            haldor_warren: {
                name: 'Haldor Root Warren',
                art: 'evergreen_red',
                text: 'The high roots leave a sheltered hollow large enough to sleep in or sort your pack.',
                choices: run => [
                    ['Rest and recover 4 life', () => recover(run, 4, 'You rest in the shelter of the roots.')],
                    ['Remove a card from your deck', () => outcome('You make room in your pack. Choose a card to leave behind.',
                        {steps: [offer(run, {mode: 'remove', all: true})]}), run.deck.length > 1]
                ]
            },
            wintergold: {
                name: 'Wintergold in Bloom',
                art: 'spring_tidings_yellow',
                text: 'A rare blue flower catches the light. Its petals wilt as soon as they leave the stem.',
                choices: run => [
                    ['Use the flower to recover 6 life', () => recover(run, 6, 'You use the Wintergold before it wilts.')],
                    ['Recover 2 life and pack a Sigil of Solace', () => recover(run, 2, 'You add a Sigil of Solace to your deck.',
                        {deck: [...run.deck, 'sigil_of_solace_red']})]
                ]
            },
            hunters_supply: {
                name: 'The Hunters’ Supply Cache',
                art: 'seek_horizon_red',
                text: 'A camp quartermaster has spare cards and equipment to trade before the last push.',
                choices: run => [
                    ['Browse the supplies', () => ({market: market(run, 8)})],
                    ['Change a card’s pitch color', () => ({steps: [pitchCardOffer(run)]}), pitchCards(run).length > 0]
                ]
            },
            trapped_pathway: {
                name: 'Trapped Pathway',
                art: 'pitfall_trap_yellow',
                text: 'A tripwire crosses the shortcut. You can see a purse hanging just beyond it.',
                choices: run => [
                    ['Take the long way around', () => outcome('You skirt the tripwire and reach the clearing safely.', {}, null)],
                    ['Cross the tripwire for 5 gold (lose 3 life)', () => outcome(
                        'The trap snaps shut behind you. You lose 3 life and recover 5 gold from the purse.',
                        {health: hurt(run, 3), gold: run.gold + 5}, 'gold'), run.health > 3]
                ]
            },
            boneyard_tribute: {
                name: 'The Boneyard Tribute',
                art: 'visit_the_boneyard_blue',
                text: 'Chief Ruk’utan watches from the ribs of a fallen beast. His shaman asks for a tribute before you cross the clearing.',
                choices: run => [
                    ['Pay 2 gold for safe passage and recover 3 life', () => recover(run, 3, 'The shaman accepts 2 gold and gives you a place to rest.', {gold: run.gold - 2}), run.gold >= 2],
                    ['Offer a card for a blessing', () => outcome('Choose a card to give up. In return, the shaman will offer you a rare power.', {steps: [
                        {...offer(run, {mode: 'remove', all: true}), reroll: null, mandatory: true},
                        offer(run, {slots: ['Power', 'Power', 'Power'], rarity: 'Rare'})
                    ]}), run.deck.length > 1]
                ]
            },
            // Volcor: Shiyana seeks aid at the Emperor's court as the empire falls.
            ash_market: {
                name: 'The Ash Market',
                art: 'fresh_from_the_forge_red',
                text: 'Below the Aether gate, merchants sell blades and scrolls to anyone heading for the palace.',
                choices: run => [
                    ['Browse the wares', () => ({market: market(run, 8)})],
                    ['Change a card’s pitch color', () => ({steps: [pitchCardOffer(run)]}), pitchCards(run).length > 0]
                ]
            },
            imperial_audience: {
                name: 'The Petitioners’ Hall',
                art: 'for_the_emperor_red',
                text: 'Petitioners wait for days to be heard. A clerk sells copies of the court’s guard rota, and a priest offers blessings for the road.',
                scoutingResult: 'The guard rota tells you who holds each road to the palace',
                choices: run => [
                    ['Buy the guard rota for 1 gold', () => ({gold: run.gold - 1, scouted: true, feedback: {scouting: true}}), run.gold >= 1],
                    ['Accept the priest’s blessing and recover 3 life', () => recover(run, 3, 'The priest marks your brow with ash.')]
                ]
            },
            palace_infirmary: {
                name: 'The Palace Infirmary',
                art: 'phoenix_flame_red',
                text: 'Healers tend the wounded from both sides of the fighting. Nobody asks which side you are on.',
                choices: run => [
                    ['Pay 2 gold to recover 6 life', () => recover(run, 6, 'A healer closes your wounds for 2 gold.', {gold: run.gold - 2}), run.gold >= 2],
                    ['Remove a card from your deck', () => outcome('You leave something behind with the wounded. Choose a card to remove.',
                        {steps: [offer(run, {mode: 'remove', all: true})]}), run.deck.length > 1]
                ]
            },
            emberforge: {
                name: 'The Emberforge',
                art: 'fresh_from_the_forge_red',
                text: 'With the court in chaos, the imperial forge is unguarded. Its fires are still burning.',
                choices: run => [
                    ['Forge a piece of equipment (lose 2 life)', () => outcome('The heat is fierce, but the work is good. Choose a piece of equipment.',
                        {health: hurt(run, 2), steps: [offer(run, {slots: ['Equipment', 'Equipment'], reroll: false})]}), run.health > 2],
                    ['Take the forge’s gold and go (gain 4 gold)', () => outcome('You pocket 4 gold from the forge master’s strongbox.', {gold: run.gold + 4}, 'gold')]
                ]
            },
            rebel_cache: {
                name: 'The Rebel Cache',
                art: 'uprising_red',
                text: 'The rebels have left weapons and supplies in a burned-out house. Nobody is guarding them.',
                choices: run => [
                    ['Take the supplies (gain 3 gold)', () => outcome('You find 3 gold among the rebels’ supplies.', {gold: run.gold + 3}, 'gold')],
                    ['Take a rebel’s weapon training', () => outcome('You study the rebels’ drills. Choose a card to add to your deck.',
                        {steps: [offer(run, {slots: rewardSlots})]})]
                ]
            },
            caldera_shrine: {
                name: 'The Caldera Shrine',
                art: 'rise_up_red',
                text: 'An old shrine to the dragons stands on the path to the caldera. Its fire has never gone out.',
                choices: run => [
                    ['Rest by the eternal flame and recover 6 life', () => recover(run, 6, 'You rest by the shrine’s fire.')],
                    ['Recover 2 life and pack a Sigil of Solace', () => recover(run, 2, 'You add a Sigil of Solace to your deck.',
                        {deck: [...run.deck, 'sigil_of_solace_red']})]
                ]
            },
            smugglers_tunnel: {
                name: 'The Smugglers’ Tunnel',
                art: 'smoke_out_red',
                text: 'A tunnel leads around the caldera, but the air inside is thick with smoke.',
                choices: run => [
                    ['Take the main path', () => outcome('You climb the main path to the caldera.', {}, null)],
                    ['Crawl through the tunnel for a power (lose 3 life)', () => outcome('The smoke burns your lungs, but the smugglers left something behind.',
                        {health: hurt(run, 3), steps: [offer(run, {slots: ['Power', 'Power', 'Power']})]}), run.health > 3]
                ]
            },
            // The Pits: Shiyana follows the Emperor's contract into the underworld beneath Metrix.
            black_market: {
                name: 'The Black Market',
                art: 'plunder_the_poor_red',
                text: 'Stolen goods from every land in Rathe are laid out on blankets. Nobody asks where anything came from.',
                choices: run => [
                    ['Browse the wares', () => ({market: market(run, 8)})],
                    ['Change a card’s pitch color', () => ({steps: [pitchCardOffer(run)]}), pitchCards(run).length > 0]
                ]
            },
            gutter_doctor: {
                name: 'The Gutter Doctor',
                art: 'infect_red',
                text: 'A back-alley doctor patches up anyone who pays. She also sells word of who is waiting on each route.',
                scoutingResult: 'The doctor tells you who is waiting on each route into the Pits',
                choices: run => [
                    ['Buy the doctor’s gossip for 1 gold', () => ({gold: run.gold - 1, scouted: true, feedback: {scouting: true}}), run.gold >= 1],
                    ['Pay 2 gold to recover 5 life', () => recover(run, 5, 'The doctor stitches you up for 2 gold.', {gold: run.gold - 2}), run.gold >= 2]
                ]
            },
            broker_ledger: {
                name: 'A Broker’s Ledger',
                art: 'rob_the_rich_red',
                text: 'A dead broker’s ledger lies in the mud. Its pages list contracts, and the gold paid for them.',
                choices: run => [
                    ['Take the gold tucked in the binding (gain 5 gold)', () => outcome('You find 5 gold sewn into the ledger’s binding.', {gold: run.gold + 5}, 'gold')],
                    ['Study the contracts', () => outcome('The contracts teach you how the Pits do business. Choose a card to add to your deck.',
                        {steps: [offer(run, {slots: rewardSlots})]})]
                ]
            },
            scrap_heap: {
                name: 'The Scrap Heap',
                art: 'scrap_trader_red',
                text: 'Metrix throws away more than most cities own. Somewhere in the heap there is good equipment.',
                choices: run => [
                    ['Dig through the heap (lose 2 life)', () => outcome('Your hands are cut to ribbons, but you find something useful. Choose a piece of equipment.',
                        {health: hurt(run, 2), steps: [offer(run, {slots: ['Equipment', 'Equipment'], reroll: false})]}), run.health > 2],
                    ['Sell scrap to the collectors (gain 3 gold)', () => outcome('The collectors pay 3 gold for a sack of scrap.', {gold: run.gold + 3}, 'gold')]
                ]
            },
            safehouse: {
                name: 'The Safehouse',
                art: 'sink_below_red',
                text: 'A gang safehouse with a bolt on the door. For a price, nobody will disturb you here.',
                choices: run => [
                    ['Pay 2 gold to rest and recover 6 life', () => recover(run, 6, 'You sleep behind a bolted door for 2 gold.', {gold: run.gold - 2}), run.gold >= 2],
                    ['Remove a card from your deck', () => outcome('You leave something in the safehouse. Choose a card to remove.',
                        {steps: [offer(run, {mode: 'remove', all: true})]}), run.deck.length > 1]
                ]
            },
            drowned_shrine: {
                name: 'The Drowned Shrine',
                art: 'sink_below_red',
                text: 'A shrine from the old city has sunk beneath the canals. Candles still float on the water.',
                choices: run => [
                    ['Rest by the candles and recover 6 life', () => recover(run, 6, 'You rest beside the drowned shrine.')],
                    ['Recover 2 life and pack a Sigil of Solace', () => recover(run, 2, 'You add a Sigil of Solace to your deck.',
                        {deck: [...run.deck, 'sigil_of_solace_red']})]
                ]
            },
            grate_shortcut: {
                name: 'The Storm Grate',
                art: 'scuttle_the_canal_red',
                text: 'A storm grate drops straight into the deep canal. Something valuable has caught in the bars.',
                choices: run => [
                    ['Take the long way down', () => outcome('You take the long way to the deep canal.', {}, null)],
                    ['Squeeze through the grate for a power (lose 3 life)', () => outcome('The bars scrape you raw, but you pull something free.',
                        {health: hurt(run, 3), steps: [offer(run, {slots: ['Power', 'Power', 'Power']})]}), run.health > 3]
                ]
            },
            // Metrix: Shiyana climbs Teklovossen's city in search of siege engines for Solana.
            parts_bazaar: {
                name: 'The Parts Bazaar',
                art: 'scrap_trader_red',
                text: 'Stalls of gears, cogs and second-hand weapons fill the lower tiers.',
                choices: run => [
                    ['Browse the wares', () => ({market: market(run, 8)})],
                    ['Change a card’s pitch color', () => ({steps: [pitchCardOffer(run)]}), pitchCards(run).length > 0]
                ]
            },
            racing_book: {
                name: 'The Racing Book',
                art: 'zero_to_sixty_red',
                text: 'A bookmaker takes bets on the street races. For a coin, he’ll tell you who is out on the tracks tonight.',
                scoutingResult: 'The bookmaker tells you who is out on each route tonight',
                choices: run => [
                    ['Pay 1 gold for the bookmaker’s tips', () => ({gold: run.gold - 1, scouted: true, feedback: {scouting: true}}), run.gold >= 1],
                    ['Bet 2 gold on a race', () => roll(1, 2) === 1
                        ? outcome('Your racer crosses the line first. You collect 5 gold for your 2 gold bet.', {gold: run.gold + 3}, 'gold')
                        : outcome('Your racer crashes on the last bend. You lose your 2 gold.', {gold: run.gold - 2}, null), run.gold >= 2]
                ]
            },
            repair_bay: {
                name: 'The Repair Bay',
                art: 'medkit_blue',
                text: 'Mechanics patch up racers and their machines. They’ll patch you up too, for a price.',
                choices: run => [
                    ['Pay 2 gold to recover 6 life', () => recover(run, 6, 'The mechanics patch you up for 2 gold.', {gold: run.gold - 2}), run.gold >= 2],
                    ['Remove a card from your deck', () => outcome('You strip out a part you don’t need. Choose a card to remove.',
                        {steps: [offer(run, {mode: 'remove', all: true})]}), run.deck.length > 1]
                ]
            },
            salvage_yard: {
                name: 'The Salvage Yard',
                art: 'dumpster_dive_red',
                text: 'Broken machines are piled high behind the racing tracks. Some of the parts are still good.',
                choices: run => [
                    ['Salvage some equipment (lose 2 life)', () => outcome('You cut yourself on the scrap, but find something useful. Choose a piece of equipment.',
                        {health: hurt(run, 2), steps: [offer(run, {slots: ['Equipment', 'Equipment'], reroll: false})]}), run.health > 2],
                    ['Sell scrap metal (gain 4 gold)', () => outcome('A scrap dealer pays 4 gold for your haul.', {gold: run.gold + 4}, 'gold')]
                ]
            },
            rooftop_garden: {
                name: 'The Rooftop Garden',
                art: 'sigil_of_solace_red',
                text: 'Above the smog, a quiet garden grows on the roof of an old factory.',
                choices: run => [
                    ['Rest in the garden and recover 5 life', () => recover(run, 5, 'You rest among the plants, far above the noise.')],
                    ['Study the city from above', () => outcome('From up here you can see how Metrix fits together. Choose a card to add to your deck.',
                        {steps: [offer(run, {slots: rewardSlots})]})]
                ]
            },
            power_plant: {
                name: 'The Power Plant',
                art: 'induction_chamber_red',
                text: 'Teklovossen’s tower draws its power from this plant. A spare battery hums on the workbench.',
                choices: run => [
                    ['Recharge and recover 6 life', () => recover(run, 6, 'The warmth of the generators eases your wounds.')],
                    ['Recover 2 life and pack a Sigil of Solace', () => recover(run, 2, 'You add a Sigil of Solace to your deck.',
                        {deck: [...run.deck, 'sigil_of_solace_red']})]
                ]
            },
            maintenance_lift: {
                name: 'The Maintenance Lift',
                art: 'high_octane_red',
                text: 'An unguarded maintenance lift runs straight up the tower. The cables look badly worn.',
                choices: run => [
                    ['Take the stairs', () => outcome('You climb the stairs to the top of the tower.', {}, null)],
                    ['Ride the lift for a power (lose 3 life)', () => outcome('The lift jolts to a stop near the top. You climb out bruised, holding something useful.',
                        {health: hurt(run, 3), steps: [offer(run, {slots: ['Power', 'Power', 'Power']})]}), run.health > 3]
                ]
            },
            // Misteria
            tea_house: {
                name: "The Mountain Tea House",
                art: "wind_chakra_red",
                text: "Travellers trade supplies over bowls of tea before the climb.",
                choices: run => [
                    ['Browse the wares', () => ({market: market(run, 8)})],
                    ['Change a card’s pitch color', () => ({steps: [pitchCardOffer(run)]}), pitchCards(run).length > 0]
                ]
            },
            prayer_wheels: {
                name: "The Prayer Wheels",
                art: "bonds_of_ancestry_red",
                text: "A monk turns the prayer wheels. For an offering, she tells travellers who waits on each path.",
                scoutingResult: "The monk tells you who waits on each path",
                choices: run => [
                    ['Pay 1 gold to learn who waits on each route', () => ({gold: run.gold - 1, scouted: true, feedback: {scouting: true}}), run.gold >= 1],
                    ['Rest a while and recover 3 life', () => recover(run, 3, 'You rest before moving on.')]
                ]
            },
            healing_spring: {
                name: "The Healing Spring",
                art: "spring_tidings_yellow",
                text: "Warm water bubbles up between the rocks. The monks guard it carefully.",
                choices: run => [
                    ['Pay 2 gold to recover 6 life', () => recover(run, 6, 'Your wounds are tended for 2 gold.', {gold: run.gold - 2}), run.gold >= 2],
                    ['Remove a card from your deck', () => outcome('You leave something behind. Choose a card to remove.',
                        {steps: [offer(run, {mode: 'remove', all: true})]}), run.deck.length > 1]
                ]
            },
            forgotten_armoury: {
                name: "The Forgotten Armoury",
                art: "tiger_taming_khakkara",
                text: "An abandoned temple still has its armoury, though the roof has fallen in.",
                choices: run => [
                    ['Take some equipment (lose 2 life)', () => outcome('It costs you, but you find something useful. Choose a piece of equipment.',
                        {health: hurt(run, 2), steps: [offer(run, {slots: ['Equipment', 'Equipment'], reroll: false})]}), run.health > 2],
                    ['Sell what you can carry (gain 4 gold)', () => outcome('You sell what you can carry for 4 gold.', {gold: run.gold + 4}, 'gold')]
                ]
            },
            scroll_library: {
                name: "The Scroll Library",
                art: "astral_etchings_red",
                text: "Old scrolls on the fighting arts fill a hidden library. Someone has left a purse between the shelves.",
                choices: run => [
                    ['Take the hidden purse (gain 4 gold)', () => outcome('You find 4 gold hidden away.', {gold: run.gold + 4}, 'gold')],
                    ['Study what you find', () => outcome('You learn something new. Choose a card to add to your deck.',
                        {steps: [offer(run, {slots: rewardSlots})]})]
                ]
            },
            spirit_shrine: {
                name: "The Spirit Shrine",
                art: "sacred_art_jade_tiger_domain_blue",
                text: "A shrine to the ancestors stands where the veil is thinnest. Incense still burns.",
                choices: run => [
                    ['Rest and recover 6 life', () => recover(run, 6, 'You rest and recover.')],
                    ['Recover 2 life and pack a Sigil of Solace', () => recover(run, 2, 'You add a Sigil of Solace to your deck.',
                        {deck: [...run.deck, 'sigil_of_solace_red']})]
                ]
            },
            cliff_path: {
                name: "The Cliff Path",
                art: "flying_kick_red",
                text: "A narrow ledge leads straight to the summit. One slip would be costly.",
                choices: run => [
                    ['Take the safe way', () => outcome('You take the long way round.', {}, null)],
                    ['Take the risk for a power (lose 3 life)', () => outcome('It hurts, but you come away with something useful.',
                        {health: hurt(run, 3), steps: [offer(run, {slots: ['Power', 'Power', 'Power']})]}), run.health > 3]
                ]
            },
            // Aria
            rosetta_fair: {
                name: "The Rosetta Fair",
                art: "sowing_thorns_red",
                text: "Merchants from every corner of Aria sell their wares in Rosetta's market.",
                choices: run => [
                    ['Browse the wares', () => ({market: market(run, 8)})],
                    ['Change a card’s pitch color', () => ({steps: [pitchCardOffer(run)]}), pitchCards(run).length > 0]
                ]
            },
            stargazers_tower: {
                name: "The Stargazers' Tower",
                art: "meteoric_impact_red",
                text: "Stargazers read the omens in the sky. For a coin, they read the roads as well.",
                scoutingResult: "The stargazers tell you who waits on each road",
                choices: run => [
                    ['Pay 1 gold to learn who waits on each route', () => ({gold: run.gold - 1, scouted: true, feedback: {scouting: true}}), run.gold >= 1],
                    ['Rest a while and recover 3 life', () => recover(run, 3, 'You rest before moving on.')]
                ]
            },
            healers_grove: {
                name: "The Healers' Grove",
                art: "rites_of_replenishment_red",
                text: "Healers tend a grove of flowering trees. Their care is not free.",
                choices: run => [
                    ['Pay 2 gold to recover 6 life', () => recover(run, 6, 'Your wounds are tended for 2 gold.', {gold: run.gold - 2}), run.gold >= 2],
                    ['Remove a card from your deck', () => outcome('You leave something behind. Choose a card to remove.',
                        {steps: [offer(run, {mode: 'remove', all: true})]}), run.deck.length > 1]
                ]
            },
            storm_forge: {
                name: "The Storm Forge",
                art: "electryn_mindmeld_yellow",
                text: "A smith forges equipment with lightning. Getting close is dangerous.",
                choices: run => [
                    ['Take some equipment (lose 2 life)', () => outcome('It costs you, but you find something useful. Choose a piece of equipment.',
                        {health: hurt(run, 2), steps: [offer(run, {slots: ['Equipment', 'Equipment'], reroll: false})]}), run.health > 2],
                    ['Sell what you can carry (gain 4 gold)', () => outcome('You sell what you can carry for 4 gold.', {gold: run.gold + 4}, 'gold')]
                ]
            },
            elemental_circle: {
                name: "The Elemental Circle",
                art: "force_of_nature_blue",
                text: "A circle of standing stones hums with power. An offering has been left at its centre.",
                choices: run => [
                    ['Take the hidden purse (gain 4 gold)', () => outcome('You find 4 gold hidden away.', {gold: run.gold + 4}, 'gold')],
                    ['Study what you find', () => outcome('You learn something new. Choose a card to add to your deck.',
                        {steps: [offer(run, {slots: rewardSlots})]})]
                ]
            },
            frozen_lake: {
                name: "The Frozen Lake",
                art: "oaken_old_red",
                text: "A still lake lies on the way north. Its waters are said to heal.",
                choices: run => [
                    ['Rest and recover 6 life', () => recover(run, 6, 'You rest and recover.')],
                    ['Recover 2 life and pack a Sigil of Solace', () => recover(run, 2, 'You add a Sigil of Solace to your deck.',
                        {deck: [...run.deck, 'sigil_of_solace_red']})]
                ]
            },
            ice_bridge: {
                name: "The Ice Bridge",
                art: "glacial_footsteps_red",
                text: "A bridge of ice spans the gorge. It creaks under every step.",
                choices: run => [
                    ['Take the safe way', () => outcome('You take the long way round.', {}, null)],
                    ['Take the risk for a power (lose 3 life)', () => outcome('It hurts, but you come away with something useful.',
                        {health: hurt(run, 3), steps: [offer(run, {slots: ['Power', 'Power', 'Power']})]}), run.health > 3]
                ]
            },
            // Themed land shops
            bone_traders: landShop("The Bone Traders", 'visit_the_boneyard_blue', "Hunters trade charms carved from the bones of great beasts.", ["Power", "Power", "Power", "Generic"], 1, "Trade for charms"),
            gadget_bazaar: landShop("The Gadget Bazaar", 'fresh_from_the_forge_red', "Tinkerers sell spare parts, armour plating and gadgets of doubtful safety.", ["Equipment", "Equipment", "Equipment", "Generic", "Generic"], 1, "Browse the gadgets"),
            dracai_armoury: landShop("The Dracai Armoury", 'fresh_from_the_forge_red', "An armourer who once served the Emperor sells what the palace no longer needs.", ["Equipment", "Equipment", "Equipment", "Equipment"], 2, "Browse the armoury"),
            smugglers_stall: landShop("The Smuggler's Stall", 'sink_below_red', "A smuggler opens a crate under a bridge. Everything is cheap, and nothing has a receipt.", ["Class", "Class", "Generic", "Generic", "Generic"], 1, "Look in the crate"),
            mistveil_apothecary: landShop("The Mistveil Apothecary", 'moon_chakra_red', "Jars of herbs and folded scrolls line the shelves. The keeper bows and says nothing.", ["Power", "Power", "Talent", "Talent"], 1, "Browse the shelves"),
            elemental_exchange: landShop("The Elemental Exchange", 'rosetta_thorn', "Traders from every corner of Aria barter charms of ice, lightning and earth.", ["Talent", "Talent", "Talent", "Generic", "Power"], 1, "Barter with the traders"),
            blood_bazaar: landShop("The Blood Bazaar", 'putrid_stirrings_red', "Cultists sell forbidden rites. They take gold, and they ask what else you might give.", ["Class", "Class", "Class", "Power", "Power"], 1, "Inspect the rites"),
            // The Demonastery
            cult_market: {
                name: "The Cultists' Market",
                art: "putrid_stirrings_red",
                text: "Even the Demonastery has a market, though its wares are best not asked about.",
                choices: run => [
                    ['Browse the wares', () => ({market: market(run, 8)})],
                    ['Change a card’s pitch color', () => ({steps: [pitchCardOffer(run)]}), pitchCards(run).length > 0]
                ]
            },
            whispering_cell: {
                name: "The Whispering Cell",
                art: "deathly_wail_red",
                text: "A prisoner whispers through the bars. He knows every face in the Demonastery, for a price.",
                scoutingResult: "The prisoner tells you who waits in each hall",
                choices: run => [
                    ['Pay 1 gold to learn who waits on each route', () => ({gold: run.gold - 1, scouted: true, feedback: {scouting: true}}), run.gold >= 1],
                    ['Rest a while and recover 3 life', () => recover(run, 3, 'You rest before moving on.')]
                ]
            },
            blood_font: {
                name: "The Blood Font",
                art: "bloodfrenzy_gloomblade_red",
                text: "A font of dark blood heals wounds, but the cultists charge for it.",
                choices: run => [
                    ['Pay 2 gold to recover 6 life', () => recover(run, 6, 'Your wounds are tended for 2 gold.', {gold: run.gold - 2}), run.gold >= 2],
                    ['Remove a card from your deck', () => outcome('You leave something behind. Choose a card to remove.',
                        {steps: [offer(run, {mode: 'remove', all: true})]}), run.deck.length > 1]
                ]
            },
            shadow_armoury: {
                name: "The Shadow Armoury",
                art: "galaxxi_black",
                text: "Weapons and armour of the Shadow lie in racks. They are cold to the touch.",
                choices: run => [
                    ['Take some equipment (lose 2 life)', () => outcome('It costs you, but you find something useful. Choose a piece of equipment.',
                        {health: hurt(run, 2), steps: [offer(run, {slots: ['Equipment', 'Equipment'], reroll: false})]}), run.health > 2],
                    ['Sell what you can carry (gain 4 gold)', () => outcome('You sell what you can carry for 4 gold.', {gold: run.gold + 4}, 'gold')]
                ]
            },
            forbidden_library: {
                name: "The Forbidden Library",
                art: "rift_bind_red",
                text: "Books of forbidden lore line the walls. One of them is hollow.",
                choices: run => [
                    ['Take the hidden purse (gain 4 gold)', () => outcome('You find 4 gold hidden away.', {gold: run.gold + 4}, 'gold')],
                    ['Study what you find', () => outcome('You learn something new. Choose a card to add to your deck.',
                        {steps: [offer(run, {slots: rewardSlots})]})]
                ]
            },
            solanian_camp: {
                name: "A Solanian Field Camp",
                art: "sigil_of_solace_red",
                text: "Solana's soldiers have made camp in a broken hall. They treat you as one of their own.",
                choices: run => [
                    ['Rest and recover 6 life', () => recover(run, 6, 'You rest and recover.')],
                    ['Recover 2 life and pack a Sigil of Solace', () => recover(run, 2, 'You add a Sigil of Solace to your deck.',
                        {deck: [...run.deck, 'sigil_of_solace_red']})]
                ]
            },
            dimensional_rift: {
                name: "A Dimensional Rift",
                art: "dimenxxional_gateway_red",
                text: "A rift tears through the floor. Something useful glitters on the other side.",
                choices: run => [
                    ['Take the safe way', () => outcome('You take the long way round.', {}, null)],
                    ['Take the risk for a power (lose 3 life)', () => outcome('It hurts, but you come away with something useful.',
                        {health: hurt(run, 3), steps: [offer(run, {slots: ['Power', 'Power', 'Power']})]}), run.health > 3]
                ]
            }
        };

        const pitchCards = run => [...new Set(run.deck)].filter(id => content.pitchVariants?.[id]?.length);
        const pitchCardOffer = run => selection('pitchCard', pitchCards(run));
        const pitchColorOffer = card => ({...selection('pitchColor', content.pitchVariants[card]), original: card});

        function actions(run, frame) {
            const {id, level = 0} = frame;
            const reward = (rarity = '', any = false) => offer(run, {slots: rewardSlots, rarity, any});
            const power = (rarity = '', count = 3) => offer(run, {slots: Array(count).fill('Power'), rarity});
            const equipment = (rarity = '', slot = '') => offer(run, {slots: [`Equipment:${rarity}:${slot}`], reroll: !slot});
            const remove = (all = false, every = false, mandatory = false) =>
                ({...offer(run, {mode: all ? 'removeAll' : 'remove', all: every}), mandatory});
            const copy = (mode = 'copy') => offer(run, {mode});
            const grant = (...steps) => ({steps});
            const after = (changes, ...steps) => ({...changes, steps});
            if (id >= 217 && id <= 228) {
                const ornate = id >= 223;
                const color = (id - 217) % 6;
                return [['Open the chest', () => {
                    if (color === 0) return {gold: run.gold + (ornate ? roll(14, 20) : roll(4, 10))};
                    if (color === 1) return ornate ? grant(equipment('Legendary')) : grant(equipment(), equipment());
                    if (color === 5) return grant(power(ornate ? 'Majestic' : 'Common', ornate ? 2 : 3));
                    const type = ['Class', 'Talent', 'Generic'][color - 2];
                    return grant(offer(run, {slots: Array(ornate ? 3 : 4).fill(type), rarity: ornate ? 'Majestic' : ''}));
                }], leave];
            }
            switch (id) {
                case 7: return [['Rest', () => ({health: heal(run, 10, 20)})], ['Reflect', () => grant(remove(false, true))], leave];
                case 8: case 211: case 213: case 230: return [['Browse the wares', () => ({market: market(run, id)})], leave];
                case 10: return [['Search the treasure', () => grant(power())]];
                case 201: return [['Loot the battlefield', () => after({gold: run.gold + 1}, ...add(['ironrot_helm']))],
                    ['Pay respects', () => after({health: heal(run, 2)}, ...add(['remembrance_yellow']))]];
                case 202: return [['Search', () => grant(reward(), reward())], leave];
                case 203: return [['Enter the stream', () => ({health: roll(1, 10) <= 3 ? hurt(run, 3) : heal(run, 5, 20)})], leave];
                case 204: return [['Forge equipment', () => grant(...['Legs', 'Arms', 'Chest', 'Head'].map(slot => equipment('Common', slot)))],
                    ['Commission legendary equipment', () => grant(equipment('Legendary'))], leave];
                case 205:
                    if (level) {
                        const blessing = ['Common', 'Rare', 'Majestic'][level - 1];
                        return [[`Receive a ${blessing.toLowerCase()} blessing`, () => grant(reward(blessing))],
                            ...(level < 3 && run.deck.length ? [['Make another offering', () => grant(remove(false, false, true), event(205, {level: level + 1}))]] : [])];
                    }
                    return [['Make an offering', () => grant(remove(false, false, true), event(205, {level: 1})), run.deck.length > 0],
                        ['Quietly pray', () => ({health: heal(run, 7)})], leave];
                case 206: return [['Offer 1 life', () => after({health: hurt(run, 1)}, roll(1, 4) === 3 ? power() : event(206)), run.health > 1], leave];
                case 208: return [['Trade 1 gold for the stone', () => after({gold: run.gold - 1}, ...add(pick(legacy.special.gem, 1))), run.gold >= 1], leave];
                case 210: return [['Leave the gold behind', () => ({gold: 0})],
                    ['Retrieve your coins', () => ({gold: run.gold + 4, health: hurt(run, 4)}), run.health >= 5]];
                case 212: return [['Show the master a card', () => grant(copy('duplicate'))], leave];
                case 214: return [['Tell your story', () => grant(remove())], ['Hear his story', () => grant(reward())],
                    ['Sit peacefully', () => grant(remove(), reward())], leave];
                case 215: return [['Spar briefly', () => grant(copy())], ['Spar until nightfall', () => after({health: hurt(run, 4)}, copy(), copy()), run.health >= 5], leave];
                case 216: {
                    const [own, ...others] = legacy.special.specialization[run.hero];
                    return [['Your face', () => grant(...add([own, own]))], ['The face of another', () => {
                        const [card] = pick(others, 1);
                        return grant(...add([card, card]));
                    }]];
                }
                case 229: return [['Join the dice game', () => {
                    const wager = Math.min(run.gold, roll(4, 8));
                    const won = roll(0, 3);
                    return outcome(`You wager ${wager} gold and win ${won} ${won === 1 ? 'reroll' : 'rerolls'}.`,
                        {gold: run.gold - wager, rerolls: run.rerolls + won});
                }], leave];
                case 231: return [['Make an offering', () => grant(remove(true, false, true))]];
                case 232: return [['Stare into the mirror', () => ({deck: [...run.deck, ...run.deck]})],
                    ['Shatter the mirror and replace your deck', () => after({deck: []}, ...Array.from({length: 4}, () => reward('Majestic')))], leave];
                case 233: return [['Salvage the weapons', () => after({allWeapons: run.hero === 'dorinthea'}, ...add(legacy.special.weapon[run.hero]))],
                    ['Lay the dead to rest', () => grant(...add(['sigil_of_solace_red']))]];
                case 234: return [['Search the library', () => grant(reward('', true), reward('', true))], ['Donate a card', () => grant(remove())],
                    ['Change a card’s pitch color', () => grant(pitchCardOffer(run)), pitchCards(run).length > 0], leave];
                case 235: return [['Take a bite', () => after({health: hurt(run, level + 1)}, remove(), event(235, {level: level + 1})), run.health > level + 1],
                    ['Save some for later', () => grant(...add(['mutated_mass_blue', 'mutated_mass_blue'])), level === 0], leave];
                case 236: return [['Rest by the sigil', () => ({rerolls: 20})], ['Take the sigil', () => grant(...add(Array(3).fill('sigil_of_solace_red')))]];
                case 237: return [['Cleanse yourself', () => ({cleansed: true})], leave];
                case 238: return [['Let the waters wash over you', () => grant(power('Rare'))], leave];
                default: return [leave];
            }
        }

        return {pick, offer, openingOffer, take, canCollect, equipGear, choose, crossroads, market, price, actions, event, rewardSlots, regionalEvents, pitchColorOffer};
    };
})();
