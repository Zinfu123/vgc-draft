<?php

namespace App\Modules\V2\Pokedex\Audit;

use App\Kernel\Audit\ModuleAuditResult;
use App\Kernel\Contracts\ModuleAuditor;
use Illuminate\Support\Facades\DB;

class PokedexModuleAuditor implements ModuleAuditor
{
    public function module(): string
    {
        return 'Pokedex';
    }

    public function audit(): ModuleAuditResult
    {
        $rowCounts = [
            'pokedex' => DB::table('pokedex')->count(),
            'pokemon_version_data' => DB::table('pokemon_version_data')->count(),
            'pokemon_version_abilities' => DB::table('pokemon_version_abilities')->count(),
            'pokemon_version_moves' => DB::table('pokemon_version_moves')->count(),
            'version_groups' => DB::table('version_groups')->count(),
        ];

        $issues = [];

        $orphanedVersionData = DB::table('pokemon_version_data')
            ->leftJoin('pokedex', 'pokemon_version_data.pokedex_id', '=', 'pokedex.id')
            ->whereNull('pokedex.id')
            ->count();

        if ($orphanedVersionData > 0) {
            $issues[] = [
                'check' => 'orphaned_pokemon_version_data',
                'message' => "{$orphanedVersionData} pokemon_version_data rows reference missing pokedex records.",
            ];
        }

        $orphanedAbilities = DB::table('pokemon_version_abilities')
            ->leftJoin('pokedex', 'pokemon_version_abilities.pokedex_id', '=', 'pokedex.id')
            ->whereNull('pokedex.id')
            ->count();

        if ($orphanedAbilities > 0) {
            $issues[] = [
                'check' => 'orphaned_pokemon_version_abilities',
                'message' => "{$orphanedAbilities} pokemon_version_abilities rows reference missing pokedex records.",
            ];
        }

        return new ModuleAuditResult($this->module(), $rowCounts, $issues);
    }
}
