<?php

use App\Modules\Pokedex\Enums\GenerationalMechanic;
use App\Modules\Pokedex\Models\VersionGroup;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

const TEST_SHOWDOWN_PATH = 'storage/framework/testing/showdown';

beforeEach(function (): void {
    config([
        'pokemon.showdown_data_path' => TEST_SHOWDOWN_PATH,
        'pokemon.version_group_sources' => array_merge(config('pokemon.version_group_sources'), [
            'test-reg-z' => ['mod' => null, 'gen' => 9],
        ]),
    ]);
});

afterEach(function (): void {
    File::deleteDirectory(base_path(TEST_SHOWDOWN_PATH));
});

function writeEmptyShowdownCsvs(string $slug): void
{
    $dir = base_path(TEST_SHOWDOWN_PATH."/{$slug}");
    File::ensureDirectoryExists($dir);
    File::put("{$dir}/pokemon.csv", "pokedex_id,pokedex_name,showdown_species_id,hp,atk,def,spa,spd,spe,type1,type2,ability_primary_slug,ability_secondary_slug,ability_hidden_slug,mechanics\n");
    File::put("{$dir}/movesets.csv", "pokedex_id,move_slug\n");
    File::put("{$dir}/abilities.csv", "pokedex_id,ability_slug,ability_name,slot,is_hidden\n");
    File::put("{$dir}/items.csv", "item_slug,name,display_name_en,cost,sprite_url\n");
}

it('rejects slugs that are not configured', function () {
    $this->artisan('pokemon:setup-regulation', ['slug' => 'not-a-reg'])
        ->expectsOutputToContain('is not in config')
        ->assertFailed();
});

it('rejects unknown mechanics', function () {
    $this->artisan('pokemon:setup-regulation', ['slug' => 'test-reg-z', '--mechanic' => ['zmoves']])
        ->expectsOutputToContain('Unknown mechanic [zmoves]')
        ->assertFailed();
});

it('shows the plan on a dry run without writing', function () {
    $this->artisan('pokemon:setup-regulation', ['slug' => 'test-reg-z', '--name' => 'Reg Z', '--mechanic' => ['mega'], '--dry-run' => true])
        ->expectsOutputToContain('Would create version group [test-reg-z]')
        ->assertSuccessful();

    expect(VersionGroup::query()->where('slug', 'test-reg-z')->exists())->toBeFalse();
});

it('fails before writing when the generated data is missing', function () {
    $this->artisan('pokemon:setup-regulation', ['slug' => 'test-reg-z'])
        ->expectsOutputToContain('No generated data')
        ->assertFailed();

    expect(VersionGroup::query()->where('slug', 'test-reg-z')->exists())->toBeFalse();
});

it('creates the version group and ingests its data', function () {
    writeEmptyShowdownCsvs('test-reg-z');
    $highestSortOrder = (int) VersionGroup::query()->max('sort_order');

    $this->artisan('pokemon:setup-regulation', [
        'slug' => 'test-reg-z',
        '--name' => 'Regulation Z',
        '--mechanic' => ['mega'],
        '--format-key' => 'gen9vgc2027regz',
        '--skip-metadata' => true,
    ])
        ->expectsOutputToContain('[test-reg-z] is not marked selectable in config/regulations.json')
        ->expectsOutputToContain('Ingesting version group [test-reg-z]')
        ->expectsOutputToContain('Regulation [test-reg-z] is ready.')
        ->assertSuccessful();

    $versionGroup = VersionGroup::query()->where('slug', 'test-reg-z')->firstOrFail();
    expect($versionGroup->name)->toBe('Regulation Z')
        ->and($versionGroup->generation)->toBe(9)
        ->and($versionGroup->sort_order)->toBe($highestSortOrder + 100)
        ->and($versionGroup->generational_mechanics)->toBe([GenerationalMechanic::Mega->value])
        ->and($versionGroup->showdown_format_key)->toBe('gen9vgc2027regz');
});

