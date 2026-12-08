<?php

namespace App\Modules\Trade\Actions;

use App\Modules\Trade\Models\Trade;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;

/**
 * Loads the teams and Pokemon shown on trade cards for any number of trades at once.
 *
 * Offered and requested Pokemon live in the same table, so they are loaded through one
 * `tradePokemon` chain and split by direction, instead of running the chain twice.
 */
class LoadTradeDetailsAction
{
    /**
     * @param  EloquentCollection<int, Trade>  $trades
     * @return EloquentCollection<int, Trade>
     */
    public function __invoke(EloquentCollection $trades): EloquentCollection
    {
        if ($trades->isEmpty()) {
            return $trades;
        }

        $trades->load([
            'requestingTeam:id,name,user_id',
            'targetTeam:id,name,user_id',
            'tradePokemon.leaguePokemon.pokemon:id,name,sprite_url',
        ]);

        foreach ($trades as $trade) {
            $trade->setRelation('offeredPokemon', $trade->tradePokemon->where('direction', 'offered')->values());
            $trade->setRelation('requestedPokemon', $trade->tradePokemon->where('direction', 'requested')->values());
            $trade->unsetRelation('tradePokemon');
        }

        return $trades;
    }
}
