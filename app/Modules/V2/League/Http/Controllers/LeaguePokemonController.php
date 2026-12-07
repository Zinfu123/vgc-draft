<?php

namespace App\Modules\V2\League\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Requests\League\ImportLeaguePokemonCsvRequest;
use App\Kernel\Contracts\LeaguePoolPages;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class LeaguePokemonController extends Controller
{
    public function read(Request $request, int $league, LeaguePoolPages $leaguePoolPages): Response
    {
        $userId = $request->user()?->id;
        abort_if($userId === null, 403);

        return Inertia::render('league/LeaguePokemonPage', $leaguePoolPages->pokemonPageProps($league, (int) $userId));
    }

    public function create(ImportLeaguePokemonCsvRequest $request, LeaguePoolPages $leaguePoolPages): RedirectResponse
    {
        $leagueId = (int) $request->validated('league_id');

        $leaguePoolPages->importPoolCsv($leagueId, $request->file('csv_file'));

        return redirect()->route('leagues.admin.pokemon-pool', ['league' => $leagueId])
            ->with('success', 'CSV import completed.');
    }
}
