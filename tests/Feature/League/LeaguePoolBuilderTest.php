<?php

use App\Models\User;
use App\Modules\League\Enums\LeagueStagingStatus;
use App\Modules\League\Enums\LeagueStatus;
use App\Modules\League\Models\League;
use App\Modules\League\Models\LeaguePokemon;
use App\Modules\League\Models\LeaguePokemonTemplate;
use App\Modules\League\Models\LeaguePokemonTemplateRow;
use App\Modules\Pokedex\Models\Pokedex;
use App\Modules\Pokedex\Models\PokemonVersionData;
use App\Modules\Pokedex\Models\VersionGroup;
use App\Modules\Teams\Models\Team;
use Inertia\Testing\AssertableInertia;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

function poolBuilderLeague(?User $owner = null, LeagueStatus $status = LeagueStatus::Registration): League
{
    $owner ??= User::factory()->create();

    return League::query()->create([
        'name' => 'Builder League',
        'status' => $status->value,
        'league_owner' => $owner->id,
        'maximum_teams' => 8,
    ]);
}

function poolBuilderDex(string $name, float $dex, ?string $showdownId = null, bool $inGame = true, string $versionGroupSlug = 'scarlet-violet'): Pokedex
{
    $pokedex = Pokedex::query()->create([
        'nationaldex_id' => $dex,
        'name' => $name,
        'type1' => 'Normal',
        'type2' => null,
        'sprite_url' => null,
    ]);

    if ($inGame) {
        PokemonVersionData::factory()->create([
            'pokedex_id' => $pokedex->id,
            'version_group_id' => VersionGroup::query()->where('slug', $versionGroupSlug)->firstOrFail()->id,
            'showdown_species_id' => $showdownId ?? str_replace('-', '', $name),
            'hp' => 100,
        ]);
    }

    return $pokedex;
}

function poolBuilderRow(League $league, Pokedex $pokedex, int $cost, array $extra = []): LeaguePokemon
{
    return LeaguePokemon::query()->create([
        'league_id' => $league->id,
        'pokedex_id' => $pokedex->id,
        'name' => $pokedex->name,
        'cost' => $cost,
        ...$extra,
    ]);
}

it('shows the pool builder with legal pokemon, the current pool and copy sources', function () {
    $owner = User::factory()->create();
    $league = poolBuilderLeague($owner);
    $hands = poolBuilderDex('iron-hands', 992);
    poolBuilderDex('tatsugiri', 978);
    poolBuilderDex('tatsugiri-curly', 978.1);
    $outsider = poolBuilderDex('mewtwo', 150, inGame: false);
    poolBuilderRow($league, $hands, 15, ['is_drafted' => true]);
    poolBuilderRow($league, $outsider, 30);

    $pastLeague = poolBuilderLeague($owner, LeagueStatus::Completed);
    poolBuilderRow($pastLeague, $hands, 12);
    poolBuilderLeague($owner);

    $this->actingAs($owner)
        ->get(route('leagues.admin.pool-builder', ['league' => $league->id]))
        ->assertSuccessful()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('league/admin/LeaguePoolBuilder')
            ->where('editable', true)
            ->has('catalog', 3)
            ->where('catalog.0.name', 'mewtwo')
            ->where('catalog.0.legal', false)
            ->where('catalog.1.name', 'tatsugiri')
            ->where('catalog.1.generation', 9)
            ->where('catalog.2.name', 'iron-hands')
            ->where('catalog.2.bst', 350)
            ->has('pool', 2)
            ->has('copyableLeagues', 1)
            ->where('copyableLeagues.0.id', $pastLeague->id)
            ->where('pool', fn ($pool) => collect($pool)->firstWhere('pokedex_id', $hands->id)['locked'] === true));
});

it('forbids coaches without admin rights from the pool builder', function () {
    $league = poolBuilderLeague();
    $coach = User::factory()->create();
    Team::query()->create([
        'league_id' => $league->id,
        'user_id' => $coach->id,
        'name' => 'Coach',
        'pick_position' => 1,
        'draft_points' => 50,
        'seed' => 0,
    ]);

    $this->actingAs($coach)->get(route('leagues.admin.pool-builder', ['league' => $league->id]))->assertForbidden();
    $this->actingAs($coach)->put(route('leagues.admin.pool-builder.save', ['league' => $league->id]), ['rows' => []])->assertForbidden();
    $this->actingAs($coach)->postJson(route('leagues.admin.pool-builder.parse', ['league' => $league->id]), ['text' => 'mew, 1'])->assertForbidden();
});

