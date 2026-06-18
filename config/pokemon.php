<?php

return [

    'default_version_group_slug' => env('POKEMON_DEFAULT_VERSION_GROUP', 'scarlet-violet'),

    'default_league_generation' => (int) env('POKEMON_DEFAULT_LEAGUE_GENERATION', 9),

    'default_league_game' => env('POKEMON_DEFAULT_LEAGUE_GAME', 'scarlet_violet'),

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
    ],

];
