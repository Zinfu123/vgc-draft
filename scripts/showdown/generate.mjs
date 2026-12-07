/**
 * Generate per-version-group Pokemon data CSVs from Pokemon Showdown data.
 *
 * Source of truth for SV is the base @pkmn/dex Gen 9 data; Champions comes from
 * the @pkmn/mods `champions` mod. Output CSVs are keyed by our internal
 * pokedex.name so the PHP ingester can resolve them to pokedex.id.
 *
 * Usage:
 *   node scripts/showdown/generate.mjs                       # all non-frozen version groups
 *   node scripts/showdown/generate.mjs scarlet-violet
 *   node scripts/showdown/generate.mjs champions-reg-mc --mod-path=<extracted @pkmn/mods package dir>
 *
 * NOTE: `@pkmn/mods` ships a single `champions` dataset per release and it tracks
 * the *current* regulation (0.10.10 = Reg MA, 0.10.11 = Reg MB, 0.11.0 = Reg MC,
 * 0.11.2 = Reg MD). Each past regulation is frozen at the last release in which it
 * was current (`modVersion`). Frozen groups are skipped on a full run and can only
 * be regenerated from that pinned release, e.g.:
 *   npm pack @pkmn/mods@0.11.0 && tar -xzf pkmn-mods-0.11.0.tgz
 *   node scripts/showdown/generate.mjs champions-reg-mc --mod-path=package
 */
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';
import { Dex } from '@pkmn/dex';

const ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..');
const POKEDEX_CSV = path.join(ROOT, 'database/data/pokedex.csv');
const OUT_DIR = path.join(ROOT, 'database/data/showdown');

const REGULATIONS_JSON = path.join(ROOT, 'config/regulations.json');

/**
 * Load a @pkmn/mods mod from the installed package, or from an extracted
 * @pkmn/mods package directory when regenerating a frozen regulation.
 */
async function loadMod(modName, modPath) {
  const mod = modPath
    ? await import(pathToFileURL(path.resolve(modPath, `build/${modName}/index.mjs`)).href)
    : await import(`@pkmn/mods/${modName}`);

  return Dex.mod(modName, mod.default ?? mod);
}

/**
 * Build the mechanics JSON stored per Pokemon from a regulation's mechanics list.
 */
function mechanicsFor(names = []) {
  return {
    tera_capable: names.includes('tera'),
    mega: names.includes('mega'),
    z_move: names.includes('z_move'),
    dynamax: names.includes('dynamax'),
    gmax: names.includes('dynamax'),
  };
}

/**
 * Version group sources, read from config/regulations.json (the same list the
 * Laravel app uses), so a new regulation is a single JSON entry.
 */
const VERSION_GROUPS = JSON.parse(fs.readFileSync(REGULATIONS_JSON, 'utf8')).map((regulation) => ({
  slug: regulation.slug,
  gen: regulation.generation,
  frozen: Boolean(regulation.frozen),
  modVersion: regulation.modVersion ?? null,
  loadDex: regulation.mod ? (modPath) => loadMod(regulation.mod, modPath) : async () => Dex.forGen(regulation.generation),
  mechanics: mechanicsFor(regulation.mechanics),
}));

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

/**
 * Legal Showdown formes that are intentionally merged into an existing pokedex
 * row (cosmetic or gender variants) and must never become new pokedex rows.
 */
const MERGED_FORMES = new Set(['meowsticfmega', 'tatsugiridroopymega', 'tatsugiristretchymega']);

/**
 * True for a legal Mega/Primal forme that has no pokedex row yet but whose
 * base form does. These are emitted as `new:<name>` rows so the ingester can
 * create the pokedex row itself (no hand-written pokedex migration needed).
 */
function isNewBattleForme(species, matchedIds) {
  if (matchedIds.has(species.id) || MERGED_FORMES.has(species.id)) return false;
  if (!/(^|-)(Mega(-[XYZ])?|Primal)$/.test(species.forme ?? '')) return false;
  const base = toID(species.changesFrom ?? species.battleOnly ?? species.baseSpecies ?? '');
  return base !== '' && matchedIds.has(base);
}

function pokedexNameFor(species) {
  return species.name.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '');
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

/**
 * Seed a global-metadata Map from an existing committed CSV so a partial run
 * (e.g. only regenerating SV + the current regulation) never drops rows that
 * were contributed by a frozen regulation's prior run.
 */
