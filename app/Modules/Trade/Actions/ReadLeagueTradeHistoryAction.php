<?php

namespace App\Modules\Trade\Actions;

use App\Modules\Trade\Models\Trade;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;

class ReadLeagueTradeHistoryAction
{
    public function __construct(private LoadTradeDetailsAction $loadTradeDetails) {}

    /**
     * Latest accepted trades and free-agency moves in the league, newest first.
     *
     * @return EloquentCollection<int, Trade>
     */
    public function __invoke(int $leagueId, int $limit = 80): EloquentCollection
    {
        $trades = Trade::query()
            ->where('league_id', $leagueId)
            ->where('status', 'accepted')
            ->latest()
            ->take($limit)
            ->get();

        return ($this->loadTradeDetails)($trades);
    }
}
