<?php

return [

    'default_version_group_slug' => env('POKEMON_DEFAULT_VERSION_GROUP', 'scarlet-violet'),

    'default_league_generation' => (int) env('POKEMON_DEFAULT_LEAGUE_GENERATION', 9),

    'default_league_game' => env('POKEMON_DEFAULT_LEAGUE_GAME', 'scarlet_violet'),

    /*
    | Starting costs for generated regulation pool templates
    | (`league:pokemon-template-from-regulation`). A Pokémon costs the highest
    | tier it reaches: by Showdown ladder usage % for the regulation, or by base
    | stat total (its strongest form, Megas included). Everything else costs
    | `minimum_cost`. Tiers are [threshold, cost] pairs, highest threshold first.
    */
    /*
    | Directory (relative to the project root) of draft boards used for regulation
    | templates instead of the tiers below: one `<version-group-slug>.csv` with a
    | `pokemon,cost` row per draftable Pokémon (pokedex names, Megas included).
    | Currently Drafteon's public Champions boards.
    */
    'regulation_template_boards_path' => 'database/data/pool-templates/drafteon',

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
    | Maps each version_group slug to its Showdown data source. `mod` is null for
    | base-generation data (Scarlet/Violet) or a @pkmn/mods mod id (e.g. champions).
    | Slugs listed here are the ones `pokemon:ingest-showdown` knows how to load.
    */
    'version_group_sources' => [
        'scarlet-violet' => ['mod' => null, 'gen' => 9],
        'champions-reg-ma' => ['mod' => 'champions', 'gen' => 9],
        'champions-reg-mb' => ['mod' => 'champions', 'gen' => 9],
        'champions-reg-mc' => ['mod' => 'champions', 'gen' => 9],
        'champions-reg-md' => ['mod' => 'champions', 'gen' => 9],
    ],

];
