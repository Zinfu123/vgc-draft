<?php

namespace App\Modules\V2\Matches\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Requests\Match\ManageLeagueMatchSetupRequest;
use App\Kernel\Contracts\PoolOperations;
use Illuminate\Http\RedirectResponse;

class PoolController extends Controller
{
    public function create(ManageLeagueMatchSetupRequest $request, PoolOperations $poolOperations): RedirectResponse
    {
        $leagueId = $poolOperations->createPools($request->leagueId());

        return redirect()->route('leagues.detail', ['league' => $leagueId]);
    }

    public function assignTeamsToPools(ManageLeagueMatchSetupRequest $request, PoolOperations $poolOperations): RedirectResponse
    {
        $leagueId = $poolOperations->assignTeamsToPools($request->leagueId());

        return redirect()->route('leagues.detail', ['league' => $leagueId]);
    }
}
