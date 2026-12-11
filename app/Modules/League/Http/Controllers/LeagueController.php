<?php

namespace App\Modules\League\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Requests\Draft\UpdateDraftConfigRequest;
use App\Http\Requests\Draft\UpdateDraftPickOrderRequest;
use App\Http\Requests\League\DropTeamFromLeagueRequest;
use App\Http\Requests\League\ReplaceTeamCoachRequest;
use App\Http\Requests\League\RemoveOwnerTeamRequest;
use App\Http\Requests\League\UpdateTeamAdminRequest;
use App\Http\Requests\Match\ReopenMatchSetRequest;
use App\Kernel\Contracts\LeagueHealthOperations;
use App\Kernel\Contracts\LeagueOperations;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

class LeagueController extends Controller
{
    public function index(LeagueOperations $leagueOperations): Response
    {
        return Inertia::render('league/LeagueIndex', $leagueOperations->indexPageProps());
    }

    public function show(int $league): RedirectResponse
    {
        return redirect()->route('leagues.dashboard', ['league' => $league]);
    }

    public function showDashboard(int $league, LeagueOperations $leagueOperations): Response
    {
        $userId = Auth::id();
        abort_if($userId === null, 403);

        return Inertia::render('league/LeagueOverview', $leagueOperations->overviewPageProps($league, (int) $userId));
    }

    public function showTeam(Request $request, int $league, LeagueOperations $leagueOperations): Response
    {
        $userId = Auth::id();
        abort_if($userId === null, 403);

        return Inertia::render(
            'league/LeagueTeam',
            $leagueOperations->dashboardPageProps(
                $league,
                (int) $userId,
                $request->filled('team') ? (int) $request->query('team') : null,
            ),
        );
    }

    public function showTeams(int $league, LeagueOperations $leagueOperations): Response
    {
        return Inertia::render('league/LeagueDetailTeams', $leagueOperations->teamsPageProps($league));
    }

    public function showSchedule(Request $request, int $league, LeagueOperations $leagueOperations): Response
    {
        $userId = Auth::id();
        abort_if($userId === null, 403);

        return Inertia::render(
            'league/LeagueDetailSchedule',
            $leagueOperations->schedulePageProps(
                $league,
                (int) $userId,
                $request->filled('team') ? (int) $request->query('team') : null,
                (string) $request->query('view', 'matches'),
            ),
        );
    }

    public function showStats(int $league, LeagueOperations $leagueOperations): Response
    {
        return Inertia::render('league/LeagueDetailStats', [
            ...$leagueOperations->statsPageProps($league),
            'killLeaders' => Inertia::defer($leagueOperations->statsKillLeadersLoader($league)),
        ]);
    }

    public function showDraft(int $league, LeagueOperations $leagueOperations): Response
    {
        return Inertia::render('league/LeagueDetailDraft', $leagueOperations->draftPageProps($league));
    }

    public function createEditShow(Request $request, LeagueOperations $leagueOperations): Response
    {
        $this->authorizeEditingExistingLeague($request, $leagueOperations);

        return Inertia::render('league/LeagueCreateEdit', $leagueOperations->createEditPageProps($request));
    }

    public function create(Request $request, LeagueOperations $leagueOperations): RedirectResponse
    {
        $this->authorizeEditingExistingLeague($request, $leagueOperations);

        $leagueId = $leagueOperations->createOrEditLeague($request);

        return redirect()->route('leagues.dashboard', ['league' => $leagueId]);
    }

    public function showAdmin(int $league, LeagueOperations $leagueOperations): RedirectResponse
    {
        $userId = Auth::id();
        abort_if($userId === null, 403);

        $leagueOperations->assertAdmin($league, (int) $userId);

        return redirect()->route('leagues.admin.league-admins', ['league' => $league]);
    }

    public function showAdminMatchConfig(int $league, LeagueOperations $leagueOperations): Response
    {
        $userId = Auth::id();
        abort_if($userId === null, 403);

        return Inertia::render(
            'league/admin/MatchConfig',
            $leagueOperations->adminMatchConfigPageProps($league, (int) $userId),
        );
    }

    public function showAdminDiscord(int $league, LeagueOperations $leagueOperations): Response
    {
        $userId = Auth::id();
        abort_if($userId === null, 403);

        return Inertia::render(
            'league/admin/Discord',
            $leagueOperations->adminDiscordPageProps($league, (int) $userId),
        );
    }