it('saves the whole pool in one request', function () {
    $owner = User::factory()->create();
    $league = poolBuilderLeague($owner);
    $keep = poolBuilderDex('incineroar', 727);
    $drop = poolBuilderDex('amoonguss', 591);
    $add = poolBuilderDex('flutter-mane', 987);
    poolBuilderRow($league, $keep, 10);
    poolBuilderRow($league, $drop, 8);

    $this->actingAs($owner)
        ->put(route('leagues.admin.pool-builder.save', ['league' => $league->id]), [
            'rows' => [
                ['pokedex_id' => $keep->id, 'cost' => 18],
                ['pokedex_id' => $add->id, 'cost' => 20],
            ],
        ])
        ->assertRedirect()
        ->assertSessionHas('success', 'Pool saved: 1 added, 1 cost changes, 1 removed.');

    expect(LeaguePokemon::query()->where('league_id', $league->id)->orderBy('cost')->pluck('cost', 'name')->all())
        ->toBe(['incineroar' => 18, 'flutter-mane' => 20]);
});

it('refuses to remove drafted pokemon when saving', function () {
    $owner = User::factory()->create();
    $league = poolBuilderLeague($owner);
    $drafted = poolBuilderDex('incineroar', 727);
    poolBuilderRow($league, $drafted, 10, ['is_drafted' => true]);

    $this->actingAs($owner)
        ->put(route('leagues.admin.pool-builder.save', ['league' => $league->id]), ['rows' => []])
        ->assertSessionHasErrors('rows');

    expect(LeaguePokemon::query()->where('league_id', $league->id)->count())->toBe(1);
});

it('rejects invalid pool rows', function (array $rows) {
    $owner = User::factory()->create();
    $league = poolBuilderLeague($owner);

    $this->actingAs($owner)
        ->put(route('leagues.admin.pool-builder.save', ['league' => $league->id]), ['rows' => $rows])
        ->assertSessionHasErrors();
})->with([
    'negative cost' => [[['pokedex_id' => 1, 'cost' => -1]]],
    'duplicate pokemon' => [[['pokedex_id' => 1, 'cost' => 1], ['pokedex_id' => 1, 'cost' => 2]]],
    'unknown pokemon' => [[['pokedex_id' => 999999, 'cost' => 1]]],
]);

it('blocks saving once the draft has started', function () {
    $owner = User::factory()->create();
    $league = poolBuilderLeague($owner, LeagueStatus::Staging);
    $league->update(['staging_sub_status' => LeagueStagingStatus::DraftInProgress]);

    $this->actingAs($owner)
        ->put(route('leagues.admin.pool-builder.save', ['league' => $league->id]), ['rows' => []])
        ->assertForbidden();
});

it('parses pasted spreadsheet rows by name, showdown id and dex number', function () {
    $owner = User::factory()->create();
    $league = poolBuilderLeague($owner);
    $hands = poolBuilderDex('iron-hands', 992);
    $urshifu = poolBuilderDex('urshifu-rapid-strike', 892.1, 'urshifurapidstrike');
    $rotom = poolBuilderDex('rotom', 479);
    $wash = poolBuilderDex('rotom-wash', 479.1);

    $text = "Pokemon,Cost\nIron Hands, 15\n12\tUrshifu-Rapid-Strike\nIronHands - 9\nRotom-Wash: 7\n479,3\nMissingno, 4\nJust a name";

    $response = $this->actingAs($owner)
        ->postJson(route('leagues.admin.pool-builder.parse', ['league' => $league->id]), ['text' => $text])
        ->assertSuccessful();

    expect($response->json('matched'))->toHaveCount(5)
        ->and(collect($response->json('matched'))->map(fn ($m) => [$m['pokedex_id'], $m['cost']])->all())->toBe([
            [$hands->id, 15],
            [$urshifu->id, 12],
            [$hands->id, 9],
            [$wash->id, 7],
            [$rotom->id, 3],
        ])
        ->and(collect($response->json('unmatched'))->pluck('line')->all())->toBe([7, 8]);
});

