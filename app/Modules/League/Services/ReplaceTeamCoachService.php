<?php

namespace App\Modules\League\Services;

use App\Models\User;
use App\Modules\League\Models\League;
use App\Modules\Teams\Models\Team;
use App\Modules\Trade\Models\Trade;
use App\Notifications\CoachReplacedNotification;
use Illuminate\Support\Facades\DB;

/**
 * Hands an active team to a replacement coach mid-season. The roster, record, schedule and draft points stay with
 * the team; only the coach changes. Pending trade offers are cancelled so the new coach starts with a clean slate.
 */
class ReplaceTeamCoachService
{
    public function __invoke(
        Team $team,
        User $newCoach,
        ?string $newTeamName = null,
        ?int $actorUserId = null,
        ?string $reason = null,
        bool $notifyDiscord = true,
    ): void {
        $previousCoach = $team->user;
        $previousTeamName = (string) $team->name;

        DB::transaction(function () use ($team, $newCoach, $newTeamName): void {
            Trade::query()
                ->where('league_id', $team->league_id)
                ->where('status', 'pending')
                ->where(function ($query) use ($team): void {
                    $query->where('requesting_team_id', $team->id)->orWhere('target_team_id', $team->id);
                })
                ->update(['status' => 'cancelled']);

            $team->user_id = $newCoach->id;
            $team->admin_flag = 0;
            $team->rules_version_accepted = null;
            $team->showdown_username = $newCoach->showdown_username;
            if ($newTeamName !== null && trim($newTeamName) !== '') {
                $team->name = trim($newTeamName);
            }
            $team->save();
        });

        activity()
            ->performedOn($team)
            ->causedBy($actorUserId !== null ? User::query()->find($actorUserId) : null)
            ->withProperties([
                'league_id' => (int) $team->league_id,
                'previous_coach_user_id' => $previousCoach?->id,
                'new_coach_user_id' => $newCoach->id,
                'previous_team_name' => $previousTeamName,
                'reason' => $reason,
            ])
            ->log('Team handed to replacement coach');

        $league = League::query()->find($team->league_id);
        if ($notifyDiscord && $league !== null) {
            $league->notify(new CoachReplacedNotification(
                leagueName: (string) $league->name,
                teamName: (string) $team->name,
                previousCoachName: $previousCoach?->name,
                newCoachName: (string) $newCoach->name,
                url: route('leagues.rosters', ['league' => $league->id]),
            ));
        }
    }
}
