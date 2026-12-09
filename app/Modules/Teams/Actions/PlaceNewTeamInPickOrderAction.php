<?php

namespace App\Modules\Teams\Actions;

use App\Modules\Draft\Models\Draft;
use App\Modules\Teams\Models\Team;
use Illuminate\Support\Facades\DB;

/**
 * Puts a team that just joined at the first open pick instead of the last one.
 *
 * Teams whose pick spot the commissioner locked keep it; every other team
 * moves down one spot to make room. Once a draft exists the order is fixed,
 * so the team stays at the end.
 */
class PlaceNewTeamInPickOrderAction
{
    public function __invoke(Team $newTeam): void
    {
        if (Draft::query()->where('league_id', $newTeam->league_id)->exists()) {
            return;
        }

        DB::transaction(function () use ($newTeam): void {
            $otherTeams = Team::query()
                ->where('league_id', $newTeam->league_id)
                ->whereNull('dropped_at')
                ->whereKeyNot($newTeam->id)
                ->orderBy('pick_position')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $slotCount = $otherTeams->count() + 1;

            /** @var array<int, Team> $lockedBySlot */
            $lockedBySlot = [];
            /** @var list<Team> $movable */
            $movable = [$newTeam];

            foreach ($otherTeams as $team) {
                $position = (int) $team->pick_position;

                if ($team->pick_position_locked && $position >= 1 && $position <= $slotCount && ! isset($lockedBySlot[$position])) {
                    $lockedBySlot[$position] = $team;

                    continue;
                }

                $movable[] = $team;
            }

            $nextMovable = 0;
            for ($position = 1; $position <= $slotCount; $position++) {
                $team = $lockedBySlot[$position] ?? $movable[$nextMovable++];

                if ((int) $team->pick_position !== $position) {
                    $team->pick_position = $position;
                    $team->save();
                }
            }
        });
    }
}
