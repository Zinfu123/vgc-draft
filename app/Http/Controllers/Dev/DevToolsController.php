<?php

namespace App\Http\Controllers\Dev;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\League\Models\League;
use App\Modules\Teams\Models\Team;
use App\Support\DevTools\DevTools;
use App\Support\DevTools\DraftAutopilot;
use App\Support\DevTools\TestUserProvisioner;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Dev-only page for end-to-end testing: create test coaches, sign in as them,
 * fill a test league with teams and fast-forward its draft.
 */
class DevToolsController extends Controller
{
    public function index(Request $request, TestUserProvisioner $provisioner): Response
    {
        if ($request->user()?->can('site-admin')) {
            $request->session()->put(DevTools::SESSION_UNLOCKED, true);
        }

        $unlocked = (bool) $request->session()->get(DevTools::SESSION_UNLOCKED, false);

        return Inertia::render('dev/DevTools', [
            'unlocked' => $unlocked,
            'tokenConfigured' => (string) config('dev_tools.token', '') !== '',
            'emailDomain' => DevTools::emailDomain(),
            'currentUser' => $request->user()?->only(['id', 'name', 'email']),
            'currentUserIsTest' => DevTools::isTestUser($request->user()),
            'testUsers' => $unlocked ? $this->testUserRows($provisioner) : [],
            'leagues' => $unlocked ? $this->leagueRows() : [],
        ]);
    }

    public function unlock(Request $request): RedirectResponse
    {
        $validated = $request->validate(['token' => ['required', 'string']]);

        if (! DevTools::tokenMatches($validated['token'])) {
            throw ValidationException::withMessages(['token' => 'That token does not match DEV_TOOLS_TOKEN.']);
        }

        $request->session()->put(DevTools::SESSION_UNLOCKED, true);

        return redirect()->route('dev-tools.index')->with('success', 'Dev tools unlocked for this browser session.');
    }

    public function createUsers(Request $request, TestUserProvisioner $provisioner): RedirectResponse
    {
        $validated = $request->validate(['count' => ['required', 'integer', 'min:1', 'max:32']]);

        $users = $provisioner->createUsers((int) $validated['count']);

        return back()->with('success', 'Created '.$users->count().' test users.');
    }

    public function loginAs(Request $request, User $user): RedirectResponse
    {
        abort_unless(DevTools::isTestUser($user), 403, 'Dev tools can only sign in as test users.');

        $operatorId = $request->session()->get(DevTools::SESSION_OPERATOR);
        if ($operatorId === null && $request->user() !== null && ! DevTools::isTestUser($request->user())) {
            $request->session()->put(DevTools::SESSION_OPERATOR, $request->user()->id);
        }

        Auth::login($user);
        $request->session()->regenerate();
        $request->session()->put(DevTools::SESSION_UNLOCKED, true);

        $redirect = (string) $request->input('redirect', '');
        if ($redirect !== '' && str_starts_with($redirect, '/') && ! str_starts_with($redirect, '//')) {
            return redirect($redirect)->with('success', 'Signed in as '.$user->name.'.');
        }

        return redirect()->route('dev-tools.index')->with('success', 'Signed in as '.$user->name.'.');
    }

    public function signOut(Request $request): RedirectResponse
    {
        $operatorId = $request->session()->get(DevTools::SESSION_OPERATOR);
        $operator = $operatorId ? User::query()->find($operatorId) : null;

        if ($operator !== null) {
            Auth::login($operator);
        } else {
            Auth::guard('web')->logout();
        }

        $request->session()->regenerate();
        $request->session()->forget(DevTools::SESSION_OPERATOR);
        $request->session()->put(DevTools::SESSION_UNLOCKED, true);

        return redirect()->route('dev-tools.index')->with('success', $operator ? 'Back to '.$operator->name.'.' : 'Signed out of the test user.');
    }

    public function fillLeague(Request $request, League $league, TestUserProvisioner $provisioner): RedirectResponse
    {
        $validated = $request->validate(['count' => ['required', 'integer', 'min:1', 'max:32']]);
        $this->assertNoWebhooks($request, $league);

        $teams = $provisioner->fillLeague($league, (int) $validated['count']);

        return back()->with('success', 'Added '.$teams->count().' test teams to '.$league->name.'.');
    }

    public function autoDraft(Request $request, League $league, DraftAutopilot $autopilot): RedirectResponse
    {
        $validated = $request->validate(['actions' => ['required', 'integer', 'min:1', 'max:500']]);
        $this->assertNoWebhooks($request, $league);

        $summary = $autopilot->run((int) $league->id, (int) $validated['actions']);

        return back()->with('success', sprintf(
            'Autodraft made %d picks, %d bans and %d skips, then stopped: %s.',
            $summary['picks'],
            $summary['bans'],
            $summary['skips'],
            $summary['stopped_because'],
        ));
    }

    /**
     * Dev sends real Discord posts, so test helpers refuse to touch a league
     * that still has a webhook unless the operator asks to clear it.
     */
    private function assertNoWebhooks(Request $request, League $league): void
    {
        $hasWebhook = filled($league->discord_webhook_url) || filled($league->discord_replay_webhook_url);

        if ($hasWebhook && ! $request->boolean('clear_webhooks')) {
            throw ValidationException::withMessages([
                'league_id' => 'This league has a Discord webhook. Tick "Remove Discord webhooks" to clear them first.',
            ]);
        }

        if ($hasWebhook) {
            $league->forceFill(['discord_webhook_url' => null, 'discord_replay_webhook_url' => null])->save();
        }
    }

    /**
     * @return list<array{id: int, name: string, email: string, teams: int}>
     */
    private function testUserRows(TestUserProvisioner $provisioner): array
    {
        $users = $provisioner->testUsers();
        $teamCounts = Team::query()->whereIn('user_id', $users->pluck('id'))
            ->selectRaw('user_id, count(*) as aggregate')->groupBy('user_id')->pluck('aggregate', 'user_id');

        return $users->map(fn (User $user): array => [
            'id' => (int) $user->id,
            'name' => (string) $user->name,
            'email' => (string) $user->email,
            'teams' => (int) ($teamCounts[$user->id] ?? 0),
        ])->values()->all();
    }

    /**
     * @return list<array{id: int, name: string, status: string, teams: int, has_webhook: bool}>
     */
    private function leagueRows(): array
    {
        return League::query()->withCount('teams')->orderByDesc('id')->limit(30)->get()
            ->map(fn (League $league): array => [
                'id' => (int) $league->id,
                'name' => (string) $league->name,
                'status' => $league->status?->name ?? 'Unknown',
                'teams' => (int) $league->teams_count,
                'has_webhook' => filled($league->discord_webhook_url) || filled($league->discord_replay_webhook_url),
            ])->values()->all();
    }
}
