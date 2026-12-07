<?php

namespace App\Modules\V2\Stats\Audit;

use App\Kernel\Audit\ModuleAuditResult;
use App\Kernel\Contracts\ModuleAuditor;
use Illuminate\Support\Facades\DB;

class StatsModuleAuditor implements ModuleAuditor
{
    public function module(): string
    {
        return 'Stats';
    }

    public function audit(): ModuleAuditResult
    {
        $rowCounts = [
            'pokemon_usage_stats' => DB::table('pokemon_usage_stats')->count(),
            'vgc_ladder_species_usage' => DB::table('vgc_ladder_species_usage')->count(),
        ];

        $issues = [];

        $orphanedStats = DB::table('pokemon_usage_stats')
            ->leftJoin('pokedex', 'pokemon_usage_stats.pokedex_id', '=', 'pokedex.id')
            ->whereNull('pokedex.id')
            ->count();

        if ($orphanedStats > 0) {
            $issues[] = [
                'check' => 'orphaned_usage_stats',
                'message' => "{$orphanedStats} pokemon_usage_stats rows reference missing pokedex entries.",
            ];
        }

        return new ModuleAuditResult($this->module(), $rowCounts, $issues);
    }
}