it('loads a published template and another league pool as starting points', function () {
    $owner = User::factory()->create();
    $league = poolBuilderLeague($owner);
    $rotom = poolBuilderDex('tatsugiri', 978);
    $wash = poolBuilderDex('tatsugiri-curly', 978.1);

    $template = LeaguePokemonTemplate::query()->create(['name' => 'Starter', 'slug' => 'starter']);
    LeaguePokemonTemplateRow::query()->create(['league_pokemon_template_id' => $template->id, 'pokedex_id' => $rotom->id, 'cost' => 5]);
    LeaguePokemonTemplateRow::query()->create(['league_pokemon_template_id' => $template->id, 'pokedex_id' => $wash->id, 'cost' => 9]);

    $this->actingAs($owner)
        ->getJson(route('leagues.admin.pool-builder.template-source', ['league' => $league->id, 'template' => $template->id]))
        ->assertSuccessful()
        ->assertExactJson(['rows' => [['pokedex_id' => $rotom->id, 'cost' => 9]]]);

    $template->update(['is_published' => false]);
    $this->actingAs($owner)
        ->getJson(route('leagues.admin.pool-builder.template-source', ['league' => $league->id, 'template' => $template->id]))
        ->assertNotFound();

    $mine = poolBuilderLeague($owner);
    poolBuilderRow($mine, $rotom, 11);
    $this->actingAs($owner)
        ->getJson(route('leagues.admin.pool-builder.league-source', ['league' => $league->id, 'source' => $mine->id]))
        ->assertExactJson(['rows' => [['pokedex_id' => $rotom->id, 'cost' => 11]]]);

    $someoneElses = poolBuilderLeague();
    $this->actingAs($owner)
        ->getJson(route('leagues.admin.pool-builder.league-source', ['league' => $league->id, 'source' => $someoneElses->id]))
        ->assertForbidden();
});

it('imports the filled-in spreadsheet template by its columns and skips blank costs', function () {
    $owner = User::factory()->create();
    $league = poolBuilderLeague($owner);
    $hands = poolBuilderDex('iron-hands', 992);
    $incineroar = poolBuilderDex('incineroar', 727);
    poolBuilderDex('amoonguss', 591);

    $text = "\u{FEFF}name,cost,type1,type2,bst,generation\n"
        ."iron-hands,15,Fighting,Electric,570,9\n"
        ."amoonguss,,Grass,Poison,464,5\n"
        ."\"incineroar\",18,Fire,Dark,530,7\n"
        ."missingno,4,Normal,,0,1\n"
        .'iron-hands,abc,Fighting,Electric,570,9';

    $response = $this->actingAs($owner)
        ->postJson(route('leagues.admin.pool-builder.parse', ['league' => $league->id]), ['text' => $text])
        ->assertSuccessful();

    expect(collect($response->json('matched'))->map(fn ($m) => [$m['pokedex_id'], $m['cost']])->all())
        ->toBe([[$hands->id, 15], [$incineroar->id, 18]])
        ->and($response->json('skipped_blank'))->toBe(1)
        ->and(collect($response->json('unmatched'))->pluck('line')->all())->toBe([5, 6]);
});

it('keeps mega forms as their own picks in the catalog, pastes and templates', function () {
    $owner = User::factory()->create();
    $league = poolBuilderLeague($owner);
    $charizard = poolBuilderDex('charizard', 6);
    $megaY = poolBuilderDex('charizard-mega-y', 6.2);

    $this->actingAs($owner)
        ->get(route('leagues.admin.pool-builder', ['league' => $league->id]))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->has('catalog', 2)
            ->where('catalog.0.id', $charizard->id)
            ->where('catalog.1.id', $megaY->id));

    $this->actingAs($owner)
        ->postJson(route('leagues.admin.pool-builder.parse', ['league' => $league->id]), ['text' => "Charizard, 6\nCharizard-Mega-Y, 20"])
        ->assertJsonPath('matched.0.pokedex_id', $charizard->id)
        ->assertJsonPath('matched.1.pokedex_id', $megaY->id);

    $template = LeaguePokemonTemplate::query()->create(['name' => 'Megas', 'slug' => 'megas']);
    LeaguePokemonTemplateRow::query()->create(['league_pokemon_template_id' => $template->id, 'pokedex_id' => $charizard->id, 'cost' => 6]);
    LeaguePokemonTemplateRow::query()->create(['league_pokemon_template_id' => $template->id, 'pokedex_id' => $megaY->id, 'cost' => 20]);

    $this->actingAs($owner)
        ->getJson(route('leagues.admin.pool-builder.template-source', ['league' => $league->id, 'template' => $template->id]))
        ->assertExactJson(['rows' => [['pokedex_id' => $charizard->id, 'cost' => 6], ['pokedex_id' => $megaY->id, 'cost' => 20]]]);
});