it('keeps existing values that are not passed when re-run', function () {
    writeEmptyShowdownCsvs('test-reg-z');
    VersionGroup::query()->create([
        'slug' => 'test-reg-z',
        'generation' => 9,
        'sort_order' => 450,
        'name' => 'Existing Name',
        'generational_mechanics' => [GenerationalMechanic::Tera->value],
        'showdown_format_key' => 'gen9old',
    ]);

    $this->artisan('pokemon:setup-regulation', ['slug' => 'test-reg-z', '--ladder-rating' => 1500, '--skip-metadata' => true])
        ->expectsOutputToContain('Updated version group')
        ->assertSuccessful();

    $versionGroup = VersionGroup::query()->where('slug', 'test-reg-z')->firstOrFail();
    expect($versionGroup->name)->toBe('Existing Name')
        ->and($versionGroup->sort_order)->toBe(450)
        ->and($versionGroup->generational_mechanics)->toBe([GenerationalMechanic::Tera->value])
        ->and($versionGroup->showdown_format_key)->toBe('gen9old')
        ->and($versionGroup->showdown_ladder_rating)->toBe(1500);
});

it('builds a new version group from its config/regulations.json entry', function () {
    VersionGroup::query()->where('slug', 'champions-reg-ma')->delete();
    writeEmptyShowdownCsvs('champions-reg-ma');

    $this->artisan('pokemon:setup-regulation', ['slug' => 'champions-reg-ma', '--skip-metadata' => true, '--skip-template' => true])
        ->doesntExpectOutputToContain('not marked selectable')
        ->assertSuccessful();

    $versionGroup = VersionGroup::query()->where('slug', 'champions-reg-ma')->firstOrFail();
    expect($versionGroup->name)->toBe('Pokémon Champions (Reg MA)')
        ->and($versionGroup->sort_order)->toBe(200)
        ->and($versionGroup->generational_mechanics)->toBe([GenerationalMechanic::Mega->value]);
});

it('runs the showdown generator when asked', function () {
    Process::fake(function () {
        writeEmptyShowdownCsvs('test-reg-z');

        return Process::result('generated test-reg-z');
    });

    $this->artisan('pokemon:setup-regulation', ['slug' => 'test-reg-z', '--generate' => true, '--skip-metadata' => true])
        ->expectsOutputToContain('generated test-reg-z')
        ->assertSuccessful();

    Process::assertRan(fn ($process): bool => $process->command === ['npm', 'run', 'showdown:generate', '--', 'test-reg-z']);
});

it('stops when the showdown generator fails', function () {
    Process::fake(fn () => Process::result(output: '', errorOutput: 'boom', exitCode: 1));

    $this->artisan('pokemon:setup-regulation', ['slug' => 'test-reg-z', '--generate' => true])
        ->expectsOutputToContain('npm run showdown:generate failed: boom')
        ->assertFailed();

    expect(VersionGroup::query()->where('slug', 'test-reg-z')->exists())->toBeFalse();
});

it('builds the regulation pool template after ingesting', function () {
    $pokemon = \App\Modules\Pokedex\Models\Pokedex::query()->create([
        'nationaldex_id' => 90101,
        'name' => 'zzsetupmon',
        'type1' => 'Normal',
        'type2' => null,
        'sprite_url' => null,
    ]);
    writeEmptyShowdownCsvs('test-reg-z');
    File::append(
        base_path(TEST_SHOWDOWN_PATH.'/test-reg-z/pokemon.csv'),
        "{$pokemon->id},zzsetupmon,zzsetupmon,80,80,80,80,80,80,Normal,,,,,\"{}\"\n"
    );

    $this->artisan('pokemon:setup-regulation', ['slug' => 'test-reg-z', '--name' => 'Regulation Z', '--skip-metadata' => true])
        ->expectsOutputToContain('Created template')
        ->assertSuccessful();

    $template = \App\Modules\League\Models\LeaguePokemonTemplate::query()->where('slug', 'test-reg-z-legal-pool')->firstOrFail();
    expect($template->rows()->pluck('pokedex_id')->all())->toBe([$pokemon->id]);
});

it('skips the pool template when asked', function () {
    writeEmptyShowdownCsvs('test-reg-z');

    $this->artisan('pokemon:setup-regulation', ['slug' => 'test-reg-z', '--skip-metadata' => true, '--skip-template' => true])
        ->assertSuccessful();

    expect(\App\Modules\League\Models\LeaguePokemonTemplate::query()->where('slug', 'test-reg-z-legal-pool')->exists())->toBeFalse();
});
