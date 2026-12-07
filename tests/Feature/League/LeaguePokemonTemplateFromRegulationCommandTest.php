<?php

use App\Modules\League\Models\LeaguePokemonTemplate;
use App\Modules\Pokedex\Models\Pokedex;
use App\Modules\Pokedex\Models\PokemonVersionData;
use App\Modules\Pokedex\Models\VersionGroup;
use App\Modules\Stats\Models\VgcLadderSpeciesUsage;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function (): void {
    config(['pokemon.version_group_sources' => [
        'scarlet-violet' => ['mod' => null, 'gen' => 9],
        'test-champs-a' => ['mod' => 'champions', 'gen' => 9],
        'test-champs-b' => ['mod' => 'champions', 'gen' => 9],
    ]]);

    $this->versionGroup = VersionGroup::query()->create([
        'slug' => 'test-champs-a',
        'generation' => 9,
        'sort_order' => 9000,
        'name' => 'Test Champions Reg A',
        'generational_mechanics' => [2],
        'showdown_format_key' => 'gen9testchampsa',
    ]);
});

/**
 * @param  array{0: int, 1: int, 2: int, 3: int, 4: int, 5: int}  $stats
 */
function legalIn(VersionGroup $versionGroup, string $name, float $nationaldexId, array $stats): Pokedex
{
    $pokemon = Pokedex::query()->create([
        'nationaldex_id' => $nationaldexId,
        'name' => $name,
        'type1' => 'Normal',
        'type2' => null,
        'sprite_url' => null,
    ]);

    PokemonVersionData::factory()->create([
        'pokedex_id' => $pokemon->id,
        'version_group_id' => $versionGroup->id,
        'showdown_species_id' => str_replace('-', '', $name),
        'hp' => $stats[0], 'atk' => $stats[1], 'def' => $stats[2],
        'spa' => $stats[3], 'spd' => $stats[4], 'spe' => $stats[5],
    ]);

    return $pokemon;
}

function templateCosts(string $slug): array
{
    return LeaguePokemonTemplate::query()->where('slug', $slug)->firstOrFail()
        ->rows()->with('pokedex')->get()
        ->mapWithKeys(fn ($row) => [$row->pokedex->name => $row->cost])
        ->all();
}

it('builds one row per draftable species, folding megas and battle-only forms into their base', function () {
    $base = legalIn($this->versionGroup, 'zztestmon', 90001, [80, 80, 80, 80, 80, 80]);
    legalIn($this->versionGroup, 'zztestmon-mega', 90001.1, [80, 130, 100, 130, 100, 100]);
    legalIn($this->versionGroup, 'zzother', 90002, [50, 50, 50, 50, 50, 50]);

    $this->artisan('league:pokemon-template-from-regulation', ['slug' => ['test-champs-a']])
        ->expectsOutputToContain('Created template')
        ->assertSuccessful();

    $template = LeaguePokemonTemplate::query()->where('slug', 'test-champs-a-legal-pool')->firstOrFail();
    expect($template->version_group_id)->toBe($this->versionGroup->id)
        ->and($template->is_published)->toBeTrue()
        ->and(templateCosts('test-champs-a-legal-pool'))->toBe([
            'zztestmon' => 8,
            'zzother' => 1,
        ])
        ->and($template->rows()->where('pokedex_id', $base->id)->exists())->toBeTrue();
});

it('prices from the newest period of the regulation ladder usage', function () {
    legalIn($this->versionGroup, 'zzpopular', 90010, [70, 70, 70, 70, 70, 70]);
    legalIn($this->versionGroup, 'zzniche', 90011, [70, 70, 70, 70, 70, 70]);
    legalIn($this->versionGroup, 'zzunused', 90012, [70, 70, 70, 70, 70, 70]);

    VgcLadderSpeciesUsage::query()->create(['format_key' => 'gen9testchampsa', 'period' => '2026-10', 'species_key' => 'zzniche', 'usage_percent' => 40.0, 'imported_at' => now()]);
    VgcLadderSpeciesUsage::query()->create(['format_key' => 'gen9testchampsa', 'period' => '2026-11', 'species_key' => 'zzpopular', 'usage_percent' => 25.5, 'imported_at' => now()]);
    VgcLadderSpeciesUsage::query()->create(['format_key' => 'gen9testchampsa', 'period' => '2026-11', 'species_key' => 'zzniche', 'usage_percent' => 2.4, 'imported_at' => now()]);
    VgcLadderSpeciesUsage::query()->create(['format_key' => 'gen9othermode', 'period' => '2026-12', 'species_key' => 'zzunused', 'usage_percent' => 50.0, 'imported_at' => now()]);

    $this->artisan('league:pokemon-template-from-regulation', ['slug' => ['test-champs-a']])
        ->expectsOutputToContain('2 priced from 2026-11 ladder usage')
        ->assertSuccessful();

    expect(templateCosts('test-champs-a-legal-pool'))->toBe([
        'zzpopular' => 18,
        'zzniche' => 9,
        'zzunused' => 1,
    ]);
});