    public function showAdminTrades(int $league, LeagueOperations $leagueOperations): Response
    {
        $userId = Auth::id();
        abort_if($userId === null, 403);

        return Inertia::render(
            'league/admin/Trades',
            $leagueOperations->adminTradesPageProps($league, (int) $userId),
        );
    }

    public function showAdminWinner(int $league, LeagueOperations $leagueOperations): Response
    {
        $userId = Auth::id();
        abort_if($userId === null, 403);

        return Inertia::render(
            'league/admin/Winner',
            $leagueOperations->adminWinnerPageProps($league, (int) $userId),
        );
    }

    public function showAdminReopenMatch(int $league, LeagueOperations $leagueOperations): Response
    {
        $userId = Auth::id();
        abort_if($userId === null, 403);

        return Inertia::render(
            'league/admin/ReopenMatch',
            $leagueOperations->adminReopenMatchPageProps($league, (int) $userId),
        );
    }

    public function showAdminDraft(int $league, LeagueOperations $leagueOperations): Response
    {
        $userId = Auth::id();
        abort_if($userId === null, 403);

        return Inertia::render(
            'league/admin/DraftSettings',
            $leagueOperations->adminDraftPageProps($league, (int) $userId),
        );
    }

    public function showAdminLeagueAdmins(int $league, LeagueOperations $leagueOperations, LeagueHealthOperations $leagueHealth): Response
    {
        $userId = Auth::id();
        abort_if($userId === null, 403);

        return Inertia::render('league/admin/LeagueAdmins', [
            ...$leagueOperations->adminLeagueAdminsPageProps($league, (int) $userId),
            'attentionItems' => Inertia::defer(fn (): array => $leagueHealth->attentionItems($league)),
        ]);
    }

    public function updateDraftConfig(UpdateDraftConfigRequest $request, int $league, LeagueOperations $leagueOperations): RedirectResponse
    {
        $leagueOperations->updateDraftConfig($league, $request);

        return back()->with('success', 'Draft configuration saved.');
    }

    public function updateDraftPickOrder(UpdateDraftPickOrderRequest $request, int $league, LeagueOperations $leagueOperations): RedirectResponse
    {
        /** @var list<int> $ids */
        $ids = array_map(fn ($id) => (int) $id, $request->validated('team_ids'));
        /** @var list<int> $lockedIds */
        $lockedIds = array_map(fn ($id) => (int) $id, $request->validated('locked_team_ids', []));
        $leagueOperations->updateDraftPickOrder($league, $ids, $lockedIds);

        return back()->with('success', 'Pick order saved.');
    }

    public function updateTeamAdmin(UpdateTeamAdminRequest $request, int $league, LeagueOperations $leagueOperations): RedirectResponse
    {
        $leagueOperations->updateTeamAdmin(
            $league,
            $request->integer('team_id'),
            $request->boolean('admin_flag'),
        );

        return back()->with('success', 'Admin access updated.');
    }

    public function dropTeamFromLeague(DropTeamFromLeagueRequest $request, int $league, LeagueOperations $leagueOperations): RedirectResponse
    {
        $summary = $leagueOperations->dropTeamFromLeague(
            $league,
            $request->integer('team_id'),
            forfeitPlayedSets: $request->input('played_sets') === 'forfeit',
            reason: $request->validated('reason'),
            notifyDiscord: $request->boolean('notify_discord', true),
            actorUserId: Auth::id(),
        );

        $forfeits = $summary['forfeited_unplayed'] + $summary['forfeited_played'];
        $message = "Team withdrawn. {$forfeits} ".($forfeits === 1 ? 'match was' : 'matches were').' recorded as forfeit wins for their opponents';
        $message .= $summary['kept_played'] > 0 ? " and {$summary['kept_played']} played ".($summary['kept_played'] === 1 ? 'match stands' : 'matches stand').'.' : '.';
        $message .= " {$summary['pokemon_released']} Pokémon returned to free agency.";
        if ($summary['playoff'] === 'walkover') {
            $message .= ' Their playoff opponent advances by walkover.';
        }

        return back()->with('success', $message);
    }

