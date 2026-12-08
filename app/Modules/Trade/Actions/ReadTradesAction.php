<?php

namespace App\Modules\Trade\Actions;

use App\Modules\Trade\Models\Trade;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;

class ReadTradesAction
{
    public function __construct(private LoadTradeDetailsAction $loadTradeDetails) {}

    /**
     * @param  array{league_id: int, team_id: int}  $data
     * @return EloquentCollection<int, Trade>
     */
    public function __invoke(array $data): EloquentCollection
    {
        $trades = Trade::where('league_id', $data['league_id'])
            ->where(function ($query) use ($data) {
                $query->where('requesting_team_id', $data['team_id'])
                    ->orWhere('target_team_id', $data['team_id']);
            })
            ->latest()
            ->get();

        return ($this->loadTradeDetails)($trades);
    }
}
