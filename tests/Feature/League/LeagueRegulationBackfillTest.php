<?php

use App\Modules\League\Models\League;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

it('backfills leagues.regulation from the legacy pokemon_game values', function () {
    $migration = require database_path('migrations/2026_12_07_220354_add_regulation_to_leagues_table.php');
    $migration->down();

    $owner = \App\Models\User::factory()->create();
    $ids = [];
    foreach (['scarlet_violet', 'champions', 'champions_reg_mb', 'champions_reg_mc', 'champions_reg_md'] as $game) {
        $ids[$game] = DB::table('leagues')->insertGetId([
            'name' => "League {$game}",
            'league_owner' => $owner->id,
            'pokemon_game' => $game,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    $migration->up();

    expect(Schema::hasColumn('leagues', 'regulation'))->toBeTrue();

    expect(DB::table('leagues')->find($ids['champions_reg_mc']))
        ->regulation->toBe('champions-reg-mc')
        ->pokemon_game->toBe('champions')
        ->and(DB::table('leagues')->find($ids['champions'])->regulation)->toBe('champions-reg-ma')
        ->and(DB::table('leagues')->find($ids['champions_reg_md'])->regulation)->toBe('champions-reg-md')
        ->and(DB::table('leagues')->find($ids['scarlet_violet'])->regulation)->toBe('scarlet-violet')
        ->and(League::query()->find($ids['champions_reg_mb'])->versionGroup()?->slug)->toBe('champions-reg-mb');
});
