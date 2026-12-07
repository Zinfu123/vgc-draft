<?php

return [

    /*
    |--------------------------------------------------------------------------
    | V2 module migration
    |--------------------------------------------------------------------------
    |
    | providers: V2 module service providers (each registers its module auditor).
    |
    */

    'v2' => [
        'providers' => [
            App\Modules\V2\Pokedex\Providers\PokedexServiceProvider::class,
            App\Modules\V2\TeamCoverage\Providers\TeamCoverageServiceProvider::class,
            App\Modules\V2\Teams\Providers\TeamsServiceProvider::class,
            App\Modules\V2\Draft\Providers\DraftServiceProvider::class,
            App\Modules\V2\Matches\Providers\MatchesServiceProvider::class,
            App\Modules\V2\Trade\Providers\TradeServiceProvider::class,
            App\Modules\V2\Playoffs\Providers\PlayoffsServiceProvider::class,
            App\Modules\V2\League\Providers\LeagueServiceProvider::class,
            App\Modules\V2\Pokepaste\Providers\PokepasteServiceProvider::class,
            App\Modules\V2\MatchPrep\Providers\MatchPrepServiceProvider::class,
            App\Modules\V2\Stats\Providers\StatsServiceProvider::class,
        ],
    ],

];
