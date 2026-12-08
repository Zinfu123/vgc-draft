<?php

namespace App\Console\Commands;

use App\Kernel\Contracts\SeasonWrapUpOperations;
use Illuminate\Console\Command;

class WrapUpCompletedSeasonsCommand extends Command
{
    protected $signature = 'leagues:wrap-up-seasons';

    protected $description = 'Finalize or start playoffs for leagues whose regular-season matches have all been reported.';

    public function handle(SeasonWrapUpOperations $seasonWrapUp): int
    {
        $outcomes = $seasonWrapUp->wrapUpCompletedSeasons();

        if ($outcomes === []) {
            $this->info('No leagues have finished their regular season.');

            return self::SUCCESS;
        }

        foreach ($outcomes as $leagueId => $outcome) {
            $this->info("League {$leagueId}: {$outcome}");
        }

        return self::SUCCESS;
    }
}
