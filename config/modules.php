<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Module providers
    |--------------------------------------------------------------------------
    |
    | Module service providers registered by ModuleServiceProvider. Each one
    | registers its module auditor for `php artisan module:audit`.
    |
    */

    'providers' => [
        App\Modules\Pokedex\Providers\PokedexServiceProvider::class,
        App\Modules\TeamCoverage\Providers\TeamCoverageServiceProvider::class,
        App\Modules\Teams\Providers\TeamsServiceProvider::class,
        App\Modules\Draft\Providers\DraftServiceProvider::class,
        App\Modules\Matches\Providers\MatchesServiceProvider::class,
        App\Modules\Trade\Providers\TradeServiceProvider::class,
        App\Modules\Playoffs\Providers\PlayoffsServiceProvider::class,
        App\Modules\League\Providers\LeagueServiceProvider::class,
        App\Modules\Pokepaste\Providers\PokepasteServiceProvider::class,
        App\Modules\MatchPrep\Providers\MatchPrepServiceProvider::class,
        App\Modules\Stats\Providers\StatsServiceProvider::class,
    ],

];
