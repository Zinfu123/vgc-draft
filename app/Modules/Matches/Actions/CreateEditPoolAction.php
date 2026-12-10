<?php

namespace App\Modules\Matches\Actions;

/* Define Models */
use App\Modules\Matches\Models\MatchConfig;
use App\Modules\Matches\Models\Pool;
use Illuminate\Validation\ValidationException;

/* End Define Models */

/* Define Dependencies */
/* End Define Dependencies */

class CreateEditPoolAction
{
    public function __invoke($data)
    {
        $matchConfig = MatchConfig::where('league_id', $data['league_id'])->select('id', 'number_of_pools')->first();

        if (! $matchConfig) {
            throw ValidationException::withMessages(['pools' => 'Match config not found for this league. Please create a match config first.']);
        }

        $poolcount = Pool::where('league_id', $data['league_id'])->count();
        if ($poolcount >= $matchConfig->number_of_pools) {
            throw ValidationException::withMessages(['pools' => 'All pools already created for this league.']);
        }
        $numberOfPools = $matchConfig->number_of_pools - $poolcount;
        $match_config_id = $matchConfig->id;
        if ($data['command'] == 'create') {
            $pools = [];
            for ($i = 0; $i < $numberOfPools; $i++) {
                $pool = Pool::create([
                    'match_config_id' => $match_config_id,
                    'league_id' => $data['league_id'],
                    'name' => 'Pool '.($poolcount + $i + 1),
                ]);
                $pools[] = $pool;
            }

            return $pools;
        }
    }
}
