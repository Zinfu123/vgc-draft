<?php

namespace App\Http\Requests\League;

use App\Http\Requests\Concerns\ResolvesRouteLeague;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ReplaceTeamCoachRequest extends FormRequest
{
    use ResolvesRouteLeague;

    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null && $user->can('admin', $this->routeLeague());
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $league = $this->routeLeague();

        return [
            'team_id' => [
                'required',
                'integer',
                Rule::exists('teams', 'id')->where('league_id', $league->id)->whereNull('dropped_at'),
            ],
            'user_id' => [
                'required',
                'integer',
                Rule::exists('users', 'id'),
                Rule::unique('teams', 'user_id')->where('league_id', $league->id),
            ],
            'team_name' => ['nullable', 'string', 'max:255'],
            'reason' => ['nullable', 'string', 'max:500'],
            'notify_discord' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'user_id.unique' => 'That coach already has a team in this league.',
        ];
    }
}
