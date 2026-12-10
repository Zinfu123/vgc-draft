<?php

namespace App\Modules\Trade\Support;

use App\Modules\Draft\Models\DraftConfig;
use App\Modules\League\Models\LeaguePokemon;
use App\Modules\Teams\Models\Team;
use Illuminate\Validation\ValidationException;

/**
 * Keeps a team's roster within the league's point limit (draft_config.draft_points) after a trade.
 */
class RosterPointCap
{
    /**
     * Throws when the team's roster cost after giving and receiving these Pokémon would go over the league limit.
     *
     * @param  array<int, int|string>  $givingIds
     * @param  array<int, int|string>  $receivingIds
     */
    public static function assertWithinCap(Team $team, int $leagueId, array $givingIds, array $receivingIds, string $errorKey = 'trade'): void
    {
        $limit = (int) (DraftConfig::query()->where('league_id', $leagueId)->value('draft_points') ?? 0);

        if ($limit <= 0) {
            return;
        }

        $currentTotal = (int) LeaguePokemon::query()
            ->where('league_id', $leagueId)
            ->where('drafted_by', $team->id)
            ->sum('cost');

        $givingTotal = count($givingIds) > 0
            ? (int) LeaguePokemon::query()->where('league_id', $leagueId)->whereIn('id', $givingIds)->sum('cost')
            : 0;

        $receivingTotal = count($receivingIds) > 0
            ? (int) LeaguePokemon::query()->where('league_id', $leagueId)->whereIn('id', $receivingIds)->sum('cost')
            : 0;

        $afterTrade = $currentTotal - $givingTotal + $receivingTotal;

        if ($afterTrade > $limit && $afterTrade > $currentTotal) {
            throw ValidationException::withMessages([
                $errorKey => "This trade would put {$team->name} at {$afterTrade} points, over the league limit of {$limit}.",
            ]);
        }
    }
}
