<?php

namespace App\Modules\V2\Pokepaste\Audit;

use App\Kernel\Audit\ModuleAuditResult;
use App\Kernel\Contracts\ModuleAuditor;
use Illuminate\Support\Facades\DB;

class PokepasteModuleAuditor implements ModuleAuditor
{
    public function module(): string
    {
        return 'Pokepaste';
    }

    public function audit(): ModuleAuditResult
    {
        $rowCounts = [
            'set_team_pokepastes' => DB::table('set_team_pokepastes')->count(),
            'set_team_pokepaste_slots' => DB::table('set_team_pokepaste_slots')->count(),
        ];

        $issues = [];

        $missingPublicId = DB::table('set_team_pokepastes')
            ->whereNull('public_id')
            ->count();

        if ($missingPublicId > 0) {
            $issues[] = [
                'check' => 'pokepaste_missing_public_id',
                'message' => "{$missingPublicId} set_team_pokepastes rows have no public_id, so their pages cannot be opened.",
            ];
        }

        $orphanedSlots = DB::table('set_team_pokepaste_slots')
            ->leftJoin('set_team_pokepastes', 'set_team_pokepaste_slots.set_team_pokepaste_id', '=', 'set_team_pokepastes.id')
            ->whereNull('set_team_pokepastes.id')
            ->count();

        if ($orphanedSlots > 0) {
            $issues[] = [
                'check' => 'orphaned_pokepaste_slots',
                'message' => "{$orphanedSlots} set_team_pokepaste_slots rows reference missing pokepastes.",
            ];
        }

        return new ModuleAuditResult($this->module(), $rowCounts, $issues);
    }
}
