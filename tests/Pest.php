<?php

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind a different classes or traits.
|
*/

pest()->extend(Tests\TestCase::class)
 // ->use(Illuminate\Foundation\Testing\RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

/**
 * Seed Showdown-sourced version-group data for a species:
 * pokemon_version_data plus optional pokemon_version_abilities / pokemon_version_moves rows
 * (and the backing moves / abilities metadata rows).
 *
 * @param  array<string, mixed>  $versionDataOverrides
 * @param  array<int, array{slug: string, name?: string, slot?: int, is_hidden?: bool}>  $abilities
 * @param  array<int, string|array{slug: string, name?: string, type_slug?: string, damage_class?: string, power?: int|null, accuracy?: int|null}>  $moves
 */
function seedShowdownVersionData(int $pokedexId, int $versionGroupId, array $versionDataOverrides = [], array $abilities = [], array $moves = []): void
{
    \App\Modules\Pokedex\Models\PokemonVersionData::factory()->create(array_merge([
        'pokedex_id' => $pokedexId,
        'version_group_id' => $versionGroupId,
    ], $versionDataOverrides));

    foreach (array_values($abilities) as $i => $ability) {
        $slug = $ability['slug'];
        \App\Modules\Pokedex\Models\Ability::query()->firstOrCreate(['slug' => $slug], [
            'name' => $ability['name'] ?? \Illuminate\Support\Str::title($slug),
            'num' => 0,
            'short_effect' => null,
            'effect' => null,
            'gen' => 9,
        ]);

        \Illuminate\Support\Facades\DB::table('pokemon_version_abilities')->insert([
            'pokedex_id' => $pokedexId,
            'version_group_id' => $versionGroupId,
            'ability_slug' => $slug,
            'ability_name' => $ability['name'] ?? $slug,
            'slot' => $ability['slot'] ?? ($i + 1),
            'is_hidden' => $ability['is_hidden'] ?? false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    foreach ($moves as $move) {
        $move = is_array($move) ? $move : ['slug' => $move];
        $slug = $move['slug'];

        \App\Modules\Pokedex\Models\Move::query()->firstOrCreate(['slug' => $slug], [
            'name' => $move['name'] ?? \Illuminate\Support\Str::title(str_replace('-', ' ', $slug)),
            'num' => 0,
            'type_slug' => $move['type_slug'] ?? 'normal',
            'damage_class' => $move['damage_class'] ?? 'physical',
            'power' => $move['power'] ?? null,
            'accuracy' => $move['accuracy'] ?? null,
            'short_effect' => null,
            'gen' => 9,
        ]);

        \Illuminate\Support\Facades\DB::table('pokemon_version_moves')->insert([
            'pokedex_id' => $pokedexId,
            'version_group_id' => $versionGroupId,
            'move_slug' => $slug,
        ]);
    }
}

function createLeagueForDiscordTests(): array
{
    $owner = \App\Models\User::factory()->create();

    $league = \App\Modules\League\Models\League::create([
        'name' => 'Discord League',
        'status' => \App\Modules\League\Enums\LeagueStatus::RegularSeason->value,
        'league_owner' => $owner->id,
        'discord_webhook_url' => 'https://discord.com/api/webhooks/test/token',
    ]);

    \App\Modules\Draft\Models\DraftConfig::create([
        'league_id' => $league->id,
        'draft_date' => now()->addDay(),
        'draft_points' => 80,
        'ban_enabled' => false,
    ]);

    \App\Modules\Matches\Models\MatchConfig::create([
        'league_id' => $league->id,
        'enforce_round_count' => false,
    ]);

    $user1 = \App\Models\User::factory()->create();
    $user2 = \App\Models\User::factory()->create();

    $team1 = \App\Modules\Teams\Models\Team::create([
        'name' => 'Team Rocket',
        'league_id' => $league->id,
        'user_id' => $user1->id,
        'admin_flag' => 1,
        'pick_position' => 1,
        'seed' => 1,
        'draft_points' => 80,
        'victory_points' => 0,
        'set_wins' => 0,
        'set_losses' => 0,
        'game_wins' => 0,
        'game_losses' => 0,
    ]);

    $team2 = \App\Modules\Teams\Models\Team::create([
        'name' => 'Team Aqua',
        'league_id' => $league->id,
        'user_id' => $user2->id,
        'admin_flag' => 0,
        'pick_position' => 2,
        'seed' => 2,
        'draft_points' => 80,
        'victory_points' => 0,
        'set_wins' => 0,
        'set_losses' => 0,
        'game_wins' => 0,
        'game_losses' => 0,
    ]);

    return [$owner, $league, $team1, $team2, $user1, $user2];
}
