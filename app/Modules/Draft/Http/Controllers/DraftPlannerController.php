<?php

namespace App\Modules\Draft\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Requests\Draft\SaveDraftPlanRequest;
use App\Kernel\Contracts\DraftPlannerOperations;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DraftPlannerController extends Controller
{
    public function show(Request $request, int $league, DraftPlannerOperations $planner): Response
    {
        $props = $planner->pageProps((int) $request->user()->id, $league);
        abort_if($props === null, 403, 'Only coaches in this league can use its draft planner.');

        return Inertia::render('league/LeagueDraftPlanner', [
            ...$props,
            'selected_plan_id' => $request->integer('plan') ?: null,
        ]);
    }

    public function store(SaveDraftPlanRequest $request, int $league, DraftPlannerOperations $planner): RedirectResponse
    {
        $planId = $planner->savePlan((int) $request->user()->id, $league, null, $request->planData());

        return redirect()->route('leagues.draft-planner', ['league' => $league, 'plan' => $planId]);
    }

    public function update(SaveDraftPlanRequest $request, int $league, int $plan, DraftPlannerOperations $planner): RedirectResponse
    {
        $planId = $planner->savePlan((int) $request->user()->id, $league, $plan, $request->planData());

        return redirect()->route('leagues.draft-planner', ['league' => $league, 'plan' => $planId]);
    }

    public function destroy(Request $request, int $league, int $plan, DraftPlannerOperations $planner): RedirectResponse
    {
        $planner->deletePlan((int) $request->user()->id, $league, $plan);

        return redirect()->route('leagues.draft-planner', ['league' => $league]);
    }

    public function copyToWishlist(Request $request, int $league, int $plan, DraftPlannerOperations $planner): RedirectResponse
    {
        $added = $planner->copyPlanToWishlist((int) $request->user()->id, $league, $plan);

        return redirect()
            ->route('leagues.draft-planner', ['league' => $league, 'plan' => $plan])
            ->with('success', $added === 1 ? 'Added 1 Pokémon to your wishlist.' : "Added {$added} Pokémon to your wishlist.");
    }
}
