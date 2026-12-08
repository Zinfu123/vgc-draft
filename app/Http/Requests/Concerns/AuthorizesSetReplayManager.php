<?php

namespace App\Http\Requests\Concerns;

use App\Modules\League\Models\League;
use App\Modules\Matches\Models\Set;
use App\Modules\Teams\Models\Team;

/**
 * Replays on a set can be managed by either coach in the set or by a league admin.
 */
trait AuthorizesSetReplayManager
{
    protected function userCanManageSetReplays(): bool
    {
        /** @var int|string|null $setId */
        $setId = $this->input('set_id');
        if ($setId === null || $setId === '') {
            return false;
        }

        $set = Set::query()->find($setId);
        $user = $this->user();
        if ($set === null || $user === null) {
            return false;
        }

        $isParticipant = Team::query()
            ->where('user_id', $user->id)
            ->where('league_id', $set->league_id)
            ->whereIn('id', [$set->team1_id, $set->team2_id])
            ->exists();

        if ($isParticipant) {
            return true;
        }

        $league = League::query()->find($set->league_id);

        return $league !== null && $user->can('admin', $league);
    }
}
