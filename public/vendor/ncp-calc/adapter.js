/*
 * Adapter that runs the NCP VGC Damage Calculator engine (MIT, nerd-of-now et al.)
 * without its page UI. Loaded inside a hidden iframe by the match prep calculator;
 * the parent calls window.ncpCalculate(request).
 */
(function () {
    'use strict';

    function toId(text) {
        return String(text || '').toLowerCase().replace(/[^a-z0-9]/g, '');
    }

    var speciesIndex = null;
    var indexedGen = null;

    /** Maps Showdown-style ids (charizardmegay) and plain names to the engine's pokedex keys (Mega Charizard Y). */
    function buildSpeciesIndex() {
        speciesIndex = {};
        Object.keys(pokedex).forEach(function (key) {
            speciesIndex[toId(key)] = key;
            var mega = /^Mega (.+?)(?: ([XYZ]))?$/.exec(key);
            if (mega) {
                speciesIndex[toId(mega[1] + 'mega' + (mega[2] || ''))] = key;
            }
        });
        indexedGen = gen;
    }

    function setGeneration(genNum) {
        if (gen === genNum && pokedex) {
            return;
        }
        gen = genNum;
        STATS = STATS_GSC;
        typeChart = TYPE_CHART_SV;
        calculateAllMoves = CALCULATE_ALL_MOVES_SV;
        if (genNum === 10) {
            pokedex = POKEDEX_CHAMPIONS;
            moves = MOVES_CHAMPIONS;
            items = ITEMS_CHAMPIONS;
            abilities = ABILITIES_CHAMPIONS;
        } else {
            pokedex = POKEDEX_SV;
            moves = MOVES_SV;
            items = ITEMS_SV;
            abilities = ABILITIES_SV;
        }
    }

    function resolveSpecies(candidates) {
        if (indexedGen !== gen) {
            buildSpeciesIndex();
        }
        for (var i = 0; i < candidates.length; i++) {
            var key = speciesIndex[toId(candidates[i])];
            if (key) {
                return key;
            }
        }

        return null;
    }

    function resolveMove(name) {
        if (moves[name]) {
            return name;
        }
        var id = toId(name);
        var keys = Object.keys(moves);
        for (var i = 0; i < keys.length; i++) {
            if (toId(keys[i]) === id) {
                return keys[i];
            }
        }

        return null;
    }

    function natureMultiplier(nature, stat) {
        var mods = NATURES[nature] || ['', ''];
        if (mods[0] === mods[1]) {
            return 1;
        }

        return mods[0] === stat ? 1.1 : mods[1] === stat ? 0.9 : 1;
    }

    /** Level 50 stats: Stat Points for Champions (gen 10), EVs/IVs otherwise. */
    function computeStats(species, set) {
        var base = species.bs;
        var raw = {};
        var hp;
        if (gen === 10) {
            hp = base.hp === 1 ? 1 : Math.floor((base.hp * 2 + 31) * 50 / 100) + 60 + (set.invest.hp || 0);
            STATS.forEach(function (s) {
                raw[s] = Math.floor((Math.floor((base[s] * 2 + 31) * 50 / 100) + 5 + (set.invest[s] || 0)) * natureMultiplier(set.nature, s));
            });
        } else {
            var ev = function (s) { return Math.floor((set.invest[s] || 0) / 4); };
            hp = base.hp === 1 ? 1 : Math.floor((base.hp * 2 + 31 + ev('hp')) * 50 / 100) + 60;
            STATS.forEach(function (s) {
                raw[s] = Math.floor((Math.floor((base[s] * 2 + 31 + ev(s)) * 50 / 100) + 5) * natureMultiplier(set.nature, s));
            });
        }

        return { hp: hp, raw: raw };
    }

    function buildMove(moveName, opts) {
        var key = moveName ? resolveMove(moveName) : null;
        var details = key ? moves[key] : moves['(No Move)'];
        var name = key || '(No Move)';

        return $.extend({}, details, {
            name: name,
            bp: ~~details.bp,
            type: details.type,
            category: details.category,
            isCrit: !!opts.crit,
            isZ: false,
            hits: details.hitRange ? (details.hitRange.length === 2 ? details.hitRange[1] : details.hitRange) : 1,
            isDouble: 0,
            combinePledge: 0,
            timesAffected: 0,
            usedOppMoveIndex: 0,
            getsStellarBoost: false,
            isPlusMove: false,
        });
    }

    function buildPokemon(set, moveName, opts) {
        var name = resolveSpecies(set.species);
        if (!name) {
            throw new Error('The calculator does not know ' + set.species[set.species.length - 1] + ' in this format.');
        }
        var species = pokedex[name];
        var stats = computeStats(species, set);
        var poke = {
            name: name,
            type1: species.t1,
            type2: species.t2 || '',
            tera_type: set.tera || species.t1,
            isTerastalize: !!set.tera,
            level: 50,
            maxHP: stats.hp,
            curHP: stats.hp,
            HPraw: stats.hp,
            HPSPs: gen === 10 ? set.invest.hp || 0 : 0,
            HPEVs: gen === 10 ? 0 : set.invest.hp || 0,
            HPIVs: 31,
            isDynamax: false,
            gmax_factor: false,
            rawStats: stats.raw,
            boosts: {},
            stats: {},
            sps: {},
            evs: {},
            ivs: {},
            nature: set.nature || 'Hardy',
            ability: set.ability || species.ab || '',
            abilityOn: true,
            supremeOverlord: 0,
            rivalryGender: '',
            highestStat: -1,
            item: set.item || '',
            status: 'Healthy',
            toxicCounter: 0,
            glaiveRushMod: false,
            weight: species.w || 0,
            canEvolve: !!species.canEvolve,
            isTransformed: false,
            hasType: setHasTypeFunc,
        };
        STATS.forEach(function (s) {
            poke.boosts[s] = (set.boosts && set.boosts[s]) || 0;
            poke.sps[s] = gen === 10 ? set.invest[s] || 0 : 0;
            poke.evs[s] = gen === 10 ? 0 : set.invest[s] || 0;
            poke.ivs[s] = 31;
        });
        poke.moves = [buildMove(moveName, opts), buildMove(null, opts), buildMove(null, opts), buildMove(null, opts)];

        return poke;
    }

    function buildField(f) {
        var pair = function (v) { return [!!v, !!v]; };
        // Index 0 is the attacker's side (p1), index 1 the defender's (p2), as in the calculator's own Field.
        var sides = {
            // A "screen" covers both: only the one matching the move's category applies.
            isReflect: [false, !!(f.reflect || f.screen)],
            isLightScreen: [false, !!(f.lightScreen || f.screen)],
            isAuroraVeil: [false, !!f.auroraVeil],
            isFriendGuard: [false, !!f.friendGuard],
            // Helping Hand and the other "affects attacks against the opposite side" flags are read from the target's index.
            isHelpingHand: [false, !!f.helpingHand],
            isTailwind: [!!f.tailwind, false],
        };
        var no = [false, false];

        return {
            getNeutralGas: function () { return false; },
            getTailwind: function (i) { return sides.isTailwind[i]; },
            getWeather: function () { return f.weather || ''; },
            getTerrain: function () { return f.terrain || ''; },
            getSwamp: function () { return false; },
            clearWeather: function () { f.weather = ''; },
            clearTerrain: function () { f.terrain = ''; },
            getSide: function (i) {
                return new Side(f.doubles === false ? 'Singles' : 'Doubles', f.terrain || '', f.weather || '', false, false, 0,
                    sides.isReflect[i], sides.isLightScreen[i], false, sides.isHelpingHand[i], sides.isFriendGuard[i], false, false, false, false,
                    false, false, false, false, sides.isTailwind[i], false, sides.isAuroraVeil[i], false, false, false, false, false,
                    false, false, false, false, false, false, false, f.singleTarget ? !!f.singleTarget : false);
            },
        };
    }

    /**
     * @param {{gen: number, attacker: object, defender: object, move: string, field: object}} request
     * attacker/defender: {species: string[] (candidates), nature, ability, item, tera, invest: {hp, at, df, sa, sd, sp}, boosts}
     */
    window.ncpCalculate = function (request) {
        setGeneration(request.gen === 10 ? 10 : 9);
        request.attacker.invest = request.attacker.invest || {};
        request.defender.invest = request.defender.invest || {};
        var opts = { crit: !!(request.field && request.field.crit) };
        var p1 = buildPokemon(request.attacker, request.move, opts);
        var p2 = buildPokemon(request.defender, null, opts);
        var field = buildField(request.field || {});
        var results = calculateAllMoves(p1, p2, field);
        var result = results[0][0];
        var move = p1.moves[0];
        var minMax = calcMinMaxDamage(result.damage, move.hits);
        var minPercent = Math.floor(minMax[0] * 1000 / p2.maxHP) / 10;
        var maxPercent = Math.floor(minMax[1] * 1000 / p2.maxHP) / 10;
        var koText = getKOChanceText(result.damage, move, p2, field.getSide(1), p1.ability === 'Bad Dreams', p1.item === '');
        var damageText = minMax[0] === minMax[1] ? minMax[0] + ' (' + maxPercent + '%)' : minMax[0] + '-' + minMax[1] + ' (' + minPercent + ' - ' + maxPercent + '%)';
        var text = result.description + ': ' + damageText + (koText ? ' -- ' + String(koText).replace(/<[^>]*>/g, '') : '');

        return {
            text: text,
            minPercent: minPercent,
            maxPercent: maxPercent,
            attackerName: p1.name,
            defenderName: p2.name,
            category: move.category,
        };
    };

    /** Lists the engine's items and abilities for a format, for the form selects. */
    window.ncpLists = function (genNum) {
        setGeneration(genNum === 10 ? 10 : 9);

        return {
            items: items.slice().filter(Boolean).sort(),
            abilities: abilities.slice().filter(Boolean).sort(),
        };
    };

    window.ncpReady = true;
})();