    public function replaceTeamCoach(ReplaceTeamCoachRequest $request, int $league, LeagueOperations $leagueOperations): RedirectResponse
    {
        $leagueOperations->replaceTeamCoach(
            $league,
            $request->integer('team_id'),
            $request->integer('user_id'),
            newTeamName: $request->validated('team_name'),
            reason: $request->validated('reason'),
            notifyDiscord: $request->boolean('notify_discord', true),
            actorUserId: Auth::id(),
        );

        return back()->with('success', 'The new coach now runs this team. Roster, record and schedule carried over.');
    }

    public function removeOwnerTeam(RemoveOwnerTeamRequest $request, int $league, LeagueOperations $leagueOperations): RedirectResponse
    {
        $leagueOperations->removeOwnerTeam($league);

        return back()->with('success', 'Your team was removed. You still run this league as commissioner.');
    }

    public function reopenMatchSet(ReopenMatchSetRequest $request, int $league, LeagueOperations $leagueOperations): RedirectResponse
    {
        $leagueOperations->reopenMatchSet($league, $request->integer('set_id'));

        return redirect()
            ->route('leagues.admin.reopen-match', ['league' => $league])
            ->with('success', 'Match reopened. Standings were updated; coaches can submit a new result.');
    }

    public function updateDiscordWebhook(Request $request, int $league, LeagueOperations $leagueOperations): RedirectResponse
    {
        $leagueOperations->updateDiscordWebhook($league, $request);

        return back();
    }

    public function updateTradeDeadline(Request $request, int $league, LeagueOperations $leagueOperations): RedirectResponse
    {
        $userId = Auth::id();
        abort_if($userId === null, 403);

        $leagueOperations->updateTradeDeadline($league, (int) $userId, $request);

        $deadline = $request->input('trade_deadline_at');

        return back()->with('success', $deadline ? 'Trade deadline saved.' : 'Trade deadline cleared.');
    }

    public function updateFreeTradeWindow(Request $request, int $league, LeagueOperations $leagueOperations): RedirectResponse
    {
        $userId = Auth::id();
        abort_if($userId === null, 403);

        $leagueOperations->updateFreeTradeWindow($league, (int) $userId, $request);

        return back()->with('success', 'Free trade window updated.');
    }

    public function cancelLeague(int $league, LeagueOperations $leagueOperations): RedirectResponse
    {
        $userId = Auth::id();
        abort_if($userId === null, 403);

        $result = $leagueOperations->cancelLeague($league, (int) $userId);

        if (isset($result['errors'])) {
            return back()->withErrors($result['errors']);
        }

        return redirect($result['redirect'] ?? route('leagues.index'))
            ->with('success', 'League has been cancelled.');
    }

    public function startRegularSeason(int $league, LeagueOperations $leagueOperations): RedirectResponse
    {
        $userId = Auth::id();
        abort_if($userId === null, 403);

        $result = $leagueOperations->startRegularSeason($league, (int) $userId);

        if (isset($result['errors'])) {
            return back()->withErrors($result['errors']);
        }

        return back()->with('success', 'Regular season has started.');
    }

    public function startPlayoffs(int $league, LeagueOperations $leagueOperations): RedirectResponse
    {
        $userId = Auth::id();
        abort_if($userId === null, 403);

        $result = $leagueOperations->startPlayoffs($league, (int) $userId);

        if (isset($result['errors'])) {
            return back()->withErrors($result['errors']);
        }

        return back()->with('success', 'Playoffs have started. The bracket is now live.');
    }

    public function finalizeRegularSeason(int $league, LeagueOperations $leagueOperations): RedirectResponse
    {
        $userId = Auth::id();
        abort_if($userId === null, 403);

        $result = $leagueOperations->finalizeRegularSeason($league, (int) $userId);

        if (isset($result['errors'])) {
            return back()->withErrors($result['errors']);
        }

        return back()->with('success', $result['success'] ?? 'League finalized.');
    }

    /**
     * The create-edit page and POST /leagues also edit an existing league when given a league_id,
     * which only that league's admins may do.
     */
    private function authorizeEditingExistingLeague(Request $request, LeagueOperations $leagueOperations): void
    {
        $leagueId = $request->integer('league_id');

        if ($leagueId <= 0) {
            return;
        }

        $userId = Auth::id();
        abort_if($userId === null, 403);

        $leagueOperations->assertAdmin($leagueId, $userId);
    }
}
