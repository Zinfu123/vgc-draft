<?php

namespace App\Modules\Matches\Actions;

use App\Modules\Matches\Models\Pool;
use App\Modules\Matches\Models\Set;
use App\Modules\Teams\Models\Team;

/**
 * Builds the regular season schedule when a season starts, so commissioners don't have to click Create Sets.
 */
class CreateSeasonSetsAction
{
    public function __construct(
        private CreateEditSetsAction $createEditSetsAction,
    ) {}

    /**
     * Creates the round robin sets for every active pool. Does nothing when the league already has
     * regular season sets or no active pool. Returns how many sets were created.
     */
    public function __invoke(int $leagueId): int
    {
        if ($this->hasRegularSeasonSets($leagueId)) {
            return 0;
        }

        $firstPool = Pool::query()->where('league_id', $leagueId)->where('status', 1)->orderBy('id')->first();

        if ($firstPool === null) {
            return 0;
        }

        Team::query()
            ->where('league_id', $leagueId)
            ->whereNull('dropped_at')
            ->whereNull('pool_id')
            ->update(['pool_id' => $firstPool->id]);

        ($this->createEditSetsAction)(['league_id' => $leagueId, 'command' => 'create']);

        return Set::query()->where('league_id', $leagueId)->whereNull('playoff_match_id')->count();
    }

    public function hasRegularSeasonSets(int $leagueId): bool
    {
        return Set::query()->where('league_id', $leagueId)->whereNull('playoff_match_id')->exists();
    }
}