it('filters the catalog by another regulation when asked', function () {
    $owner = User::factory()->create();
    $league = poolBuilderLeague($owner);
    poolBuilderDex('incineroar', 727);
    $champions = poolBuilderDex('garchomp', 445, versionGroupSlug: 'champions-reg-ma');

    $this->actingAs($owner)
        ->get(route('leagues.admin.pool-builder', ['league' => $league->id, 'regulation' => 'champions-reg-ma']))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('regulation', 'champions-reg-ma')
            ->where('leagueRegulation', 'scarlet-violet')
            ->where('gameName', 'Pokémon Champions (Reg MA)')
            ->where('regulationHasData', true)
            ->has('catalog', 1)
            ->where('catalog.0.id', $champions->id));

    $this->actingAs($owner)
        ->get(route('leagues.admin.pool-builder', ['league' => $league->id, 'regulation' => 'not-a-regulation']))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('regulation', 'scarlet-violet')
            ->where('catalog.0.name', 'incineroar'));
});

it('lists every regulation with whether its pokemon are loaded', function () {
    $owner = User::factory()->create();
    $league = poolBuilderLeague($owner);
    poolBuilderDex('incineroar', 727);

    $this->actingAs($owner)
        ->get(route('leagues.admin.pool-builder', ['league' => $league->id]))
        ->assertInertia(function (AssertableInertia $page): void {
            $regulations = collect($page->toArray()['props']['regulations'])->keyBy('slug');

            expect($regulations->keys()->all())->toContain('scarlet-violet', 'champions-reg-ma', 'champions-reg-md')
                ->and($regulations['scarlet-violet']['has_data'])->toBeTrue()
                ->and($regulations['champions-reg-ma']['has_data'])->toBeFalse()
                ->and($regulations['champions-reg-ma']['name'])->toBe('Pokémon Champions (Reg MA)');
        });
});

it('shows every pokemon when the regulation filter is turned off', function () {
    $owner = User::factory()->create();
    $league = poolBuilderLeague($owner);
    $incineroar = poolBuilderDex('incineroar', 727);
    $mewtwo = poolBuilderDex('mewtwo', 150, inGame: false);

    $this->actingAs($owner)
        ->get(route('leagues.admin.pool-builder', ['league' => $league->id]))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('regulation', 'scarlet-violet')
            ->where('regulationHasData', true)
            ->has('catalog', 1));

    $this->actingAs($owner)
        ->get(route('leagues.admin.pool-builder', ['league' => $league->id, 'regulation' => 'all']))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('regulation', 'all')
            ->where('gameName', null)
            ->where('leagueRegulation', 'scarlet-violet')
            ->where('catalog', function ($catalog) use ($mewtwo, $incineroar): bool {
                $ids = collect($catalog)->pluck('id')->all();

                return in_array($mewtwo->id, $ids, true)
                    && in_array($incineroar->id, $ids, true)
                    && collect($catalog)->every(fn (array $entry): bool => $entry['legal']);
            }));
});

it('shows every pokemon and flags it when the league regulation has no pokemon loaded', function () {
    $owner = User::factory()->create();
    $league = poolBuilderLeague($owner);
    $league->update(['regulation' => 'champions-reg-ma']);
    poolBuilderDex('incineroar', 727);
    $mewtwo = poolBuilderDex('mewtwo', 150, inGame: false);

    $this->actingAs($owner)
        ->get(route('leagues.admin.pool-builder', ['league' => $league->id]))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('regulation', 'champions-reg-ma')
            ->where('leagueRegulation', 'champions-reg-ma')
            ->where('regulationHasData', false)
            ->where('catalog', fn ($catalog): bool => collect($catalog)->pluck('id')->contains($mewtwo->id)));
});
