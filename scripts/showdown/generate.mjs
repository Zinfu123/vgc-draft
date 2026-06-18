/**
 * Generate per-version-group Pokemon data CSVs from Pokemon Showdown data.
 *
 * Source of truth for SV is the base @pkmn/dex Gen 9 data; Champions comes from
 * the @pkmn/mods `champions` mod. Output CSVs are keyed by our internal
 * pokedex.name so the PHP ingester can resolve them to pokedex.id.
 *
 * Usage:
 *   node scripts/showdown/generate.mjs            # all configured version groups
 *   node scripts/showdown/generate.mjs scarlet-violet
 */
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { Dex } from '@pkmn/dex';

const ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..');
const POKEDEX_CSV = path.join(ROOT, 'database/data/pokedex.csv');
const OUT_DIR = path.join(ROOT, 'database/data/showdown');

/**
 * Version group sources. `mechanics` mirrors the old per-version defaults.
 */
const VERSION_GROUPS = [
  {
    slug: 'scarlet-violet',
    gen: 9,
    loadDex: async () => Dex,
    mechanics: { tera_capable: true, mega: false, z_move: false, dynamax: false, gmax: false },
  },
  {
    slug: 'champions-reg-ma',
    gen: 9,
    loadDex: async () => {
      const mod = await import('@pkmn/mods/champions');
      return Dex.mod('champions', mod.default ?? mod);
    },
    mechanics: { tera_capable: false, mega: true, z_move: false, dynamax: false, gmax: false },
  },
];

/**
 * Our pokedex.name -> Showdown species id overrides (where toID() is insufficient).
 * Ported from ShowdownFormatHelper / PokeApiPokemonGameDataImporter alias maps.
 */
const SPECIES_ID_OVERRIDES = {
  'tauros-paldea': 'taurospaldeacombat',
  'tauros-paldea-fire': 'taurospaldeablaze',
  'tauros-paldea-water': 'taurospaldeaaqua',
};

function toID(s) {
  return ('' + s).toLowerCase().replace(/[^a-z0-9]+/g, '');
}

function showdownSpeciesId(pokedexName) {
  return SPECIES_ID_OVERRIDES[pokedexName] ?? toID(pokedexName);
}

function parseCsv(text) {
  const rows = [];
  const lines = text.split(/\r?\n/);
  for (const line of lines) {
    if (line === '') continue;
    const fields = [];
    let cur = '';
    let inQuotes = false;
    for (let i = 0; i < line.length; i++) {
      const ch = line[i];
      if (inQuotes) {
        if (ch === '"' && line[i + 1] === '"') { cur += '"'; i++; }
        else if (ch === '"') { inQuotes = false; }
        else { cur += ch; }
      } else if (ch === '"') { inQuotes = true; }
      else if (ch === ',') { fields.push(cur); cur = ''; }
      else { cur += ch; }
    }
    fields.push(cur);
    rows.push(fields);
  }
  return rows;
}

