<?php

namespace App\Modules\V2\League\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Requests\Match\AwardForfeitRequest;
use App\Http\Requests\Match\ExtendSetDeadlineRequest;
use App\Http\Requests\Match\UpdateOverdueGraceDaysRequest;
use App\Kernel\Contracts\OverdueMatchOperations;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

class OverdueMatchController extends Controller
{
    public function show(int $league, OverdueMatchOperations $overdueMatches): Response
    {
        $userId = Auth::id();
        abort_if($userId === null, 403);

        return Inertia::render(
            'league/admin/OverdueMatches',
            $overdueMatches->adminPageProps($league, (int) $userId),
        );
    }

    public function forfeit(AwardForfeitRequest $request, int $league, OverdueMatchOperations $overdueMatches): RedirectResponse
    {
        $result = $overdueMatches->awardForfeit($league, $request->integer('set_id'), $request->integer('winner_team_id'));

        if (isset($result['errors'])) {
            return back()->withErrors($result['errors']);
        }

        return back()->with('success', 'Forfeit recorded and standings updated.');
    }

    public function extend(ExtendSetDeadlineRequest $request, int $league, OverdueMatchOperations $overdueMatches): RedirectResponse
    {
        $result = $overdueMatches->extendDeadline($league, $request->integer('set_id'), $request->integer('days'));

        if (isset($result['errors'])) {
            return back()->withErrors($result['errors']);
        }

        return back()->with('success', 'Deadline extended.');
    }

    public function updateGraceDays(UpdateOverdueGraceDaysRequest $request, int $league, OverdueMatchOperations $overdueMatches): RedirectResponse
    {
        $result = $overdueMatches->updateGraceDays($league, $request->integer('grace_days'));

        if (isset($result['errors'])) {
            return back()->withErrors($result['errors']);
        }

        return back()->with('success', 'Grace period updated.');
    }
}