it('uses the cost tiers from config', function () {
    config(['pokemon.regulation_template_costs' => [
        'usage_percent_tiers' => [],
        'base_stat_total_tiers' => [[400, 30]],
        'minimum_cost' => 2,
    ]]);
    legalIn($this->versionGroup, 'zzbig', 90020, [80, 80, 80, 80, 80, 80]);
    legalIn($this->versionGroup, 'zzsmall', 90021, [50, 50, 50, 50, 50, 50]);

    $this->artisan('league:pokemon-template-from-regulation', ['slug' => ['test-champs-a']])->assertSuccessful();

    expect(templateCosts('test-champs-a-legal-pool'))->toBe(['zzbig' => 30, 'zzsmall' => 2]);
});

it('leaves an existing template alone unless refreshed', function () {
    $pokemon = legalIn($this->versionGroup, 'zzkeep', 90030, [50, 50, 50, 50, 50, 50]);

    $this->artisan('league:pokemon-template-from-regulation', ['slug' => ['test-champs-a']])->assertSuccessful();
    $template = LeaguePokemonTemplate::query()->where('slug', 'test-champs-a-legal-pool')->firstOrFail();
    $template->rows()->where('pokedex_id', $pokemon->id)->update(['cost' => 42]);

    $this->artisan('league:pokemon-template-from-regulation', ['slug' => ['test-champs-a']])
        ->expectsOutputToContain('already exists; skipping')
        ->assertSuccessful();
    expect(templateCosts('test-champs-a-legal-pool'))->toBe(['zzkeep' => 42]);

    $this->artisan('league:pokemon-template-from-regulation', ['slug' => ['test-champs-a'], '--refresh' => true, '--no-publish' => true])
        ->expectsOutputToContain('Rebuilt template')
        ->assertSuccessful();
    expect(templateCosts('test-champs-a-legal-pool'))->toBe(['zzkeep' => 1])
        ->and($template->fresh()->is_published)->toBeFalse()
        ->and(LeaguePokemonTemplate::query()->where('slug', 'test-champs-a-legal-pool')->count())->toBe(1);
});

it('writes nothing on a dry run', function () {
    legalIn($this->versionGroup, 'zzdry', 90040, [50, 50, 50, 50, 50, 50]);

    $this->artisan('league:pokemon-template-from-regulation', ['slug' => ['test-champs-a'], '--dry-run' => true])
        ->expectsOutputToContain('would write 1 Pokémon')
        ->assertSuccessful();

    expect(LeaguePokemonTemplate::query()->where('slug', 'test-champs-a-legal-pool')->exists())->toBeFalse();
});

it('defaults to every configured Champions regulation and skips ones not set up yet', function () {
    legalIn($this->versionGroup, 'zzdefault', 90050, [50, 50, 50, 50, 50, 50]);

    $this->artisan('league:pokemon-template-from-regulation')
        ->expectsOutputToContain('Skipping [test-champs-b]')
        ->doesntExpectOutputToContain('scarlet-violet')
        ->assertSuccessful();

    expect(LeaguePokemonTemplate::query()->where('slug', 'test-champs-a-legal-pool')->exists())->toBeTrue();
});

it('fails for a regulation with no ingested Pokémon', function () {
    $this->artisan('league:pokemon-template-from-regulation', ['slug' => ['test-champs-a']])
        ->expectsOutputToContain('No Pokémon data is ingested')
        ->assertFailed();
});