function csvField(value) {
  if (value === null || value === undefined) return '';
  const s = String(value);
  if (/[",\n]/.test(s)) {
    return '"' + s.replace(/"/g, '""') + '"';
  }
  return s;
}

function writeCsv(file, header, rows) {
  fs.mkdirSync(path.dirname(file), { recursive: true });
  const lines = [header.join(',')];
  for (const row of rows) {
    lines.push(row.map(csvField).join(','));
  }
  fs.writeFileSync(file, lines.join('\n') + '\n');
}

function readPokedex() {
  const rows = parseCsv(fs.readFileSync(POKEDEX_CSV, 'utf8'));
  const header = rows.shift();
  const idx = Object.fromEntries(header.map((h, i) => [h, i]));
  return rows.map((r) => ({
    id: r[idx.id],
    name: r[idx.name],
    nationaldex_id: r[idx.nationaldex_id],
  }));
}

function normalizeAccuracy(acc) {
  return acc === true ? '' : acc;
}

function normalizePower(bp) {
  return bp && bp > 0 ? bp : '';
}

/**
 * Distinct set of move slugs the species can have in this gen, walking the
 * pre-evolution chain (egg moves live on the base form) and falling back to
 * baseSpecies for formes/megas that carry no learnset of their own.
 */
async function accessibleMoves(dex, species, gen) {
  const out = new Set();
  const genPrefix = String(gen);
  const seen = new Set();

  const startIds = [species.id];
  if (species.baseSpecies && toID(species.baseSpecies) !== species.id) {
    startIds.push(toID(species.baseSpecies));
  }

  for (const startId of startIds) {
    let cur = dex.species.get(startId);
    while (cur && cur.exists && !seen.has(cur.id)) {
      seen.add(cur.id);
      const ls = await dex.learnsets.get(cur.id);
      const learnset = ls?.learnset ?? {};
      for (const moveId of Object.keys(learnset)) {
        const codes = learnset[moveId] ?? [];
        if (codes.some((c) => c.startsWith(genPrefix))) {
          out.add(moveId);
        }
      }
      cur = cur.prevo ? dex.species.get(toID(cur.prevo)) : null;
    }
  }

  return out;
}

function abilitySlots(species) {
  const slots = [];
  const a = species.abilities ?? {};
  if (a['0']) slots.push({ slug: toID(a['0']), name: toID(a['0']), slot: 1, is_hidden: 0 });
  if (a['1']) slots.push({ slug: toID(a['1']), name: toID(a['1']), slot: 2, is_hidden: 0 });
  if (a['H']) slots.push({ slug: toID(a['H']), name: toID(a['H']), slot: 3, is_hidden: 1 });
  return slots;
}

const moveMeta = new Map();
const abilityMeta = new Map();
const itemMeta = new Map();

function recordMoveMeta(dex, moveId) {
  const m = dex.moves.get(moveId);
  if (!m || !m.exists) return;
  moveMeta.set(m.id, [
    m.id,
    m.name,
    m.num ?? '',
    toID(m.type),
    (m.category ?? 'Status').toLowerCase(),
    normalizePower(m.basePower),
    normalizeAccuracy(m.accuracy),
    m.shortDesc ?? m.desc ?? '',
    m.gen ?? '',
  ]);
}

function recordAbilityMeta(dex, abilitySlug) {
  const ab = dex.abilities.get(abilitySlug);
  if (!ab || !ab.exists) return;
  abilityMeta.set(ab.id, [
    ab.id,
    ab.name,
    ab.num ?? '',
    ab.shortDesc ?? '',
    ab.desc ?? '',
    ab.gen ?? '',
  ]);
}

function collectItems(dex) {
  const list = [];
  for (const item of dex.items.all()) {
    if (!item.exists) continue;
    if (item.isNonstandard != null) continue;
    if (item.isPokeball) continue;
    itemMeta.set(item.id, [
      item.id,
      item.name,
      item.num ?? '',
      item.shortDesc ?? item.desc ?? '',
      '',
      item.isBerry ? 1 : 0,
      item.gen ?? '',
    ]);
    list.push([item.id, item.name, '', '', '']);
  }
  return list;
}

async function generateVersionGroup(config, pokedex) {
  const dex = await config.loadDex();
  const mechanicsJson = JSON.stringify(config.mechanics);

  const pokemonRows = [];
  const movesetRows = [];
  const abilityRows = [];

  let matched = 0;
  let skipped = 0;

  for (const row of pokedex) {
    const sid = showdownSpeciesId(row.name);
    const species = dex.species.get(sid);

    if (!species || !species.exists || species.isNonstandard != null) {
      skipped++;
      continue;
    }
    matched++;

    const bs = species.baseStats;
    const types = species.types ?? [];
    const slots = abilitySlots(species);
    const primary = slots.find((s) => s.slot === 1);
    const secondary = slots.find((s) => s.slot === 2);
    const hidden = slots.find((s) => s.slot === 3);

    pokemonRows.push([
      row.id,
      row.name,
      species.id,
      bs.hp, bs.atk, bs.def, bs.spa, bs.spd, bs.spe,
      types[0] ?? 'Normal',
      types[1] ?? '',
      primary?.slug ?? '',
      secondary?.slug ?? '',
      hidden?.slug ?? '',
      mechanicsJson,
    ]);

    for (const s of slots) {
      abilityRows.push([row.id, s.slug, s.name, s.slot, s.is_hidden]);
      recordAbilityMeta(dex, s.slug);
    }

    const moves = await accessibleMoves(dex, species, config.gen);
    for (const moveId of [...moves].sort()) {
      movesetRows.push([row.id, moveId]);
      recordMoveMeta(dex, moveId);
    }
  }

  const itemRows = collectItems(dex);

  const dir = path.join(OUT_DIR, config.slug);
  writeCsv(
    path.join(dir, 'pokemon.csv'),
    ['pokedex_id', 'pokedex_name', 'showdown_species_id', 'hp', 'atk', 'def', 'spa', 'spd', 'spe', 'type1', 'type2', 'ability_primary_slug', 'ability_secondary_slug', 'ability_hidden_slug', 'mechanics'],
    pokemonRows,
  );
  writeCsv(path.join(dir, 'movesets.csv'), ['pokedex_id', 'move_slug'], movesetRows);
  writeCsv(path.join(dir, 'abilities.csv'), ['pokedex_id', 'ability_slug', 'ability_name', 'slot', 'is_hidden'], abilityRows);
  writeCsv(path.join(dir, 'items.csv'), ['item_slug', 'name', 'display_name_en', 'cost', 'sprite_url'], itemRows);

  console.log(`[${config.slug}] species matched=${matched} skipped=${skipped} | moveset rows=${movesetRows.length} | items=${itemRows.length}`);
}

async function main() {
  const only = process.argv[2];
  const groups = only ? VERSION_GROUPS.filter((g) => g.slug === only) : VERSION_GROUPS;
  if (groups.length === 0) {
    console.error(`Unknown version group: ${only}. Known: ${VERSION_GROUPS.map((g) => g.slug).join(', ')}`);
    process.exit(1);
  }

  const pokedex = readPokedex();
  console.log(`Loaded ${pokedex.length} pokedex rows.`);

  for (const config of groups) {
    await generateVersionGroup(config, pokedex);
  }

  writeCsv(
    path.join(OUT_DIR, 'moves.csv'),
    ['slug', 'name', 'num', 'type_slug', 'damage_class', 'power', 'accuracy', 'short_effect', 'gen'],
    [...moveMeta.values()].sort((a, b) => a[0].localeCompare(b[0])),
  );
  writeCsv(
    path.join(OUT_DIR, 'abilities.csv'),
    ['slug', 'name', 'num', 'short_effect', 'effect', 'gen'],
    [...abilityMeta.values()].sort((a, b) => a[0].localeCompare(b[0])),
  );
  writeCsv(
    path.join(OUT_DIR, 'items.csv'),
    ['slug', 'name', 'num', 'short_effect', 'sprite_url', 'is_berry', 'gen'],
    [...itemMeta.values()].sort((a, b) => a[0].localeCompare(b[0])),
  );

  console.log(`Global metadata: moves=${moveMeta.size} abilities=${abilityMeta.size} items=${itemMeta.size}`);
  console.log(`Output written to ${path.relative(ROOT, OUT_DIR)}/`);
}

await main();
