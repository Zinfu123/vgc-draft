<?php

return [

    /*
    |--------------------------------------------------------------------------
    | V2 module migration
    |--------------------------------------------------------------------------
    |
    | enabled: module folder names under app/Modules/V2/ with a routes.php file.
    | preview_nav: show /v2 preview links in the app shell (local/staging).
    |
    */

    'v2' => [
        'enabled' => [
            'Pokedex',
            'TeamCoverage',
            'Teams',
            'Draft',
            'Matches',
            'Trade',
            'Playoffs',
            'League',
            'Pokepaste',
            'MatchPrep',
            'Dashboard',
            'Calendar',
            'Stats',
        ],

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

        'preview_nav' => env('V2_PREVIEW_NAV', null),

        'preview_routes' => [
            'Pokedex' => '/pokedex',
            'TeamCoverage' => '/team-coverage',
            'Teams' => '/teams',
            'Draft' => '/draft',
            'Matches' => '/match',
            'Trade' => '/leagues/1/trades',
            'Playoffs' => '/leagues/1/admin/playoffs',
            'League' => '/leagues/1',
            'MatchPrep' => '/match-prep',
            'Dashboard' => '/dashboard',
            'Calendar' => '/calendar',
            'Stats' => '/usage-stats',
        ],
    ],

];
