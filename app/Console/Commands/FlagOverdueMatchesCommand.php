<?php

namespace App\Console\Commands;

use App\Kernel\Contracts\OverdueMatchOperations;
use Illuminate\Console\Command;

class FlagOverdueMatchesCommand extends Command
{
    protected $signature = 'matches:flag-overdue';

    protected $description = 'Flag regular-season matches that are past their deadline plus grace period and send admins a Discord digest.';

    public function handle(OverdueMatchOperations $overdueMatches): int
    {
        $flagged = $overdueMatches->flagOverdueSets();

        if ($flagged === []) {
            $this->info('No newly overdue matches.');

            return self::SUCCESS;
        }

        foreach ($flagged as $leagueId => $count) {
            $this->info("League {$leagueId}: flagged {$count} overdue ".($count === 1 ? 'match' : 'matches').'.');
        }

        return self::SUCCESS;
    }
}
