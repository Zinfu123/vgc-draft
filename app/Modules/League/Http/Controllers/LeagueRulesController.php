<?php

namespace App\Modules\League\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Requests\League\DeleteLeagueRuleSectionRequest;
use App\Http\Requests\League\MoveLeagueRuleSectionRequest;
use App\Http\Requests\League\PublishLeagueRulesRequest;
use App\Http\Requests\League\SaveLeagueRuleSectionRequest;
use App\Kernel\Contracts\LeagueRulesOperations;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

class LeagueRulesController extends Controller
{
    public function show(int $league, LeagueRulesOperations $rules): Response
    {
        return Inertia::render('league/LeagueRules', $rules->rulesPageProps($league));
    }

    public function admin(int $league, LeagueRulesOperations $rules): Response
    {
        $userId = Auth::id();
        abort_if($userId === null, 403);

        return Inertia::render('league/admin/LeagueRulesEditor', $rules->adminPageProps($league, (int) $userId));
    }

    public function store(SaveLeagueRuleSectionRequest $request, int $league, LeagueRulesOperations $rules): RedirectResponse
    {
        $rules->saveSection($league, null, $request->validated());

        return back()->with('success', 'Section added.');
    }

    public function update(SaveLeagueRuleSectionRequest $request, int $league, int $section, LeagueRulesOperations $rules): RedirectResponse
    {
        $rules->saveSection($league, $section, $request->validated());

        return back()->with('success', 'Section saved.');
    }

    public function destroy(DeleteLeagueRuleSectionRequest $request, int $league, int $section, LeagueRulesOperations $rules): RedirectResponse
    {
        $rules->deleteSection($league, $section);

        return back()->with('success', 'Section removed.');
    }

    public function move(MoveLeagueRuleSectionRequest $request, int $league, int $section, LeagueRulesOperations $rules): RedirectResponse
    {
        $rules->moveSection($league, $section, $request->string('direction')->toString());

        return back();
    }

    public function publish(PublishLeagueRulesRequest $request, int $league, LeagueRulesOperations $rules): RedirectResponse
    {
        $version = $rules->publish($league, (int) $request->user()->id, $request->input('note'), $request->boolean('post_to_discord'));

        return back()->with('success', "Rules version {$version} published.");
    }
}
