<?php

namespace App\Http\Requests\Match;

use App\Modules\League\Models\League;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Create pools, assign teams to pools, or generate sets (league admins only).
 *
 * The league comes from the `{league}` route parameter when present, otherwise from `league_id`.
 */
class ManageLeagueMatchSetupRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        $league = $this->targetLeague();

        return $user !== null && $league !== null && $user->can('admin', $league);
    }

    /**
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'league_id' => ['required', 'integer', 'exists:leagues,id'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'league_id.exists' => 'That league was not found.',
        ];
    }

    public function leagueId(): int
    {
        return (int) $this->validated('league_id');
    }

    protected function prepareForValidation(): void
    {
        $routeLeague = $this->route('league');

        if ($routeLeague !== null) {
            $this->merge(['league_id' => $routeLeague instanceof League ? $routeLeague->id : (int) $routeLeague]);
        }
    }

    private function targetLeague(): ?League
    {
        $routeLeague = $this->route('league');
        if ($routeLeague instanceof League) {
            return $routeLeague;
        }

        $leagueId = $routeLeague ?? $this->input('league_id');

        return is_numeric($leagueId) ? League::query()->find((int) $leagueId) : null;
    }
}
