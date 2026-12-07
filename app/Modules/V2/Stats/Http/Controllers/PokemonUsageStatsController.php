<?php

namespace App\Modules\V2\Stats\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Kernel\Contracts\UsageStatsPages;
use Inertia\Inertia;
use Inertia\Response;

class PokemonUsageStatsController extends Controller
{
    public function index(UsageStatsPages $usageStatsPages): Response
    {
        return Inertia::render('usage-stats/Index', $usageStatsPages->indexPageProps());
    }

    public function show(int $pokedex_id, UsageStatsPages $usageStatsPages): Response
    {
        $props = $usageStatsPages->showPageProps($pokedex_id);
        abort_if($props === null, 404);

        return Inertia::render('usage-stats/Show', $props);
    }
}
