<?php

namespace App\Modules\League\Actions;

use App\Modules\Draft\Models\Draft;
use App\Modules\League\Enums\LeagueStagingStatus;
use App\Modules\League\Enums\LeagueStatus;
use App\Modules\League\Models\League;
use App\Modules\Matches\Actions\CreateSeasonSetsAction;
use Illuminate\Support\Facades\DB;

class StartRegularSeasonAction
{
    public function __construct(
        private CreateSeasonSetsAction $createSeasonSetsAction,
    ) {}

    /**
     * Moves a league whose draft is done into the regular season, opens the free trade window
     * and creates the season's sets.
     */
    public function __invoke(League $league): bool
    {
        if ($league->status !== LeagueStatus::Staging) {
            return false;
        }

        if (! $this->draftIsComplete($league)) {
            return false;
        }

        DB::transaction(function () use ($league): void {
            $league->status = LeagueStatus::RegularSeason;
            $league->staging_sub_status = null;
            $league->regular_season_started_at = now();
            $league->save();

            ($this->createSeasonSetsAction)($league->id);
        });

        return true;
    }

    private function draftIsComplete(League $league): bool
    {
        if ($league->staging_sub_status === LeagueStagingStatus::FreeTradeWindow) {
            return true;
        }

        return Draft::query()
            ->where('league_id', $league->id)
            ->where('status', 0)
            ->exists();
    }
}
