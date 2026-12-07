<?php

namespace App\Modules\V2\MatchPrep\Audit;

use App\Kernel\Audit\ModuleAuditResult;
use App\Kernel\Contracts\ModuleAuditor;
use Illuminate\Support\Facades\DB;

class MatchPrepModuleAuditor implements ModuleAuditor
{
    public function module(): string
    {
        return 'MatchPrep';
    }

    public function audit(): ModuleAuditResult
    {
        $rowCounts = [
            'match_prep_notes' => DB::table('match_prep_notes')->count(),
        ];

        $issues = [];

        $sharedWithoutLink = DB::table('match_prep_notes')
            ->where('share_enabled', true)
            ->whereNull('share_uuid')
            ->count();

        if ($sharedWithoutLink > 0) {
            $issues[] = [
                'check' => 'shared_match_prep_without_uuid',
                'message' => "{$sharedWithoutLink} match_prep_notes rows are shared but have no share link.",
            ];
        }

        return new ModuleAuditResult($this->module(), $rowCounts, $issues);
    }
}
