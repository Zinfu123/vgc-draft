<?php

namespace App\Http\Requests\Playoff;

use App\Http\Requests\Concerns\ResolvesRouteLeague;
use App\Modules\Matches\Models\MatchConfig;
use App\Modules\Playoffs\Models\Playoff;
use App\Modules\Playoffs\Models\PlayoffMatch;
use App\Modules\Pokepaste\Services\EnforceTeamMatchPokepasteChecker;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class RecordPlayoffMatchResultRequest extends FormRequest
{
    use ResolvesRouteLeague;

    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null && $user->can('admin', $this->routeLeague());
    }

    /**
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $league = $this->routeLeague();

        return [
            'playoff_match_id' => [
                'required',
                'integer',
                Rule::exists('playoff_matches', 'id')->whereIn(
                    'playoff_id',
                    Playoff::query()->where('league_id', $league->id)->select('id')
                ),
            ],
            'team1_score' => ['required', 'integer', 'min:0', 'max:5'],
            'team2_score' => ['required', 'integer', 'min:0', 'max:5'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $team1Score = (int) $this->input('team1_score');
            $team2Score = (int) $this->input('team2_score');

            $league = $this->routeLeague();
            $bestOf = MatchConfig::bestOfForLeague((int) $league->id);
            if (! MatchConfig::isValidFinalScore($team1Score, $team2Score, $bestOf)) {
                $needed = MatchConfig::winsNeededFor($bestOf);
                $validator->errors()->add(
                    'playoff_result',
                    "This league plays best of {$bestOf}: one team must reach {$needed} game ".($needed === 1 ? 'win' : 'wins').' before the set can be submitted.'
                );

                return;
            }

            $match = PlayoffMatch::query()->find((int) $this->input('playoff_match_id'));
            if ($match === null) {
                return;
            }

            $league->loadMissing('matchConfig');
            if ($league->matchConfig?->require_team_match_pokepaste_before_results !== true) {
                return;
            }

            if (! app(EnforceTeamMatchPokepasteChecker::class)->playoffMatchBothSidesHaveData($match)) {
                $validator->errors()->add(
                    'playoff_result',
                    'Both teams must submit their match teamsheet (Pokepaste) before a playoff result can be recorded.'
                );
            }
        });
    }

    public function playoffMatch(): ?PlayoffMatch
    {
        return PlayoffMatch::query()->find((int) $this->input('playoff_match_id'));
    }
}
