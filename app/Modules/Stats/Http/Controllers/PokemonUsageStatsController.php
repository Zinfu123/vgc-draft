<?php

namespace App\Modules\Stats\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Kernel\Contracts\UsageStatsPages;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PokemonUsageStatsController extends Controller
{
    public function index(Request $request, UsageStatsPages $usageStatsPages): Response
    {
        return Inertia::render('usage-stats/Index', $usageStatsPages->indexPageProps($request->string('regulation')->toString()));
    }

    public function show(Request $request, int $pokedex_id, UsageStatsPages $usageStatsPages): Response
    {
        $props = $usageStatsPages->showPageProps($pokedex_id, $request->string('regulation')->toString());
        abort_if($props === null, 404);

        return Inertia::render('usage-stats/Show', $props);
    }
}
