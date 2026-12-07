<?php

use App\Models\User;
use App\Modules\League\Enums\LeagueStatus;
use App\Modules\League\Models\League;
use App\Modules\League\Models\LeaguePokemon;
use App\Modules\League\Models\LeaguePokemonTemplate;
use App\Modules\League\Models\LeaguePokemonTemplateRow;
use App\Modules\Pokedex\Models\Pokedex;
use App\Modules\Pokedex\Models\VersionGroup;
use Illuminate\Http\UploadedFile;
use Inertia\Testing\AssertableInertia;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

function makeSiteAdmin(): User
{
    $admin = User::factory()->create(['email' => 'site-admin@example.test']);
    config(['app.site_admin_emails' => ['Site-Admin@example.test']]);

    return $admin;
}

function pikachuDex(): Pokedex
{
    return Pokedex::query()->create([
        'nationaldex_id' => 25,
        'name' => 'pikachu',
        'type1' => 'Electric',
        'type2' => null,
        'sprite_url' => null,
    ]);
}

function poolCsv(string $contents): UploadedFile
{
    return UploadedFile::fake()->createWithContent('pool.csv', $contents);
}

it('forbids users who are not site admins', function () {
    $user = User::factory()->create();
    config(['app.site_admin_emails' => ['someone-else@example.test']]);

    $this->actingAs($user)->get(route('pool-templates.manage'))->assertForbidden();
    $this->actingAs($user)
        ->post(route('pool-templates.manage.import'), ['name' => 'Nope', 'csv_file' => poolCsv("25,10\n")])
        ->assertForbidden();

    expect(LeaguePokemonTemplate::query()->count())->toBe(0);
});

it('lets site admins match by discord id', function () {
    $user = User::factory()->create(['discord_id' => '424242']);
    config(['app.site_admin_discord_ids' => ['424242']]);

    $this->actingAs($user)->get(route('pool-templates.manage'))->assertOk();
});

it('shows every template, including hidden ones, to site admins', function () {
    $admin = makeSiteAdmin();
    $vg = VersionGroup::query()->firstOrFail();
    LeaguePokemonTemplate::query()->create(['name' => 'Hidden', 'slug' => 'hidden', 'version_group_id' => $vg->id, 'is_published' => false]);

    $this->actingAs($admin)
        ->get(route('pool-templates.manage'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('pool-templates/Manage')
            ->has('templates', 1)
            ->where('templates.0.is_published', false)
            ->has('versionGroups'));
});

it('tells the catalog page whether the user can manage templates', function () {
    $admin = makeSiteAdmin();

    $this->actingAs($admin)
        ->get(route('pool-templates.index'))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('canManageTemplates', true));

    $this->actingAs(User::factory()->create())
        ->get(route('pool-templates.index'))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('canManageTemplates', false));
});

it('imports an uploaded csv as a template', function () {
    $admin = makeSiteAdmin();
    $dex = pikachuDex();
    $vg = VersionGroup::query()->firstOrFail();

    $this->actingAs($admin)
        ->post(route('pool-templates.manage.import'), [
            'csv_file' => poolCsv("nationaldex_id,cost\n25,12\n99999,3\n"),
            'name' => 'Web Upload',
            'version_group_id' => $vg->id,
            'publish' => '0',
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors()
        ->assertSessionHas('success', 'Imported 1 Pokémon into "Web Upload". Skipped 1 unknown National Dex IDs.');

    $template = LeaguePokemonTemplate::query()->where('slug', 'web-upload')->firstOrFail();
    expect($template->is_published)->toBeFalse()
        ->and((int) $template->version_group_id)->toBe($vg->id);

    $row = LeaguePokemonTemplateRow::query()->where('league_pokemon_template_id', $template->id)->firstOrFail();
    expect((int) $row->pokedex_id)->toBe($dex->id)->and((int) $row->cost)->toBe(12);
});

it('refuses to overwrite an existing slug unless replace is ticked', function () {
    $admin = makeSiteAdmin();
    pikachuDex();
    $vg = VersionGroup::query()->firstOrFail();
    LeaguePokemonTemplate::query()->create(['name' => 'Existing', 'slug' => 'existing', 'version_group_id' => $vg->id, 'is_published' => true]);

    $this->actingAs($admin)
        ->post(route('pool-templates.manage.import'), ['csv_file' => poolCsv("25,5\n"), 'name' => 'Existing'])
        ->assertSessionHasErrors(['csv_file' => 'A template with slug "existing" already exists. Tick "Replace existing" to overwrite it.']);

    $this->actingAs($admin)
        ->post(route('pool-templates.manage.import'), ['csv_file' => poolCsv("25,5\n"), 'name' => 'Existing', 'replace' => '1'])
        ->assertSessionHasNoErrors();

    expect(LeaguePokemonTemplateRow::query()->count())->toBe(1);
});

it('validates the upload form', function (array $payload, string $errorKey) {
    $admin = makeSiteAdmin();

    $this->actingAs($admin)
        ->post(route('pool-templates.manage.import'), $payload)
        ->assertSessionHasErrors([$errorKey]);
})->with([
    'missing file' => [['name' => 'No file'], 'csv_file'],
    'missing name' => [['csv_file' => UploadedFile::fake()->createWithContent('pool.csv', "25,1\n")], 'name'],
    'bad slug' => [['name' => 'X', 'slug' => 'has spaces!', 'csv_file' => UploadedFile::fake()->createWithContent('pool.csv', "25,1\n")], 'slug'],
    'not a csv' => [['name' => 'X', 'csv_file' => UploadedFile::fake()->image('pool.png')], 'csv_file'],
]);

it('copies a league pool into a template', function () {
    $admin = makeSiteAdmin();
    $dex = pikachuDex();
    $league = League::create(['name' => 'Source', 'status' => LeagueStatus::Completed->value, 'league_owner' => $admin->id]);
    LeaguePokemon::query()->create(['league_id' => $league->id, 'pokedex_id' => $dex->id, 'name' => 'pikachu', 'cost' => 9]);

    $this->actingAs($admin)
        ->post(route('pool-templates.manage.from-league'), ['league_id' => $league->id, 'name' => 'League Mirror'])
        ->assertSessionHasNoErrors()
        ->assertSessionHas('success', 'Copied 1 Pokémon into "League Mirror".');

    expect(LeaguePokemonTemplate::query()->where('slug', 'league-mirror')->value('is_published'))->toBeTruthy();
});

it('reports a league with an empty pool', function () {
    $admin = makeSiteAdmin();
    $league = League::create(['name' => 'Empty', 'status' => LeagueStatus::Completed->value, 'league_owner' => $admin->id]);

    $this->actingAs($admin)
        ->post(route('pool-templates.manage.from-league'), ['league_id' => $league->id, 'name' => 'Empty Mirror'])
        ->assertSessionHasErrors(['league_id']);
});

it('publishes and hides templates', function () {
    $admin = makeSiteAdmin();
    $vg = VersionGroup::query()->firstOrFail();
    $template = LeaguePokemonTemplate::query()->create(['name' => 'Toggle', 'slug' => 'toggle', 'version_group_id' => $vg->id, 'is_published' => true]);

    $this->actingAs($admin)
        ->patch(route('pool-templates.manage.published', ['template' => $template->id]), ['is_published' => false])
        ->assertSessionHas('success', '"Toggle" is now hidden.');

    expect($template->fresh()->is_published)->toBeFalse();
});
