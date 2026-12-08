<?php

namespace App\Console\Commands;

use App\Kernel\Contracts\MatchSetOperations;
use Illuminate\Console\Command;

class ConfirmReportedMatchResultsCommand extends Command
{
    protected $signature = 'matches:confirm-reported-results';

    protected $description = 'Count hand-entered match scores the opponent has not confirmed or corrected within 24 hours.';

    public function handle(MatchSetOperations $matchSetOperations): int
    {
        $confirmed = $matchSetOperations->confirmExpiredReports();

        $this->info("Auto-confirmed {$confirmed} reported ".($confirmed === 1 ? 'result' : 'results').'.');

        return self::SUCCESS;
    }
}
