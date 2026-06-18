<?php

use App\Modules\Pokedex\Models\Ability;
use App\Modules\Pokedex\Models\Item;
use App\Modules\Pokedex\Models\Move;
use App\Modules\Pokedex\Models\Pokedex;
use App\Modules\Pokedex\Models\VersionGroup;
use App\Modules\Pokedex\Services\PokedexFilterService;
use App\Modules\Pokedex\Services\PokedexPagesService;
use App\Modules\Pokedex\Services\PokemonVersionReader;
use Illuminate\Support\Facades\DB;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    config(['pokemon.use_showdown_tables' => true]);
});

function seedShowdownSpecies(string $name, int $nationaldexId): array
{
    $versionGroup = VersionGroup::query()->where('slug', 'scarlet-violet')->firstOrFail();

    $pokedex = Pokedex::query()->create([
        'nationaldex_id' => $nationaldexId,
        'name' => $name,
        'type1' => 'Grass',
        'type2' => 'Poison',
        'sprite_url' => null,
    ]);

    Move::query()->updateOrCreate(['slug' => 'sludgebomb'], [
        'name' => 'Sludge Bomb',
        'num' => 188,
        'type_slug' => 'poison',
        'damage_class' => 'special',
        'power' => 90,
        'accuracy' => 100,
        'short_effect' => '30% chance to poison the target.',
        'gen' => 1,
    ]);

    Ability::query()->updateOrCreate(['slug' => 'overgrow'], [
        'name' => 'Overgrow',
        'num' => 65,
        'short_effect' => 'Boosts Grass moves at low HP.',
        'effect' => 'When this Pokemon has 1/3 or less of its HP remaining...',
        'gen' => 3,
    ]);

    DB::table('pokemon_version_data')->insert([
        'pokedex_id' => $pokedex->id,
        'version_group_id' => $versionGroup->id,
        'showdown_species_id' => str_replace('-', '', $name),
        'hp' => 80, 'atk' => 82, 'def' => 83, 'spa' => 100, 'spd' => 100, 'spe' => 80,
        'type1' => 'Grass', 'type2' => 'Poison',
        'ability_primary_slug' => 'overgrow',
        'ability_secondary_slug' => null,
        'ability_hidden_slug' => null,
        'mechanics' => json_encode(['tera_capable' => true, 'mega' => false]),
        'created_at' => now(), 'updated_at' => now(),
    ]);

    DB::table('pokemon_version_moves')->insert([
        'pokedex_id' => $pokedex->id,
        'version_group_id' => $versionGroup->id,
        'move_slug' => 'sludgebomb',
    ]);

    DB::table('pokemon_version_abilities')->insert([
        'pokedex_id' => $pokedex->id,
        'version_group_id' => $versionGroup->id,
        'ability_slug' => 'overgrow',
        'ability_name' => 'overgrow',
        'slot' => 1,
        'is_hidden' => false,
        'created_at' => now(), 'updated_at' => now(),
    ]);

    return [$pokedex, $versionGroup];
}

it('filters by move using pokemon_version_moves when showdown tables enabled', function () {
    [$withMove] = seedShowdownSpecies('Venusaur', 3);
    $withoutMove = Pokedex::query()->create(['nationaldex_id' => 4, 'name' => 'Charmander', 'type1' => 'Fire', 'type2' => null, 'sprite_url' => null]);

    $results = (new PokedexFilterService)->paginate(50, [
        'game' => 'scarlet-violet',
        'move' => 'Sludge Bomb',
    ]);

    expect($results->pluck('id')->all())
        ->toContain($withMove->id)
        ->not->toContain($withoutMove->id);
});

it('filters by ability using pokemon_version_abilities when showdown tables enabled', function () {
    [$withAbility] = seedShowdownSpecies('Venusaur', 3);
    $withoutAbility = Pokedex::query()->create(['nationaldex_id' => 4, 'name' => 'Charmander', 'type1' => 'Fire', 'type2' => null, 'sprite_url' => null]);

    $results = (new PokedexFilterService)->paginate(50, [
        'game' => 'scarlet-violet',
        'ability' => 'Overgrow',
    ]);

    expect($results->pluck('id')->all())
        ->toContain($withAbility->id)
        ->not->toContain($withoutAbility->id);
});

it('lists ability options from the showdown tables', function () {
    [, $versionGroup] = seedShowdownSpecies('Venusaur', 3);

    expect(PokedexFilterService::abilityFilterOptionsForVersionGroup($versionGroup->id))
        ->toContain('overgrow');
});

it('reads abilities and learnset from the version reader', function () {
    [$pokedex, $versionGroup] = seedShowdownSpecies('Venusaur', 3);
    $reader = new PokemonVersionReader;

    $abilities = $reader->abilities($pokedex->id, $versionGroup->id);
    expect($abilities)->toHaveCount(1)
        ->and($abilities[0]['ability_slug'])->toBe('overgrow')
        ->and($abilities[0]['slot'])->toBe(1);

    $learnset = $reader->learnset($pokedex->id, $versionGroup->id);
    expect($learnset)->toHaveCount(1)
        ->and($learnset[0]['move_slug'])->toBe('sludgebomb')
        ->and($learnset[0]['move_name'])->toBe('Sludge Bomb')
        ->and($learnset[0]['type_slug'])->toBe('poison')
        ->and($learnset[0]['power'])->toBe(90);
});

it('builds showProps gameData from showdown tables', function () {
    [$pokedex] = seedShowdownSpecies('Venusaur', 3);

    $props = app(PokedexPagesService::class)->showProps($pokedex->id, 'scarlet-violet');
    $gameData = $props['gameData'];

    expect($gameData)->not->toBeNull()
        ->and($gameData['hp'])->toBe(80)
        ->and($gameData['abilities'][0]['ability_slug'])->toBe('overgrow')
        ->and($gameData['learnset'][0]['move_slug'])->toBe('sludgebomb')
        ->and($gameData['mechanics']['tera_capable'])->toBeTrue();
});

it('serves ability detail from the local abilities table by slug', function () {
    seedShowdownSpecies('Venusaur', 3);

    $props = app(PokedexPagesService::class)->abilityProps('overgrow');

    expect($props['error'])->toBeNull()
        ->and($props['name_display'])->toBe('Overgrow')
        ->and($props['name_slug'])->toBe('overgrow');
});

it('serves item detail from the local items table by slug', function () {
    Item::query()->create([
        'slug' => 'leftovers',
        'name' => 'Leftovers',
        'num' => 234,
        'short_effect' => 'Restores HP each turn.',
        'sprite_url' => null,
        'is_berry' => false,
        'gen' => 2,
    ]);

    $props = app(PokedexPagesService::class)->itemProps('leftovers');

    expect($props['error'])->toBeNull()
        ->and($props['name_display'])->toBe('Leftovers')
        ->and($props['short_effect'])->toBe('Restores HP each turn.');
});
