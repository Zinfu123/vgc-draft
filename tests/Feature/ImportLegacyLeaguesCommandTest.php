<?php

use App\Models\User;
use App\Modules\League\Enums\LeagueStatus;
use App\Modules\League\Models\League;
use App\Modules\League\Services\LegacyLeagueImportService;
use App\Modules\Teams\Models\Team;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    // Migrations already seed some pokedex rows; add whatever the legacy data needs on top.
    $handle = fopen(base_path('database/data/legacy-leagues/pokedex.csv'), 'r');
    $rows = [];
    while (($row = fgetcsv($handle, 0, ',', '"', '')) !== false) {
        $rows[] = [
            'id' => (int) $row[0],
            'nationaldex_id' => (float) $row[1],
            'name' => $row[2],
            'type1' => $row[3],
            'type2' => $row[4] !== '' ? $row[4] : null,
            'created_at' => now(),
            'updated_at' => now(),
        ];
    }
    fclose($handle);

    foreach (array_chunk($rows, 200) as $chunk) {
        DB::table('pokedex')->insertOrIgnore($chunk);
    }
});

it('prints a plan without writing on a dry run', function () {
    $this->artisan('league:import-legacy')
        ->expectsOutputToContain('VGC Draft League 1')
        ->expectsOutputToContain("Lugia's Loogie League")
        ->expectsOutputToContain('Dry run')
        ->assertSuccessful();

    expect(DB::table('leagues')->count())->toBe(0)
        ->and(DB::table('users')->count())->toBe(0);
});

it('imports both prototype leagues as completed leagues with standings, sets and playoffs', function () {
    Notification::fake();
    $h2obama = User::factory()->create(['name' => 'H2obama']);

    $this->artisan('league:import-legacy', ['--commit' => true])->assertSuccessful();

    Notification::assertNothingSent();

    $leagueOne = League::query()->where('name', 'VGC Draft League 1')->firstOrFail();
    $leagueTwo = League::query()->where('name', "Lugia's Loogie League")->firstOrFail();

    expect($leagueOne->status)->toBe(LeagueStatus::Completed)
        ->and($leagueOne->winner)->toBe($h2obama->id)
        ->and($leagueOne->discord_webhook_url)->toBeNull()
        ->and(Team::query()->where('league_id', $leagueOne->id)->count())->toBe(10)
        ->and(Team::query()->where('league_id', $leagueTwo->id)->count())->toBe(13);

    $h2obamaTeam = Team::query()->where('league_id', $leagueOne->id)->where('user_id', $h2obama->id)->firstOrFail();
    expect($h2obamaTeam->set_wins)->toBe(9)
        ->and($h2obamaTeam->set_losses)->toBe(0)
        ->and($h2obamaTeam->victory_points)->toBe(25)
        ->and($h2obamaTeam->medal_placement)->toBe(1)
        ->and($h2obamaTeam->pokemon()->count())->toBe(10);

    $leagueTwoChampion = User::query()->find($leagueTwo->winner);
    expect($leagueTwoChampion->name)->toBe('Urshifu Picker')
        ->and($leagueTwoChampion->email)->toEndWith('@'.LegacyLeagueImportService::PLACEHOLDER_EMAIL_DOMAIN);

    expect(DB::table('sets')->where('league_id', $leagueOne->id)->whereNull('playoff_match_id')->count())->toBe(44)
        ->and(DB::table('sets')->where('league_id', $leagueOne->id)->whereNotNull('playoff_match_id')->count())->toBe(4)
        ->and(DB::table('sets')->where('league_id', $leagueTwo->id)->whereNotNull('playoff_match_id')->count())->toBe(5)
        ->and(DB::table('sets')->where('status', '!=', 0)->count())->toBe(0)
        ->and(DB::table('set_game_results')->count())->toBeGreaterThan(200);

    // Prototype rows with blank timestamps fall back to the league's own dates (Postgres rejects '').
    foreach (['league_pokemon', 'sets', 'set_game_results', 'teams'] as $table) {
        expect(DB::table($table)->where(fn ($q) => $q->whereNull('created_at')->orWhere('created_at', ''))->count())->toBe(0, $table);
    }

    expect(DB::table('draft_config')->where('league_id', $leagueOne->id)->value('draft_points'))->toBe(110)
        ->and(DB::table('draft_config')->where('league_id', $leagueTwo->id)->value('draft_points'))->toBe(80);

    $droppedTeam = Team::query()->where('league_id', $leagueTwo->id)->whereNotNull('dropped_at')->with('user')->sole();
    expect($droppedTeam->user->name)->toBe('MachoPunk');

    // Coaches who played both leagues share one placeholder account.
    expect(User::query()->where('name', 'Urshifu Picker')->count())->toBe(1);
});

it('does not import the same league twice', function () {
    $this->artisan('league:import-legacy', ['--commit' => true])->assertSuccessful();
    $this->artisan('league:import-legacy', ['--commit' => true])
        ->expectsOutputToContain('already exists')
        ->assertSuccessful();

    expect(DB::table('leagues')->count())->toBe(2)
        ->and(User::query()->where('name', 'Kung')->count())->toBe(1);
});

it('pins coaches to accounts given with --user-map', function () {
    $zinfu = User::factory()->create(['name' => 'Someone Else']);

    $this->artisan('league:import-legacy', ['--league' => [1], '--user-map' => ['1:'.$zinfu->id], '--commit' => true])
        ->assertSuccessful();

    expect(League::query()->sole()->league_owner)->toBe($zinfu->id);
});

it('merges a placeholder coach into a real account', function () {
    $this->artisan('league:import-legacy', ['--commit' => true])->assertSuccessful();

    $placeholder = User::query()->where('name', 'Urshifu Picker')->sole();
    $real = User::factory()->create(['name' => 'Urshifu']);

    $this->artisan('user:merge-legacy', ['placeholder' => $placeholder->id, 'user' => $real->id, '--commit' => true])
        ->assertSuccessful();

    expect(User::query()->find($placeholder->id))->toBeNull()
        ->and(Team::query()->where('user_id', $real->id)->count())->toBe(2)
        ->and(League::query()->where('winner', $real->id)->count())->toBe(1);
});

it('refuses to merge an account that is not a placeholder', function () {
    $first = User::factory()->create();
    $second = User::factory()->create();

    $this->artisan('user:merge-legacy', ['placeholder' => $first->id, 'user' => $second->id, '--commit' => true])
        ->assertFailed();

    expect(User::query()->find($first->id))->not->toBeNull();
});
