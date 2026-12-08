<?php

return [

    'default_version_group_slug' => env('POKEMON_DEFAULT_VERSION_GROUP', 'scarlet-violet'),

    'default_league_generation' => (int) env('POKEMON_DEFAULT_LEAGUE_GENERATION', 9),

    'default_league_regulation' => env('POKEMON_DEFAULT_LEAGUE_REGULATION', 'scarlet-violet'),

    /*
    | Every game version / regulation the app knows, keyed by version group slug.
    | Source of truth is config/regulations.json, which scripts/showdown/generate.mjs
    | also reads. Adding a regulation = one entry there, then
    | `php artisan pokemon:setup-regulation <slug> --generate`.
    |
    | Fields: name, game (PokemonGame family), generation, mod (@pkmn/mods id or
    | null), modVersion + frozen (past regulations are pinned to the @pkmn/mods
    | release where they were current), mechanics (tera/mega/dynamax), sortOrder,
    | showdownFormatKey (usage-stats sync; null leaves the DB value alone) and
    | selectable (offered when creating a league).
    */
    'regulations' => collect(json_decode((string) file_get_contents(__DIR__.'/regulations.json'), true, flags: JSON_THROW_ON_ERROR))
        ->keyBy('slug')
        ->all(),

    /*
    | Directory (relative to the project root) of draft boards used for regulation
    | templates instead of the tiers below: one `<version-group-slug>.csv` with a
    | `pokemon,cost` row per draftable Pokémon (pokedex names, Megas included).
    | Currently Drafteon's public Champions boards.
    */
    'regulation_template_boards_path' => 'database/data/pool-templates/drafteon',

    /*
    | Starting costs for generated regulation pool templates
    | (`league:pokemon-template-from-regulation`). A Pokémon costs the highest
    | tier it reaches: by Showdown ladder usage % for the regulation, or by base
    | stat total (its strongest form, Megas included). Everything else costs
    | `minimum_cost`. Tiers are [threshold, cost] pairs, highest threshold first.
    */
    'regulation_template_costs' => [
        'usage_percent_tiers' => [
            [20.0, 18],
            [10.0, 15],
            [5.0, 12],
            [2.0, 9],
            [0.5, 6],
        ],
        'base_stat_total_tiers' => [
            [600, 8],
            [530, 5],
            [470, 3],
        ],
        'minimum_cost' => 1,
    ],

    /*
    | Directory (relative to the project root) holding the generated Showdown CSVs.
    | Produced by `npm run showdown:generate` and consumed by `pokemon:ingest-showdown`.
    */
    'showdown_data_path' => 'database/data/showdown',

    /*
    | Showdown data source per version group slug, derived from the registry above.
    | Slugs listed here are the ones `pokemon:ingest-showdown` knows how to load.
    */
    'version_group_sources' => collect(json_decode((string) file_get_contents(__DIR__.'/regulations.json'), true, flags: JSON_THROW_ON_ERROR))
        ->mapWithKeys(fn (array $regulation): array => [$regulation['slug'] => ['mod' => $regulation['mod'], 'gen' => $regulation['generation']]])
        ->all(),

];