function seedMetaFromCsv(target, file) {
  if (!fs.existsSync(file)) return;
  const rows = parseCsv(fs.readFileSync(file, 'utf8'));
  rows.shift(); // header
  for (const row of rows) {
    if (row.length === 0 || row[0] === '') continue;
    target.set(row[0], row);
  }
}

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

async function generateVersionGroup(config, pokedex, modPath) {
  const dex = await config.loadDex(modPath);
  const mechanicsJson = JSON.stringify(config.mechanics);

  const pokemonRows = [];
  const movesetRows = [];
  const abilityRows = [];

  let matched = 0;
  let skipped = 0;

  const candidates = [];
  const matchedIds = new Set();
  for (const row of pokedex) {
    const species = dex.species.get(showdownSpeciesId(row.name));

    if (!species || !species.exists || species.isNonstandard != null) {
      skipped++;
      continue;
    }
    matched++;
    matchedIds.add(species.id);
    candidates.push({ id: row.id, name: row.name, species });
  }

  const newSpeciesRows = [];
  for (const species of dex.species.all()) {
    if (!species.exists || species.isNonstandard != null || !isNewBattleForme(species, matchedIds)) continue;
    const name = pokedexNameFor(species);
    const types = species.types ?? [];
    newSpeciesRows.push([name, species.id, species.num, types[0] ?? 'Normal', types[1] ?? '-']);
    candidates.push({ id: `new:${name}`, name, species });
  }

  for (const { id, name, species } of candidates) {
    const row = { id, name };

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
  const newSpeciesFile = path.join(dir, 'new-species.csv');
  if (newSpeciesRows.length > 0) {
    writeCsv(newSpeciesFile, ['pokedex_name', 'showdown_species_id', 'nationaldex_number', 'type1', 'type2'], newSpeciesRows);
  } else if (fs.existsSync(newSpeciesFile)) {
    fs.unlinkSync(newSpeciesFile);
  }

  console.log(`[${config.slug}] species matched=${matched} new=${newSpeciesRows.length} skipped=${skipped} | moveset rows=${movesetRows.length} | items=${itemRows.length}`);
}

function packageVersion(modPath) {
  const pkg = JSON.parse(fs.readFileSync(path.resolve(modPath, 'package.json'), 'utf8'));
  return pkg.name === '@pkmn/mods' ? pkg.version : null;
}

async function main() {
  const args = process.argv.slice(2);
  const only = args.find((a) => !a.startsWith('--'));
  const modPath = args.find((a) => a.startsWith('--mod-path='))?.slice('--mod-path='.length) ?? null;

  let groups;
  if (only) {
    const target = VERSION_GROUPS.find((g) => g.slug === only);
    if (!target) {
      console.error(`Unknown version group: ${only}. Known: ${VERSION_GROUPS.map((g) => g.slug).join(', ')}`);
      process.exit(1);
    }
    if (target.frozen) {
      const pinned = modPath ? packageVersion(modPath) : null;
      if (pinned !== target.modVersion) {
        console.error(
          `Refusing to regenerate frozen version group [${only}] without its pinned source. `
          + `Pass --mod-path=<extracted @pkmn/mods@${target.modVersion} package dir>`
          + (modPath ? ` (got ${pinned ?? 'a non-@pkmn/mods package'}).` : '.'),
        );
        process.exit(1);
      }
    }
    groups = [target];
  } else {
    groups = VERSION_GROUPS.filter((g) => !g.frozen);
    const skipped = VERSION_GROUPS.filter((g) => g.frozen).map((g) => g.slug);
    if (skipped.length > 0) {
      console.log(`Skipping frozen version groups: ${skipped.join(', ')}`);
    }
  }

  const pokedex = readPokedex();
  console.log(`Loaded ${pokedex.length} pokedex rows.`);

  // Merge into existing global metadata so frozen regulations keep their rows.
  seedMetaFromCsv(moveMeta, path.join(OUT_DIR, 'moves.csv'));
  seedMetaFromCsv(abilityMeta, path.join(OUT_DIR, 'abilities.csv'));
  seedMetaFromCsv(itemMeta, path.join(OUT_DIR, 'items.csv'));

  for (const config of groups) {
    await generateVersionGroup(config, pokedex, modPath);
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
