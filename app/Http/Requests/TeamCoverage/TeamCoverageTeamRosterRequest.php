<?php

namespace App\Http\Requests\TeamCoverage;

use App\Modules\Teams\Models\Team;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Rosters are public inside a league, so a coach may load their own team or any
 * team in a league where they also coach.
 */
class TeamCoverageTeamRosterRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        $team = $this->route('team');

        if ($user === null) {
            return false;
        }

        if (is_numeric($team)) {
            $team = Team::query()->find((int) $team);
        }

        if (! $team instanceof Team) {
            return false;
        }

        if ($team->dropped_at !== null) {
            return false;
        }

        if ((int) $team->user_id === (int) $user->id) {
            return true;
        }

        return Team::query()
            ->where('league_id', $team->league_id)
            ->where('user_id', $user->id)
            ->notDropped()
            ->exists();
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [];
    }
}
