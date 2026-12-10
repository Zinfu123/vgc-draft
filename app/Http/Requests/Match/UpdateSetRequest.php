<?php

namespace App\Http\Requests\Match;

use App\Modules\League\Enums\LeagueStatus;
use App\Modules\League\Models\League;
use App\Modules\Matches\Models\MatchConfig;
use App\Modules\Matches\Models\Set;
use App\Modules\Pokepaste\Services\EnforceTeamMatchPokepasteChecker;
use App\Modules\Teams\Models\Team;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateSetRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        if ($user === null) {
            return false;
        }

        if ($this->input('command') === 'reopen') {
            $set = Set::query()->find((int) $this->input('set_id'));
            if ($set === null) {
                return true;
            }

            $league = League::query()->find($set->league_id);

            return $league !== null && $user->can('admin', $league);
        }

        if ($this->input('command') !== 'update') {
            return true;
        }

        $set = Set::query()->find((int) $this->input('set_id'));
        if ($set === null) {
            return true;
        }

        $league = League::query()->find($set->league_id);
        if ($league !== null && $user->can('admin', $league)) {
            return true;
        }

        return Team::query()
            ->where('user_id', $user->id)
            ->where('league_id', $set->league_id)
            ->whereIn('id', [$set->team1_id, $set->team2_id])
            ->exists();
    }

    /**
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        if ($this->input('command') === 'updatePokepaste') {
            return [
                'command' => 'required|string|in:updatePokepaste',
                'set_id' => 'required|integer|exists:sets,id',
                'team1_pokepaste' => 'nullable|string|max:2000',
                'team2_pokepaste' => 'nullable|string|max:2000',
            ];
        }

        if ($this->input('command') === 'reopen') {
            return [
                'command' => 'required|string|in:reopen',
                'set_id' => [
                    'required',
                    'integer',
                    Rule::exists('sets', 'id')->where('status', 0),
                ],
            ];
        }

        return [
            'command' => 'required|string|in:update',
            'set_id' => 'required|integer|exists:sets,id',
            'team1_id' => 'required|integer|exists:teams,id',
            'team2_id' => 'required|integer|exists:teams,id',
            'team1_score' => 'required|integer|min:0|max:5',
            'team2_score' => 'required|integer|min:0|max:5',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            if ($this->input('command') !== 'update') {
                return;
            }

            $team1Score = (int) $this->input('team1_score');
            $team2Score = (int) $this->input('team2_score');

            $set = Set::query()->find((int) $this->input('set_id'));
            if ($set === null) {
                return;
            }

            $bestOf = MatchConfig::bestOfForLeague((int) $set->league_id);
            if (! MatchConfig::isValidFinalScore($team1Score, $team2Score, $bestOf)) {
                $needed = MatchConfig::winsNeededFor($bestOf);
                $validator->errors()->add(
                    'set_result',
                    "This league plays best of {$bestOf}: one team must reach {$needed} game ".($needed === 1 ? 'win' : 'wins').' before the set can be submitted.'
                );

                return;
            }

            if ((int) $set->status === 0) {
                $validator->errors()->add(
                    'set_result',
                    'This match is already complete.'
                );

                return;
            }

            if ($set->team2_id === null) {
                $validator->errors()->add(
                    'set_result',
                    'This match cannot accept a result because there is no opponent assigned.'
                );

                return;
            }

            $league = League::query()->with('matchConfig')->find($set->league_id);

            if ($league !== null && ! in_array($league->status, [LeagueStatus::RegularSeason, LeagueStatus::Playoffs], true)) {
                $validator->errors()->add(
                    'set_result',
                    'Match results can only be submitted while the league is in the regular season or playoffs.'
                );

                return;
            }

            $isLeagueAdmin = $league !== null && $this->user()?->can('admin', $league) === true;
            $canBypassRequirements = $isLeagueAdmin && ! $this->userIsSetParticipant($set);

            if (! $canBypassRequirements && $league?->matchConfig?->require_team_match_pokepaste_before_results === true) {
                if (! app(EnforceTeamMatchPokepasteChecker::class)->poolSetBothSidesHaveData($set)) {
                    $validator->errors()->add(
                        'set_result',
                        'Both teams must submit their match teamsheet (Pokepaste) before results can be saved.'
                    );

                    return;
                }
            }

            if (! $canBypassRequirements && $league?->matchConfig?->require_replays_before_results === true) {
                if ($set->replay1 === null && $set->replay2 === null && $set->replay3 === null) {
                    $validator->errors()->add(
                        'set_result',
                        'At least one Pokémon Showdown replay must be saved for this set before results can be submitted.'
                    );
                }
            }
        });
    }

    private function userIsSetParticipant(Set $set): bool
    {
        $user = $this->user();
        if ($user === null) {
            return false;
        }

        return Team::query()
            ->where('user_id', $user->id)
            ->where('league_id', $set->league_id)
            ->whereIn('id', [$set->team1_id, $set->team2_id])
            ->exists();
    }
}
