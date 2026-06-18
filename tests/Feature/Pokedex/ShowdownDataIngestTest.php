<?php

use App\Modules\Pokedex\Models\Pokedex;
use App\Modules\Pokedex\Models\VersionGroup;
use App\Modules\Pokedex\Services\ShowdownDataIngestService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    $this->dataDir = storage_path('framework/testing/showdown-'.uniqid());
    File::ensureDirectoryExists($this->dataDir.'/scarlet-violet');
    config(['pokemon.showdown_data_path' => str_replace(base_path().'/', '', $this->dataDir)]);
});

afterEach(function () {
    File::deleteDirectory($this->dataDir);
});

it('ingests global metadata from csvs', function () {
    File::put($this->dataDir.'/moves.csv', "slug,name,num,type_slug,damage_class,power,accuracy,short_effect,gen\nsludgebomb,Sludge Bomb,188,poison,special,90,100,\"30% chance to poison.\",1\n");
    File::put($this->dataDir.'/abilities.csv', "slug,name,num,short_effect,effect,gen\novergrow,Overgrow,65,Boosts Grass at low HP.,Long effect.,3\n");
    File::put($this->dataDir.'/items.csv', "slug,name,num,short_effect,sprite_url,is_berry,gen\nleftovers,Leftovers,234,Restores HP.,,0,2\n");

    $result = app(ShowdownDataIngestService::class)->ingestMetadata();

    expect($result)->toMatchArray(['moves' => 1, 'abilities' => 1, 'items' => 1]);
    expect(DB::table('moves')->where('slug', 'sludgebomb')->value('power'))->toBe(90);
    expect(DB::table('abilities')->where('slug', 'overgrow')->value('name'))->toBe('Overgrow');
    expect((bool) DB::table('items')->where('slug', 'leftovers')->value('is_berry'))->toBeFalse();
});

it('ingests a version group keyed by pokedex_id and replaces wholesale', function () {
    $versionGroup = VersionGroup::query()->where('slug', 'scarlet-violet')->firstOrFail();
    $pokedex = Pokedex::query()->create(['nationaldex_id' => 3, 'name' => 'Venusaur', 'type1' => 'Grass', 'type2' => 'Poison', 'sprite_url' => null]);

    $dir = $this->dataDir.'/scarlet-violet';
    File::put($dir.'/pokemon.csv', "pokedex_id,pokedex_name,showdown_species_id,hp,atk,def,spa,spd,spe,type1,type2,ability_primary_slug,ability_secondary_slug,ability_hidden_slug,mechanics\n{$pokedex->id},venusaur,venusaur,80,82,83,100,100,80,Grass,Poison,overgrow,,chlorophyll,\"{\"\"tera_capable\"\":true}\"\n");
    File::put($dir.'/movesets.csv', "pokedex_id,move_slug\n{$pokedex->id},sludgebomb\n{$pokedex->id},gigadrain\n");
    File::put($dir.'/abilities.csv', "pokedex_id,ability_slug,ability_name,slot,is_hidden\n{$pokedex->id},overgrow,overgrow,1,0\n{$pokedex->id},chlorophyll,chlorophyll,3,1\n");
    File::put($dir.'/items.csv', "item_slug,name,display_name_en,cost,sprite_url\nleftovers,Leftovers,,,\n");

    $service = app(ShowdownDataIngestService::class);
    $result = $service->ingestVersionGroup('scarlet-violet');

    expect($result['pokemon'])->toBe(1)
        ->and($result['moves'])->toBe(2)
        ->and($result['abilities'])->toBe(2)
        ->and($result['unmatched'])->toBe([]);

    expect(DB::table('pokemon_version_data')->where('pokedex_id', $pokedex->id)->value('hp'))->toBe(80);
    expect(DB::table('pokemon_version_moves')->where('pokedex_id', $pokedex->id)->count())->toBe(2);

    // Re-ingest with fewer moves should replace wholesale, not accumulate.
    File::put($dir.'/movesets.csv', "pokedex_id,move_slug\n{$pokedex->id},sludgebomb\n");
    $service->ingestVersionGroup('scarlet-violet');
    expect(DB::table('pokemon_version_moves')->where('pokedex_id', $pokedex->id)->count())->toBe(1);
});

it('reports csv rows whose pokedex_id is not in the database as unmatched', function () {
    $dir = $this->dataDir.'/scarlet-violet';
    File::put($dir.'/pokemon.csv', "pokedex_id,pokedex_name,showdown_species_id,hp,atk,def,spa,spd,spe,type1,type2,ability_primary_slug,ability_secondary_slug,ability_hidden_slug,mechanics\n999999,clefable-mega,clefablemega,95,80,93,135,110,70,Fairy,Flying,magicbounce,,,{}\n");
    File::put($dir.'/movesets.csv', "pokedex_id,move_slug\n999999,sludgebomb\n");
    File::put($dir.'/abilities.csv', "pokedex_id,ability_slug,ability_name,slot,is_hidden\n999999,magicbounce,magicbounce,1,0\n");
    File::put($dir.'/items.csv', "item_slug,name,display_name_en,cost,sprite_url\n");

    $result = app(ShowdownDataIngestService::class)->ingestVersionGroup('scarlet-violet');

    expect($result['pokemon'])->toBe(0)
        ->and($result['unmatched'])->toContain('clefable-mega');
});