it('uses the regulation draft board when one exists, keeping Megas as their own picks', function () {
    $boardDir = 'storage/framework/testing/boards';
    config(['pokemon.regulation_template_boards_path' => $boardDir]);
    \Illuminate\Support\Facades\File::ensureDirectoryExists(base_path($boardDir));
    \Illuminate\Support\Facades\File::put(base_path("{$boardDir}/test-champs-a.csv"), "pokemon,cost\nzzboard,6\nzzboard-mega,21\nzzappliance-wash,15\nzzappliance,4\nnot-a-mon,3\n");

    $base = legalIn($this->versionGroup, 'zzboard', 90060, [50, 50, 50, 50, 50, 50]);
    $mega = Pokedex::query()->create(['nationaldex_id' => 90060.001, 'name' => 'zzboard-mega', 'type1' => 'Normal', 'type2' => null, 'sprite_url' => null]);
    Pokedex::query()->create(['nationaldex_id' => 90061, 'name' => 'zzappliance', 'type1' => 'Normal', 'type2' => null, 'sprite_url' => null]);

    try {
        $this->artisan('league:pokemon-template-from-regulation', ['slug' => ['test-champs-a']])
            ->expectsOutputToContain('costs from the draft board')
            ->expectsOutputToContain('not in the pokedex, skipped: zzappliance-wash, not-a-mon')
            ->assertSuccessful();
    } finally {
        \Illuminate\Support\Facades\File::deleteDirectory(base_path($boardDir));
    }

    $template = LeaguePokemonTemplate::query()->where('slug', 'test-champs-a-legal-pool')->firstOrFail();
    expect($template->name)->toBe('Test Champions Reg A — Drafteon board')
        ->and(templateCosts('test-champs-a-legal-pool'))->toBe([
            'zzboard' => 6,
            'zzboard-mega' => 21,
            'zzappliance' => 4,
        ])
        ->and($template->rows()->where('pokedex_id', $mega->id)->exists())->toBeTrue()
        ->and($template->rows()->where('pokedex_id', $base->id)->exists())->toBeTrue();
});

it('merges board forms the app drafts as one species and keeps every Rotom form separate', function () {
    $boardDir = 'storage/framework/testing/boards';
    config(['pokemon.regulation_template_boards_path' => $boardDir]);
    \Illuminate\Support\Facades\File::ensureDirectoryExists(base_path($boardDir));
    \Illuminate\Support\Facades\File::put(base_path("{$boardDir}/test-champs-a.csv"), "pokemon,cost\nmeowstic,13\nmeowstic-f,2\nrotom,4\nrotom-wash,15\n");

    foreach (['meowstic' => 678, 'meowstic-f' => 678.002, 'rotom' => 479, 'rotom-wash' => 479.002] as $name => $dex) {
        Pokedex::query()->firstOrCreate(['name' => $name], ['nationaldex_id' => $dex, 'type1' => 'Normal', 'type2' => null, 'sprite_url' => null]);
    }

    try {
        $this->artisan('league:pokemon-template-from-regulation', ['slug' => ['test-champs-a']])
            ->expectsOutputToContain('merged meowstic-f → meowstic')
            ->doesntExpectOutputToContain('merged rotom-wash')
            ->assertSuccessful();
    } finally {
        \Illuminate\Support\Facades\File::deleteDirectory(base_path($boardDir));
    }

    $costs = templateCosts('test-champs-a-legal-pool');
    ksort($costs);
    expect($costs)->toBe(['meowstic' => 13, 'rotom' => 4, 'rotom-wash' => 15]);
});

it('ships a well-formed Drafteon board for every Champions regulation', function (string $slug) {
    $path = base_path("database/data/pool-templates/drafteon/{$slug}.csv");
    expect(is_file($path))->toBeTrue();

    $lines = array_values(array_filter(array_map('trim', file($path))));
    expect($lines[0])->toBe('pokemon,cost');

    $names = [];
    foreach (array_slice($lines, 1) as $line) {
        [$name, $cost] = explode(',', $line);
        expect($name)->toMatch('/^[a-z0-9-]+$/')
            ->and((int) $cost)->toBeGreaterThan(0)->toBeLessThanOrEqual(30);
        $names[] = $name;
    }

    expect($names)->toHaveCount(count(array_unique($names)))
        ->and(count($names))->toBeGreaterThan(250);
})->with(['champions-reg-ma', 'champions-reg-mb', 'champions-reg-mc', 'champions-reg-md']);
